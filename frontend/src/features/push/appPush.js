import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import { tellAlarm } from '../alarm/appAlarm'
import { browserLogin, browserLogout, PLATFORM_ROLES } from './browserPush'

// D365 (2), (8) PUSH.2: the link with the IPS Live app, which opens this site inside itself. The names (window.IPSLivePush, the event
// 'ipslive-push') are the contract in owner/push-github-session-brief.md. In a browser browserPush.js takes over
// (D378 WPUSH.2); in an older app nothing happens.
// The push token goes from the app to our server only: it is not kept, shown or logged here.
const ROLES = ['admin', 'teacher', 'accountant', 'institution_staff', 'student', 'parent']   // an institution's own host only
export const APP_EVENT = 'ipslive-push'

/** what the app says about this phone, or null */
export function appPhone() {
  try {
    const info = JSON.parse(window.IPSLivePush.getInfo())
    return info?.device_uuid ? info : null
  } catch { return null }
}

export function askPermission() {
  try { window.IPSLivePush.requestPermission() } catch { /* an older app */ }
}

function register() {
  const { user } = useAuthStore.getState()
  if (!user || user.must_change_password || !ROLES.includes(user.role)) return
  const phone = appPhone()
  if (!phone) return
  api.put('/push-device', { device_uuid: phone.device_uuid, platform: phone.platform, app_version: phone.app_version, push_token: phone.push_token ?? null }, { background: true })
    .catch(() => { /* the next opening of the app or its next event tries again */ })
}

/** After a login, when the app opens (the login is restored) and when the token or the permission changes. A changed password forgets the
 *  phone on the server and updates the user here, so any new user object registers again. */
export function startAppPush() {
  const stop = useAuthStore.subscribe((now, before) => {
    if (now.user === before.user) return
    register()
    if (now.user && [...ROLES, ...PLATFORM_ROLES].includes(now.user.role)) browserLogin(now.user)
  })
  window.addEventListener(APP_EVENT, register)
  return () => { stop(); window.removeEventListener(APP_EVENT, register) }
}

/** just before the logout; a slow or failed answer does not hold it up (the server forgets the phone at the logout too) */
export async function forgetAppPhone() {
  tellAlarm({ type: 'clear' })   // D386 (4): no alarm for somebody who left this phone
  const phone = appPhone()
  if (!phone) return browserLogout(useAuthStore.getState().user)
  await api.delete('/push-device', { data: { device_uuid: phone.device_uuid }, background: true, timeout: 3000 }).catch(() => {})
}
