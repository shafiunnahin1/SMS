import { inApp, WORKER } from '../push/browserPush'

// D394 (4) UPL.4: the files another app shared, until they are used. In a browser public/push-sw.js put them into IndexedDB on this phone;
// inside the Android app window.IPSLiveShare hands them over (the contract: owner/share-session-brief.md). They never go to our server
// from here: the person sends them with the form of the page they choose.
const DAY = 24 * 3600 * 1000
const ANSWER = 5000                    // the app answers within this
const ROLES = ['admin', 'teacher', 'accountant', 'institution_staff', 'student', 'parent']   // an institution's own host only

const store = (mode, work) => new Promise((ok, no) => {
  if (!window.indexedDB) { ok(undefined); return }
  const open = window.indexedDB.open('shared-files', 1)
  open.onupgradeneeded = () => open.result.createObjectStore('files')
  open.onerror = () => no(open.error)
  open.onsuccess = () => {
    const db = open.result, tx = db.transaction('files', mode), asked = work(tx.objectStore('files'))
    tx.oncomplete = () => { db.close(); ok(asked.result) }
    tx.onerror = tx.onabort = () => { db.close(); no(tx.error) }
  }
})

const app = () => (typeof window.IPSLiveShare?.postMessage === 'function' ? window.IPSLiveShare : null)
const tell = (message) => app().postMessage(JSON.stringify(message))
/** one question to the app, one answer */
const ask = (message, fits) => new Promise((ok, no) => {
  const bridge = app()
  const hear = (e) => { let m; try { m = JSON.parse(e.data) } catch { return } if (fits(m)) end(() => ok(m)) }
  const late = setTimeout(() => end(() => no(new Error('slow'))), ANSWER)
  const end = (then) => { clearTimeout(late); bridge.removeEventListener('message', hear); then() }
  bridge.addEventListener('message', hear)
  tell(message)
})
async function fromApp() {
  const list = await ask({ type: 'get' }, m => m.type === 'files')
  const files = []
  for (const f of list.files ?? []) {
    const parts = []
    for (let offset = 0; offset < f.size;) {
      const part = await ask({ type: 'read', id: f.id, offset }, m => m.type === 'chunk' && m.id === f.id && m.offset === offset)
      const bytes = Uint8Array.from(atob(part.data), c => c.charCodeAt(0))
      if (!bytes.length) throw new Error('short')
      parts.push(bytes); offset += bytes.length
    }
    files.push(new File(parts, f.name, { type: f.mime }))
  }
  return { at: list.at, files, left: list.left ?? 0, user: list.user }
}

/** {files, left} for this person, or null. Older than a day, or first seen by somebody else on this phone: removed */
export async function sharedFiles(user) {
  try {
    const kept = app() ? await fromApp() : await store('readonly', s => s.get('last'))
    if (!kept?.files?.length) return null
    if (!(Date.now() - kept.at < DAY) || (kept.user && kept.user !== user.id)) { await forgetShared(); return null }
    if (!kept.user) {
      if (app()) tell({ type: 'seen', user: user.id })
      else await store('readwrite', s => s.put({ ...kept, user: user.id }, 'last'))
    }
    return { files: kept.files, left: kept.left ?? 0 }
  } catch { return null }
}

/** used, thrown away or logged out */
export async function forgetShared() {
  try {
    if (app()) tell({ type: 'clear' })
    await store('readwrite', s => s.delete('last'))
  } catch { /* nothing kept */ }
}

/** Android's share list shows the site once it is on the home screen; the worker that takes the files must be there by then. It asks for no permission. */
export function readyForShare(user) {
  if (!ROLES.includes(user?.role) || inApp() || !/Android/.test(navigator.userAgent)) return
  navigator.serviceWorker?.register(WORKER, { scope: '/', updateViaCache: 'none' }).catch(() => {})
}
