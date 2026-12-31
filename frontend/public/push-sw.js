// D378 (3) WPUSH.2: shows a push message and opens it when tapped. D394 (4) UPL.4: the one address below also takes the files another app
// shares; every other request passes untouched and no page is ever kept, so it can never hold back a new version of the site. After a change here raise WORKER in src/features/push/browserPush.js, because .js files are kept for a year.
const UUID = /^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i

self.addEventListener('install', () => self.skipWaiting())
self.addEventListener('activate', (e) => e.waitUntil(Promise.all([self.clients.claim(), forgetOld()])))

// D394 (4): files shared from WhatsApp, Gallery and so on wait on this phone only, in one record that src/features/share/sharedFiles.js reads
// and removes (used, logout, 24 hours). A newer share takes the place of the earlier one.
const [MAX_FILES, MAX_BYTES, DAY] = [20, 50 * 1024 * 1024, 24 * 3600 * 1000]
const store = (mode, work) => new Promise((ok, no) => {
  const open = self.indexedDB.open('shared-files', 1)
  open.onupgradeneeded = () => open.result.createObjectStore('files')
  open.onerror = () => no(open.error)
  open.onsuccess = () => {
    const db = open.result, tx = db.transaction('files', mode), asked = work(tx.objectStore('files'))
    tx.oncomplete = () => { db.close(); ok(asked.result) }
    tx.onerror = tx.onabort = () => { db.close(); no(tx.error) }
  }
})
const forgetOld = async () => {
  try {
    const kept = await store('readonly', s => s.get('last'))
    if (kept && !(Date.now() - kept.at < DAY)) await store('readwrite', s => s.delete('last'))
  } catch { /* no storage here */ }
}
async function keep(request) {
  try {
    const all = (await request.formData()).getAll('files').filter(f => f instanceof File && f.size)
    const files = all.filter(f => f.size <= MAX_BYTES).slice(0, MAX_FILES)
    await store('readwrite', s => (files.length ? s.put({ at: Date.now(), files, left: all.length - files.length }, 'last') : s.delete('last')))
  } catch { /* the page says that no file came */ }
  return Response.redirect(new URL('/share', self.location.origin).href, 303)
}
self.addEventListener('fetch', (e) => {
  if (e.request.method !== 'POST') return
  const url = new URL(e.request.url)
  if (url.origin === self.location.origin && url.pathname === '/share-target') e.respondWith(keep(e.request))
})

self.addEventListener('push', (e) => {
  e.waitUntil(forgetOld())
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
