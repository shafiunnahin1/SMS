import { readFileSync } from 'node:fs'
import { fileURLToPath } from 'node:url'
import { expect, test } from '@playwright/test'
import { TENANTS } from '../playwright.config.js'

export const tenantOf = (testInfo) => TENANTS[testInfo.project.metadata.tenant]

// Not app errors: the Vite DEV server's hot-reload socket (absent from a build), and the browser's own line for a failed request -
// failed requests are judged below by URL instead, because the line carries no URL.
const IGNORED = [/WebSocket connection to 'ws:\/\/[^']+' failed/, /\[vite\]/, /^Failed to load resource/]
// Expected answers: the signed-out session probe on the login page (D51: GET /auth/me says 401 until someone logs in)
// and the login limit, which login() below waits out (the login must still succeed)
const EXPECTED_HTTP = [{ method: 'GET', path: '/api/v1/auth/me', status: 401 }, { method: 'POST', path: '/api/v1/auth/login', status: 429 }]

/** Fails the test on a console error, an uncaught page error or an unexpected 4xx/5xx API answer (E2E-TESTING.md F1) */
export function watchConsole(page) {
  const errors = []
  page.on('console', m => { if (m.type() === 'error' && !IGNORED.some(re => re.test(m.text()))) errors.push(m.text()) })
  page.on('pageerror', e => errors.push(e.message))
  page.on('response', r => {
    const url = new URL(r.url())
    if (r.status() < 400 || !url.pathname.startsWith('/api/')) return
    const ok = EXPECTED_HTTP.some(e => e.method === r.request().method() && e.path === url.pathname && e.status === r.status())
    if (!ok) errors.push(`${r.request().method()} ${url.pathname} -> ${r.status()}`)
  })
  return () => expect(errors, errors.join('\n')).toEqual([])
}

// D350 GDE.2: the guide of a menu page opens by itself, a moment after the page. A person closes it and goes on, and so do the specs:
// whenever it stands before a step it is closed first, with its own button ("do not show again" stays unticked, so every visit has it).
// A step quicker than the guide may already have opened a form: the guide then lies under that form and is closed once the form is gone.
const guided = new WeakSet()
async function closeGuides(page) {
  if (guided.has(page)) return
  guided.add(page)
  const guide = page.locator('[data-testid="page-guide"]')
  const close = guide.getByRole('button', { name: /^(বন্ধ|Close)$/ })
  const onTop = (el) => { const r = el.getBoundingClientRect(); return el.contains(document.elementFromPoint(r.x + r.width / 2, r.y + r.height / 2)) }
  await page.addLocatorHandler(guide, async () => {
    if (!(await close.evaluate(onTop).catch(() => false))) return
    await close.click({ timeout: 2000 }).catch(() => {})
    await guide.waitFor({ state: 'hidden', timeout: 2000 }).catch(() => {})
  }, { noWaitAfter: true })
}

// One worker runs every spec, and the API allows 5 logins a minute per user (throttle:login) - so after the first real login of a
// user on a host the next specs reuse that session's cookies; the login page sends a signed-in user to their dashboard.
// F1 passes { fresh: true } to test the form itself.
const sessions = new Map()

export async function login(page, identifier, password, { fresh = false } = {}) {
  await closeGuides(page)
  await page.goto('/login')
  await page.waitForLoadState('networkidle')        // the login form re-renders once /bootstrap and the session check answer
  const key = `${new URL(page.url()).origin}|${identifier}`
  if (!fresh && sessions.has(key)) {
    await page.context().addCookies(sessions.get(key))        // after networkidle, so no late guest Set-Cookie overwrites them
    await page.goto('/login')
    await page.waitForLoadState('networkidle')
    if (!/\/login/.test(page.url())) return
    await page.context().clearCookies()
    await page.goto('/login')
    await page.waitForLoadState('networkidle')
  }
  const fields = page.locator('form input')
  await fields.nth(0).fill(identifier)
  await fields.nth(1).fill(password)
  const submit = async () => {
    const answer = page.waitForResponse(r => r.url().endsWith('/auth/login'))
    await page.locator('form button[type="submit"]').click()
    return answer
  }
  // the API takes 5 logins a minute for one name: a test that failed and runs again starts without the kept sessions, so the
  // logins of that minute can pass the limit - wait as long as the API says, once
  const answer = await submit()
  if (answer.status() === 429) {
    const wait = (Number(answer.headers()['retry-after'] ?? 60) + 1) * 1000
    test.setTimeout(test.info().timeout + wait)
    await page.waitForTimeout(wait)
    await submit()
  }
  await expect(page).not.toHaveURL(/\/login/)
  sessions.set(key, await page.context().cookies())
}

