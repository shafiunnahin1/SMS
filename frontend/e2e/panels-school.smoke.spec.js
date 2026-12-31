import { test, expect } from '@playwright/test'
import { DEMO_TEACHER, login, tickPages, watchConsole } from './helpers.js'
import { TENANTS } from '../playwright.config.js'

// Step 4.7 Done When (school): every role logs in, sees its dashboard and opens EVERY item of its menu - no 404, no console
// error, no failed API call (an unbuilt screen shows NotBuilt). Only the school project runs this file.
// D353 ONEP.1 / D359 PGR.1: a teacher's and an accountant's work pages are the admin's pages and come with the admin's ticks, so those
// pages are ticked first (the ones each role had in its own menu before) and opened at their /admin address.
const ROLES = [
  ['admin', TENANTS.school.admin],
  ['teacher', DEMO_TEACHER.login, [DEMO_TEACHER.name, ['students', 'attendance', 'period-att', 'student-leave', 'devices', 'batches', 'routine', 'calendar',
    'homework', 'syllabus', 'online-class', 'study-materials', 'substitution', 'roll-setup', 'year-sections', 'next-year', 'exams', 'question-bank', 'qb-papers',
    'quiz', 'ai', 'leads', 'meetings', 'cpd', 'hifz', 'behavior', 'health', 'risk', 'analytics']]],
  ['accountant', ['accountant@dhanmondischool.edu.bd', 'Accountant@1234'], ['হিসাবরক্ষক', ['admission', 'collect', 'dues', 'waivers', 'installments', 'online',
    'refunds', 'expenses', 'cashbook', 'teacher_payouts', 'acc-vouchers', 'don-list', 'hr-payroll', 'hr-advances', 'hr-adjustments', 'hr-revisions', 'inventory',
    'library', 'ai', 'analytics']]],
  ['parent', ['01900000001', 'Parent@1234']],
]

for (const [role, creds, ticks] of ROLES) {
  test(`4.7 ${role}: dashboard and every menu item open`, async ({ browser }, testInfo) => {
    test.setTimeout(240_000)      // the admin has about 75 pages: 90 s on a free machine
    if (ticks) {
      const admin = await (await browser.newContext({ baseURL: testInfo.project.use.baseURL })).newPage()
      await login(admin, ...TENANTS.school.admin)
      await tickPages(admin, ...ticks)
    }
    const page = await (await browser.newContext({ baseURL: testInfo.project.use.baseURL })).newPage()
    const noErrors = watchConsole(page)
    await login(page, ...creds)
    await page.goto(`/${role}/dashboard`)
    const consent = page.locator('[data-testid="consent-screen"]')
    await expect(consent.or(page.locator('[data-testid="dashboard"]'))).toBeVisible()
    if (await consent.isVisible()) {                    // a parent's first visit: the privacy screen comes before the dashboard
      await consent.locator('[data-consent="data_processing"]').check()
      await consent.locator('[data-testid="consent-save"]').click()
    }
    await expect(page.locator('[data-testid="dashboard"]')).toBeVisible()
    await expect(page.locator('[data-testid="dashboard"] [role="alert"], [data-testid="dashboard"] [data-state="error"]')).toHaveCount(0)
    if (role === 'parent') {                             // Step 8.1 (privacy-and-consent.md 5.2): the parent downloads their child's data
      const download = page.waitForEvent('download')
      await page.locator('[data-action="export-child"]').first().click()
      expect((await download).suggestedFilename()).toMatch(/\.json$/)
    }

    const nav = page.locator('[data-testid="app-nav"]')
    const hrefs = [...new Set(await nav.locator('a[href]').evaluateAll(as => as.map(a => a.getAttribute('href'))))].filter(h => h.startsWith(`/${role}`) || h.startsWith('/admin/'))
    expect(hrefs.length).toBeGreaterThan(ticks ? 10 : 1)
    for (const href of hrefs) {
      await page.goto(href)
      await page.waitForLoadState('networkidle')
      await expect(page, href).not.toHaveURL(/\/login/)
      // no "404" standing by itself in any element. It was looked for in the whole text of the page, where a phone number, an ID or an
      // amount with these digits also counted. A page that is not made yet is refused as well now.
      await expect(page.locator('main').getByText(/(?<![\d০-৯.,\/+-])404(?![\d০-৯.,\/-]\d|\d)/), href).toHaveCount(0)
      await expect(page.locator('main').getByTestId('not-built'), href).toHaveCount(0)
    }
    noErrors()
  })
}

// D365 PUSH.2: the site inside the IPS Live app, played by a stand-in for the app's window.IPSLivePush. No push is sent here (no Firebase).
test('the app\'s phone is registered at the login and forgotten at the logout; the push choice is kept', async ({ browser }, testInfo) => {
  const { baseURL } = testInfo.project.use
  const admin = await (await browser.newContext({ baseURL })).newPage()
  await login(admin, ...TENANTS.school.admin)
  await admin.goto('/admin/settings/sms')
  const main = admin.locator('input[name="push_enabled"]')
  await expect(main).toBeEnabled()
  // on by default (D372)
  await expect(main).toBeChecked()

  const page = await (await browser.newContext({ baseURL })).newPage()
  const noErrors = watchConsole(page)
  await page.addInitScript(() => {
    window.IPSLivePush = { requestPermission() {}, getInfo: () => JSON.stringify({ device_uuid: '6f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f', platform: 'android', app_version: '1.1.0', permission: 'granted', push_token: 'e2e-token' }) }
  })
  const answer = (method) => page.waitForResponse(r => r.url().endsWith('/push-device') && r.request().method() === method)
  const registered = answer('PUT')
  await login(page, '01900000001', 'Parent@1234', { fresh: true })
  expect(await (await registered).json()).toEqual({ success: true, data: { registered: true } })
  await page.goto('/notifications')
  const choice = page.locator('input[name="push_on"]')
  await expect(choice).toBeChecked()
  await choice.click()
  await expect(choice).not.toBeChecked()
  await page.reload()
  await expect(choice).not.toBeChecked()
  await choice.click()
  await expect(choice).toBeChecked()
  const forgotten = answer('DELETE')
  await page.locator('[data-testid="logout"]').click()
  expect((await forgotten).status()).toBe(200)
  await expect(page).toHaveURL(/\/login/)
  noErrors()
})
