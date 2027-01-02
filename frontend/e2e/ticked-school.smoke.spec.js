import { test, expect } from '@playwright/test'
import { DEMO_TEACHER, login, tickPages, watchConsole } from './helpers.js'
import { TENANTS } from '../playwright.config.js'

// D353 (3) ONEP.1 / D359 PGR.1 against the real server: a page ticked "edit" for the demo teacher is the admin's page - the same buttons,
// links, fields and lists (attendance: every class), and nothing the page asks is refused; ticked "view" it opens and offers no change.
// Only the school project runs this file.
const PAGES = { attendance: '/admin/attendance', leads: '/admin/leads', admission: '/admin/admission', waivers: '/admin/fees/waivers', cashbook: '/admin/fees/cashbook',
  library: '/admin/library', visitors: '/admin/visitors', alumni: '/admin/alumni', quiz: '/admin/quiz', ai: '/admin/ai', 'hr-staff': '/admin/hr/staff',
  'hr-revisions': '/admin/hr/revisions', 'hr-increments': '/admin/hr/increments', 'hr-advances': '/admin/hr/advances', 'hr-payroll': '/admin/hr/payroll' }

const open = async (page, path) => {
  await page.goto(path)
  await page.waitForLoadState('networkidle')
  await expect(page).toHaveURL(new RegExp(`${path}$`))        // a refused page leads back to the first allowed one
}
// the tabs of a menu group (D360) are left out: they lead to other pages, each with its own tick; a select counts with its choices, in any order; the rules of the pay
// are changed by the admin alone (D400 (3)), so that one button is left out too
const controls = (page) => page.locator('main').evaluate(main => [...main.querySelectorAll('button, a[href], select, input, textarea')].filter(e => e.getClientRects().length && !e.closest('[data-testid="page-tabs"]') && e.getAttribute('data-action') !== 'edit-rules')
  .map(e => [e.tagName, e.getAttribute('data-action') ?? e.getAttribute('name') ?? '', e.getAttribute('aria-label') ?? '', e.options ? [...e.options].map(o => o.text).sort().join(' ') : e.innerText.trim(), e.disabled ? 'off' : ''].join(' ').replace(/\s+/g, ' ').trim()))
const look = async (page) => {
  const seen = {}
  for (const [key, path] of Object.entries(PAGES)) { await open(page, path); seen[key] = await controls(page) }
  return seen
}

test('D353 a page ticked for a teacher: "edit" is the admin\'s page, "view" only shows it', async ({ browser }, testInfo) => {
  test.setTimeout(240_000)
  const signIn = async (creds) => {
    const page = await (await browser.newContext({ baseURL: testInfo.project.use.baseURL })).newPage()
    await login(page, ...creds)
    return page
  }
  const admin = await signIn(TENANTS.school.admin)
  const wanted = await look(admin)
  for (const [key, list] of Object.entries(wanted)) expect(list.length, key).toBeGreaterThan(0)

  await tickPages(admin, DEMO_TEACHER.name, Object.keys(PAGES))
  const teacher = await signIn(DEMO_TEACHER.login)
  const noErrors = watchConsole(teacher)
  expect(await look(teacher)).toEqual(wanted)

  await tickPages(admin, DEMO_TEACHER.name, Object.keys(PAGES), 'view')
  for (const [key, path] of Object.entries(PAGES)) {
    await open(teacher, path)
    await expect(teacher.locator('main h1').first(), key).toBeVisible()
    await expect(teacher.locator('main [data-write]:visible'), key).toHaveCount(0)
  }
  noErrors()
})