// The Super Admin always signs in with a one-time code (in local/CI it only goes to the API's log, G17). /auth/verify-otp shares one
// 5-a-minute bucket per IP, so the central-host specs (QB.1-QB.3) sign the Super Admin in once and reuse that session like login().
const API_LOG = process.env.E2E_API_LOG ?? fileURLToPath(new URL('../../api/storage/logs/laravel.log', import.meta.url))
export const lastCode = (phone = '01700000000') => {
  let log = ''
  try { log = readFileSync(API_LOG, 'utf8') } catch { /* a fresh CI checkout has no log until the first line */ }
  return [...log.matchAll(new RegExp(`\\[dev sms\\] to ${phone.slice(0, 3)}\\*+${phone.slice(-2)}: \\D*(\\d{4,8})`, 'g'))].at(-1)?.[1]
}

export async function loginSuper(page) {
  await closeGuides(page)
  await page.goto('/login')
  await page.waitForLoadState('networkidle')
  const key = `${new URL(page.url()).origin}|super`
  if (sessions.has(key)) {
    await page.context().addCookies(sessions.get(key))
    await page.goto('/login')
    await page.waitForLoadState('networkidle')
    if (!/\/login/.test(page.url())) return
    await page.context().clearCookies()
    await page.goto('/login')
    await page.waitForLoadState('networkidle')
  }
  const before = lastCode()
  const fields = page.locator('form input')
  await fields.nth(0).fill('admin@schoolapp.com')
  await fields.nth(1).fill('Admin@1234')
  await page.locator('form button[type="submit"]').click()
  await expect.poll(() => lastCode()).not.toBe(before)
  await page.locator('form input').first().fill(lastCode())
  await page.locator('form button[type="submit"]').click()
  await expect(page).toHaveURL(/\/super-admin\/dashboard/)
  sessions.set(key, await page.context().cookies())
}

/** the school demo's teacher: Class 10-A is theirs, and they teach Class 10's subjects */
export const DEMO_TEACHER = { name: 'মো: করিম উদ্দিন', login: ['teacher@dhanmondischool.edu.bd', 'Teacher@1234'] }

/**
 * D353 ONEP.1: a teacher sees an admin page (attendance, exams, routine ...) only after the admin ticks it on /admin/access. `page` is
 * signed in as the admin; `person` is the name shown in the list; `pages` the page keys; `level` view or edit. The other ticks stay.
 */
export async function tickPages(page, person, pages, level = 'edit') {
  await page.goto('/admin/access')
  const who = page.locator('main select').first()
  await expect(who.locator('option', { hasText: person })).toHaveCount(1)
  await who.selectOption(await who.locator('option', { hasText: person }).getAttribute('value'))
  const grants = page.locator('[data-testid="page-grants"]')
  await expect(grants).toBeVisible()
  for (const key of pages) await grants.locator(`[data-testid="grant-page-${key}"] select`).selectOption(level)
  const save = grants.getByRole('button').last()
  if (await save.isDisabled()) return
  const saved = page.waitForResponse(r => /\/api\/v1\/admin\/users\/\d+\/page-grants$/.test(new URL(r.url()).pathname) && r.request().method() === 'PUT')
  await save.click()
  expect((await saved).status()).toBe(200)
}

/** D297 EXG.3: an exam is made inside an exam group - first the group with its class, then that class's exam (every subject of the class) */
export async function newExam(page, name, program) {
  await page.goto('/admin/exams')
  await page.locator('[data-action="add-group"]').click()
  const group = page.locator('[data-testid="group-form"]')
  await group.locator('input[name="name"]').fill(`Group ${name}`)
  await group.getByLabel(program, { exact: true }).check()
  await group.locator('button[type="submit"]').click()
  await expect(page).toHaveURL(/\/admin\/exams\/groups\/\d+$/)
  await page.locator('[data-action="add-exam"]').click()
  const form = page.locator('[data-testid="exam-form"]')
  await form.locator('input[name="name"]').fill(name)
  await form.locator('button[type="submit"]').click()
  await expect(page).toHaveURL(/\/admin\/exams\/\d+$/)
}
