import { deleteApp, getApps, initializeApp } from 'firebase/app'
import { deleteToken, getMessaging, getToken } from 'firebase/messaging'

// D378 (3) WPUSH.2: the only file that touches Firebase, and only its app and messaging parts. It is loaded when a person who turned
// messages on needs it (browserPush.js), never with the page itself.
export async function fetchToken(web, registration) {
  const [app] = getApps().length ? getApps() : [initializeApp({ apiKey: web.api_key, appId: web.app_id, projectId: web.project_id, messagingSenderId: web.sender_id })]
  return getToken(getMessaging(app), { vapidKey: web.vapid_key, serviceWorkerRegistration: registration })
}

/** forget the token at Google; only after a fetchToken() on this page, else Firebase would look for a worker file of its own */
export async function dropToken() {
  const [app] = getApps()
  if (!app) return
  await deleteToken(getMessaging(app))
  await deleteApp(app)
}
