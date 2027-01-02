import { describe, expect, it, vi } from 'vitest'
import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

// D378 (3) WPUSH.2: the service worker, run here with a made-up `self`
const read = (f) => readFileSync(resolve(process.cwd(), f), 'utf8')
const code = read('public/push-sw.js')
const ID = '0b8f3c1e-0000-4000-8000-000000000001'

// one IndexedDB store, as far as the worker uses it
function memory(kept = new Map()) {
  const later = (f) => queueMicrotask(f)
  const files = { get: k => ({ result: kept.get(k) }), put: (v, k) => { kept.set(k, v); return {} }, delete: k => { kept.delete(k); return {} } }
  const db = { close: () => {}, transaction: () => { const tx = { objectStore: () => files }; later(() => tx.oncomplete()); return tx } }
  return { kept, open: () => { const r = { result: db }; later(() => r.onsuccess()); return r } }
}
function worker(tabs = [], indexedDB = memory()) {
  const on = {}
  const self = {
    indexedDB, addEventListener: (name, f) => { on[name] = f }, skipWaiting: vi.fn(), location: { origin: 'https://s.example' },
    registration: { showNotification: vi.fn(async () => {}) },
    clients: { claim: vi.fn(async () => {}), matchAll: vi.fn(async () => tabs), openWindow: vi.fn(async () => {}) },
  }
  new Function('self', code)(self)
  const run = async (name, e) => { let work; on[name]({ ...e, waitUntil: (p) => { work = Promise.all([work, p]) } }); await work }
  return { on, self, run }
}
const tap = (id) => ({ notification: { close: vi.fn(), data: { id } } })

describe('the push service worker (D378 WPUSH.2)', () => {
  // D394 (4) 4 is the one exception to D378 (3): the address of the share list
  it('has push, tap and the share address only, and no cache', () => {
    expect(Object.keys(worker().on).sort()).toEqual(['activate', 'fetch', 'install', 'notificationclick', 'push'])
    expect(code).not.toMatch(/caches\b|importScripts|localStorage|\bfetch\(/)
  })

  it('answers the share address and lets every other request pass', async () => {
    const db = memory()
    const { on } = worker([], db)
    const ask = (method, url, files = []) => {
      const respondWith = vi.fn()
      on.fetch({ request: { method, url, formData: async () => ({ getAll: () => files }) }, respondWith })
      return respondWith
    }
    for (const [m, u] of [['GET', 'https://s.example/'], ['GET', 'https://s.example/share-target'], ['POST', 'https://s.example/api/v1/homework'], ['POST', 'https://other.example/share-target']]) expect(ask(m, u)).not.toHaveBeenCalled()

    const photo = new File(['x'], 'a.jpg', { type: 'image/jpeg' })
    const big = new File(['x'], 'b.pdf'); Object.defineProperty(big, 'size', { value: 60 * 1024 * 1024 })
    const answer = await ask('POST', 'https://s.example/share-target', [photo, big, 'words']).mock.calls[0][0]
    expect([answer.status, answer.headers.get('location')]).toEqual([303, 'https://s.example/share'])
    expect(db.kept.get('last')).toEqual({ at: expect.any(Number), files: [photo], left: 1 })
  })

  it('removes a shared file older than a day, also when only a push comes', async () => {
    const [old, fresh] = [{ at: Date.now() - 25 * 3600 * 1000, files: [] }, { at: Date.now() - 1000, files: [] }].map(x => memory(new Map([['last', x]])))
    await worker([], old).run('push', { data: null })
    await worker([], fresh).run('push', { data: null })
    expect([old.kept.size, fresh.kept.size]).toEqual([0, 1])
  })

  it('a changed file needs a new address, since .js files are kept for a year', () => {
    // changed push-sw.js? raise WORKER's ?v= in browserPush.js, then put both new values here
    expect([createHash('sha256').update(code).digest('hex'), read('src/features/push/browserPush.js').match(/push-sw\.js\?v=\d+/)[0]])
      .toEqual(['bcb551f4fc32c8b32dbccc2c589a603d65abccae877b68a2abcffb33990ceb45', 'push-sw.js?v=3'])
  })

  it('shows the message as it came, and nothing for one it cannot read', async () => {
    const { self, run } = worker()
    await run('push', { data: { json: () => ({ notification: { title: 'T', body: 'B', tag: ID }, data: { notification_id: ID, type: 'notice_new' } }) } })
    expect(self.registration.showNotification).toHaveBeenCalledWith('T', { body: 'B', tag: ID, vibrate: [200, 100, 200], data: { id: ID } })
    await run('push', { data: null })
    await run('push', { data: { json: () => ({}) } })
    expect(self.registration.showNotification).toHaveBeenCalledTimes(1)
  })

  it('a tap uses the open tab, else opens one, and only a real id gets into the address', async () => {
    const tab = { focus: vi.fn(async () => {}), navigate: vi.fn(async () => {}) }
    const open = worker([tab])
    await open.run('notificationclick', tap(ID))
    expect(tab.navigate).toHaveBeenCalledWith(`https://s.example/notifications/open/${ID}`)
    expect(open.self.clients.openWindow).not.toHaveBeenCalled()

    const none = worker()
    await none.run('notificationclick', tap(ID))
    await none.run('notificationclick', tap('../../evil?x=1'))
    expect(none.self.clients.openWindow.mock.calls.flat()).toEqual([`https://s.example/notifications/open/${ID}`, 'https://s.example/notifications'])

    tab.navigate = vi.fn(async () => { throw new TypeError('x') })
    await open.run('notificationclick', tap(ID))
    expect(open.self.clients.openWindow).toHaveBeenCalledTimes(1)
  })
})
