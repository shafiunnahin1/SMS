import { test, expect } from '@playwright/test'
import { login, loginSuper, tenantOf, watchConsole } from './helpers.js'

const ROW = '0b8f3c1e-0000-4000-8000-000000000001'

// The demo sites are plain http, where a browser has no service worker; the live sites are https. This one origin is treated as such here
// - and only the full Chromium listens to that switch; the small headless shell that Playwright takes by itself does not
test.use({ channel: 'chromium', launchOptions: [async ({ launchOptions }, use, info) => {
  await use({ ...launchOptions, args: [...(launchOptions.args ?? []), `--unsafely-treat-insecure-origin-as-secure=${new URL(info.project.use.baseURL).origin}`] })
}, { scope: 'worker' }] })

// D378 WPUSH.2 (school demo): the button is there only with the server's public values, and the service worker shows a push message.
// Google is never reached: the message is handed to the worker by the browser itself.
test('WPUSH.2 push in the browser: the button, the worker and its message', async ({ page, context }, testInfo) => {
  const noErrors = watchConsole(page)
  await login(page, ...tenantOf(testInfo).admin)
  await page.goto('/notifications')
  await expect(page.getByTestId('push-choice')).toBeVisible()
  await expect(page.getByTestId('browser-push')).toHaveCount(0)          // nothing is set on this server

  await context.grantPermissions(['notifications'], { origin: new URL(page.url()).origin })
  await page.route('**/api/v1/push-preference', r => r.fulfill({ json: { success: true, data: { offered: true, on: true, web: { project_id: 'p', api_key: 'a', app_id: 'b', sender_id: '1', vapid_key: 'v' } } } }))
  await page.reload()
  await expect(page.getByTestId('browser-push').getByRole('button')).toBeVisible()
  expect(await page.evaluate(() => navigator.serviceWorker.getRegistrations().then(r => r.length))).toBe(0)   // nothing before the press

  const manifest = await page.evaluate(() => fetch(document.querySelector("link[rel='manifest']").href).then(r => r.json()))
  expect([manifest.display, manifest.start_url, manifest.scope]).toEqual(['standalone', '/', '/'])

  const cdp = await context.newCDPSession(page)
  const registered = new Promise(ok => cdp.on('ServiceWorker.workerRegistrationUpdated', e => e.registrations[0] && ok(e.registrations[0].registrationId)))
  await cdp.send('ServiceWorker.enable')
  await page.evaluate(() => navigator.serviceWorker.register('/push-sw.js?v=1', { scope: '/', updateViaCache: 'none' }).then(() => navigator.serviceWorker.ready).then(() => true))
  await cdp.send('ServiceWorker.deliverPushMessage', { origin: new URL(page.url()).origin, registrationId: await registered,
    data: JSON.stringify({ notification: { title: 'নতুন নোটিশ', body: 'অ্যাপে দেখুন', tag: ROW }, data: { notification_id: ROW, type: 'notice_new' } }) })
  await expect.poll(() => page.evaluate(() => navigator.serviceWorker.ready.then(r => r.getNotifications()).then(l => l.map(n => [n.title, n.body, n.tag, n.data])))).toEqual([['নতুন নোটিশ', 'অ্যাপে দেখুন', ROW, { id: ROW }]])
  noErrors()
})

// D378 WPUSH.3: the same button on the central host, with the central addresses. The Super Admin is one of the platform's own people
test('WPUSH.3 push on the central host', async ({ browser }) => {
  const page = await (await browser.newContext({ baseURL: `http://admin.${process.env.E2E_BASE_DOMAIN ?? 'lvh.me:5173'}` })).newPage()
  const noErrors = watchConsole(page)
  await loginSuper(page)
  const asked = []
  page.on('request', r => { if (r.url().includes('push-')) asked.push(`${r.method()} ${new URL(r.url()).pathname}`) })
  await page.goto('/notifications')
  await page.waitForLoadState('networkidle')
  expect(asked).toEqual(['GET /api/v1/writer/push-preference'])
  await expect(page.getByTestId('browser-push')).toHaveCount(0)          // nothing is set on this server
  noErrors()
  await page.context().close()
})
