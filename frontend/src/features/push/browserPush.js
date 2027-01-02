import api from '../../api/axios'

// D378 (3) WPUSH.2: push in an ordinary browser on an institution's site, and (5) WPUSH.3 on the central host for the platform's own people. It starts only when the person presses the button; after that
// each opening of the site by the same person refreshes the token. Off inside the IPS Live app, which has its own push (appPush.js).
// Kept in this browser: a random device id and who turned it on. The push token is not kept, shown or logged here (D38).
const KEY = 'browser_push'
export const WORKER = '/push-sw.js?v=3'      // raise it with every change of public/push-sw.js (nginx and Cloudflare keep .js files)
const LIMIT = 3000                    // a logout waits this long at most

export const PLATFORM_ROLES = ['super_admin', 'content_writer', 'content_moderator']
/** the platform's own people have their own addresses, with the same shape */
export const pushUrl = (user, path) => (PLATFORM_ROLES.includes(user?.role) ? '/writer' : '') + path

let firebase = null                   // the lazy part, once a token was asked for on this page

export const inApp = () => !!window.IPSLivePush || /IPSLiveAndroid/.test(navigator.userAgent)
const read = () => { try { return JSON.parse(localStorage.getItem(KEY)) } catch { return null } }
const write = (kept) => { try { kept ? localStorage.setItem(KEY, JSON.stringify(kept)) : localStorage.removeItem(KEY) } catch { /* storage blocked */ } }
const limited = (work, ms) => Promise.race([work, new Promise((_, no) => setTimeout(() => no(new Error('slow')), ms))])
export const uuid = () => {                  // crypto.randomUUID is missing in older browsers
  const b = crypto.getRandomValues(new Uint8Array(16))
  b[6] = (b[6] & 0x0f) | 0x40; b[8] = (b[8] & 0x3f) | 0x80
  return [...b].map((x, i) => ([4, 6, 8, 10].includes(i) ? '-' : '') + x.toString(16).padStart(2, '0')).join('')
}

/** 'none' (not here), 'ios' (needs the home screen first), 'denied', 'on' or 'off' for this person */
export function browserPushState(user) {
  if (inApp()) return 'none'
  if (!('PushManager' in window) || !('Notification' in window) || !navigator.serviceWorker) {
    const apple = /iPhone|iPad|iPod/.test(navigator.userAgent) || (/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1)
    return apple && !navigator.standalone && !PLATFORM_ROLES.includes(user?.role) ? 'ios' : 'none'   // the central host has no manifest
  }
  if (Notification.permission === 'denied') return 'denied'
  return Notification.permission === 'granted' && read()?.user === user?.id ? 'on' : 'off'
}

/** true = the server knows this browser now */
async function register(user, device, web) {
  await navigator.serviceWorker.register(WORKER, { scope: '/', updateViaCache: 'none' })
  const ready = await navigator.serviceWorker.ready
  firebase = await import('./firebasePush')
  const token = await firebase.fetchToken(web, ready)
  const r = await api.put(pushUrl(user, '/push-device'), { device_uuid: device, platform: 'web', app_version: 'web', push_token: token }, { background: true })
  return !!token && !!r.data.data?.registered
}

/** the button; the permission is asked first, while the press still counts for the browser. Gives the new state, or 'failed' */
export async function turnOn(user, web) {
  try {
    const permission = await Notification.requestPermission()
    if (permission !== 'granted') return permission === 'denied' ? 'denied' : 'off'
    const kept = read()
    if (kept && kept.user !== user.id) await silence()
    const device = kept?.user === user.id ? kept.device : uuid()
    if (!await limited(register(user, device, web), 30_000)) return 'failed'
    write({ device, user: user.id })
    return 'on'
  } catch { return 'failed' }
}

/** no message reaches this browser any more, whoever it was for */
async function silence() {
  await firebase?.dropToken().catch(() => {})
  const worker = await navigator.serviceWorker?.getRegistration('/')
  const subscription = await worker?.pushManager?.getSubscription()
  await subscription?.unsubscribe()
}

async function leave(user, device) {
  await limited(Promise.allSettled([api.delete(pushUrl(user, '/push-device'), { data: { device_uuid: device }, background: true, timeout: LIMIT }), silence()]), LIMIT).catch(() => {})
}

/** "turn off in this browser" */
export async function turnOff(user) {
  const kept = read()
  write(null)
  if (kept) await leave(user, kept.device)
}

/** just before a logout. The same person's next login here turns it on again; for anybody else it stays off */
export async function browserLogout(user) {
  const kept = read()
  if (kept && !inApp()) await leave(user, kept.device)
}

/** after a login and when the site opens signed in */
export async function browserLogin(user) {
  const kept = read()
  if (!kept || inApp()) return
  try {
    if (kept.user !== user.id) {        // somebody else on this browser: the earlier person's messages stop here
      write(null)
      await silence()
    } else if (browserPushState(user) === 'on' && !user.must_change_password) {
      const { data } = await api.get(pushUrl(user, '/push-preference'), { background: true })
      if (data.data.offered && data.data.web) await register(user, kept.device, data.data.web)
    }
  } catch { /* the next opening tries again */ }
}
