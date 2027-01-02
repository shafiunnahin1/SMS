import { useEffect, useState } from 'react'
import { useAuthStore } from '../../store/authStore'

// D383 (4) WIFI.2: the attendance link with the IPS Live app (the contract: owner/router-attendance-session-brief.md). The app gives the page
// window.IPSLivePresence; both sides send JSON text: postMessage() from here, a 'message' event (event.data) from the app. In a browser and
// in an older app the object is missing and nothing of this shows. The attendance key and a router's address only pass through here: they
// are never kept, shown (the address: only on the admin's router page) or logged.
const listeners = new Set()
let heard = null      // the object already listened to
let last = null       // the latest {type:'info'}

function hear(e) {
  let m
  try { m = JSON.parse(e.data) } catch { return }
  if (!m || typeof m.type !== 'string') return
  if (m.type === 'info') last = m
  listeners.forEach(fn => fn(m))
}

export function inPresenceApp() {
  const app = window.IPSLivePresence
  if (typeof app?.postMessage !== 'function') return false
  if (heard !== app) {
    heard = app; last = null
    if (typeof app.addEventListener === 'function') app.addEventListener('message', hear)
    else app.onmessage = hear
  }
  return true
}

export function tell(message) {
  if (!inPresenceApp()) return
  try { window.IPSLivePresence.postMessage(JSON.stringify(message)) } catch { /* an older app */ }
}

/** sends a message and waits for the answer of the same type; no answer = {error: 'timeout'} */
export function askApp(message, ms = 20000) {
  return new Promise(done => {
    const end = (m) => { clearTimeout(timer); listeners.delete(on); done(m) }
    const on = (m) => { if (m.type === message.type || (message.type === 'enroll' && m.type === 'info')) end(m) }   // the contract: 'enroll' is answered by 'info'
    const timer = setTimeout(() => end({ type: message.type, error: 'timeout' }), ms)
    listeners.add(on)
    tell(message)
  })
}

/** what the app says about this phone, kept up to date; null in a browser and until the app has answered */
export function usePresenceInfo() {
  const [info, setInfo] = useState(() => (inPresenceApp() ? last : null))
  useEffect(() => {
    const on = (m) => { if (m.type === 'info') setInfo(m) }
    listeners.add(on)
    tell({ type: 'info' })
    return () => { listeners.delete(on) }
  }, [])
  return info
}

const LOCKED = ['admin', 'accountant']

/** a student or guardian signs in on the phone: the app forgets the attendance key first (D383 (10)). The app of an admin or accountant asks
 *  for the fingerprint or PIN when it opens, because their login there does not end (D383 (7) WIFI.4); off again after the logout. */
export function startAppPresence() {
  return useAuthStore.subscribe((now, before) => {
    if (now.user === before.user) return
    if (now.role !== before.role) tell({ type: 'lock', on: LOCKED.includes(now.role) })
    if (['student', 'parent'].includes(now.user?.role)) tell({ type: 'forget' })
  })
}
