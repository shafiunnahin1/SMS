import { describe, expect, it, vi } from 'vitest'
import { createHash } from 'node:crypto'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'

// D378 (3) WPUSH.2: the service worker, run here with a made-up `self`
const read = (f) => readFileSync(resolve(process.cwd(), f), 'utf8')
const code = read('public/push-sw.js')
const ID = '0b8f3c1e-0000-4000-8000-000000000001'

function worker(tabs = []) {
  const on = {}
  const self = {
    addEventListener: (name, f) => { on[name] = f }, skipWaiting: vi.fn(), location: { origin: 'https://s.example' },
    registration: { showNotification: vi.fn(async () => {}) },
    clients: { claim: vi.fn(async () => {}), matchAll: vi.fn(async () => tabs), openWindow: vi.fn(async () => {}) },
  }
  new Function('self', code)(self)
  const run = async (name, e) => { let work; on[name]({ ...e, waitUntil: (p) => { work = p } }); await work }
  return { on, self, run }
}
const tap = (id) => ({ notification: { close: vi.fn(), data: { id } } })

describe('the push service worker (D378 WPUSH.2)', () => {
  it('has only push and tap, no fetch handler and no cache', () => {
    expect(Object.keys(worker().on).sort()).toEqual(['activate', 'install', 'notificationclick', 'push'])
    expect(code).not.toMatch(/caches\b|importScripts|localStorage|indexedDB/)
  })

  it('a changed file needs a new address, since .js files are kept for a year', () => {
    // changed push-sw.js? raise WORKER's ?v= in browserPush.js, then put both new values here
    expect([createHash('sha256').update(code).digest('hex'), read('src/features/push/browserPush.js').match(/push-sw\.js\?v=\d+/)[0]])
      .toEqual(['d36f3d167ebde7a360caf55472dea4095da0bfb1c359df7f00d4c8f4a2ffa315', 'push-sw.js?v=2'])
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
