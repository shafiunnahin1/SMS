import { useEffect, useState } from 'react'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'

// D386 (4) WAKE.1: the morning alarm's link with the IPS Live app (the contract: owner/sound-alarm-session-brief.md). The app gives the page
// window.IPSLiveAlarm; both sides send JSON text: postMessage() from here, a 'message' event (event.data) from the app. In a browser, on an
// iPhone and in an older app the object is missing and nothing happens. The app rings by itself from the list it was given last.
const ROLES = ['admin', 'teacher', 'accountant', 'institution_staff', 'student', 'parent']   // an institution's own host only
const listeners = new Set()
let heard = null
let last = null      // the latest {type:'info', exact, notifications}

function hear(e) {
  let m
  try { m = JSON.parse(e.data) } catch { return }
  if (m?.type !== 'info') return
  last = m
  listeners.forEach(fn => fn(m))
}

export function inAlarmApp() {
  const app = window.IPSLiveAlarm
  if (typeof app?.postMessage !== 'function') return false
  if (heard !== app) {
    heard = app; last = null
    if (typeof app.addEventListener === 'function') app.addEventListener('message', hear)
    else app.onmessage = hear
  }
  return true
}

export function tellAlarm(message) {
  if (!inAlarmApp()) return
  try { window.IPSLiveAlarm.postMessage(JSON.stringify(message)) } catch { /* an older app */ }
}

/** what the app says about this phone; null in a browser and until the app has answered */
export function useAlarmInfo() {
  const [info, setInfo] = useState(() => (inAlarmApp() ? last : null))
  useEffect(() => {
    listeners.add(setInfo)
    tellAlarm({ type: 'info' })
    return () => { listeners.delete(setInfo) }
  }, [])
  return info
}

/** after a login and when the app opens signed in: the phone gets the newest list. A login that ran out does not stop the alarm; a logout does (forgetAppPhone) */
export function startAppAlarm() {
  return useAuthStore.subscribe((now, before) => {
    const u = now.user
    if (u === before.user || !u || u.must_change_password || !ROLES.includes(u.role) || !inAlarmApp()) return
    api.get('/alarm', { background: true }).then(r => {
      if (useAuthStore.getState().user?.id === u.id) tellAlarm({ type: 'set', at: r.data.data.times })
    }).catch(() => { /* the next opening or the weekly list tries again */ })
  })
}
