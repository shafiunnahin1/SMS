// D378 (3) WPUSH.2: shows a push message and opens it when tapped. Nothing else: no `fetch` handler and no cache, so it can never hold back
// a new version of the site. After a change here raise WORKER in src/features/push/browserPush.js, because .js files are kept for a year.
const UUID = /^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i

self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()))

self.addEventListener('push', (e) => {
  let message = null
  try { message = e.data.json() } catch { return }
  const { title, body, tag } = message?.notification ?? {}
  if (!title) return
  const id = message.data?.notification_id
  e.waitUntil(self.registration.showNotification(title, { body, tag: tag || id, vibrate: [200, 100, 200], data: { id } }))
})

self.addEventListener('notificationclick', (e) => {
  e.notification.close()
  const id = String(e.notification.data?.id ?? '')
  const url = new URL(UUID.test(id) ? `/notifications/open/${id}` : '/notifications', self.location.origin).href
  e.waitUntil((async () => {
    const [tab] = await self.clients.matchAll({ type: 'window', includeUncontrolled: true })
    if (!tab) return self.clients.openWindow(url)
    try {
      await tab.focus()
      await tab.navigate(url)
    } catch { await self.clients.openWindow(url) }   // the tab is gone or does not follow this worker
  })())
})
