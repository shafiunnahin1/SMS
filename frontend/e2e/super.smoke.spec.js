import { readFileSync } from 'node:fs'
import { test, expect } from '@playwright/test'
import { watchConsole } from './helpers.js'

// Step 5.3 on the central host (admin.<base>): the Super Admin opens an institution with its admin, adds SMS money, switches a
// module off, suspends it, and sets the universal SMS rate. Runs once (school-desktop project) - it is not about a tenant theme.
const BASE = process.env.E2E_BASE_DOMAIN ?? 'lvh.me:5173'
test.use({ baseURL: `http://admin.${BASE}` })
// The Super Admin always signs in with a one-time code; in local/CI the code only goes to the API's log (G17, OtpService::sms)
const API_LOG = process.env.E2E_API_LOG ?? new URL('../../api/storage/logs/laravel.log', import.meta.url).pathname
const readLog = () => { try { return readFileSync(API_LOG, 'utf8') } catch { return '' } }      // a fresh CI checkout has no log until the first line
const lastCode = () => [...readLog().matchAll(/\[dev sms\] to 017\*+00: \D*(\d{4,8})/g)].at(-1)?.[1]

async function loginSuper(page) {
  await page.goto('/login')
  await page.waitForLoadState('networkidle')
  const before = lastCode()
  const fields = page.locator('form input')
  await fields.nth(0).fill('admin@schoolapp.com')
  await fields.nth(1).fill('Admin@1234')
  await page.locator('form button[type="submit"]').click()
  await expect.poll(lastCode).not.toBe(before)
  await page.locator('form input').first().fill(lastCode())
  await page.locator('form button[type="submit"]').click()
  await expect(page).toHaveURL(/\/super-admin\/dashboard/)
}

test('5.3 super admin: institutions, wallet, modules, settings', async ({ page }) => {
  const noErrors = watchConsole(page)
  await loginSuper(page)
  await page.goto('/super-admin/institutions')
  await expect(page.locator('main')).toContainText('dhanmondi-school')

  const slug = `e2e-${Date.now().toString(36)}`
  await page.locator('[data-action="new"]').click()
  const form = page.locator('[data-testid="new-institution"]')
  await form.locator('input[name="name"]').fill('E2E Coaching')
  await form.locator('input[name="slug"]').fill(slug)
  await form.locator('input[name="admin_name"]').fill('E2E Admin')
  await form.locator('input[name="admin_phone"]').fill('01755555555')
  await form.locator('button[type="submit"]').click()
  await expect(page.locator('[data-testid="institution-detail"]')).toContainText(`${slug}.`)

  const wallet = page.locator('[data-testid="wallet"]')
  await wallet.locator('input[name="amount"]').fill('250')
  await wallet.locator('input[name="note"]').fill('cash')
  await wallet.locator('[data-action="adjust"]').click()
  await expect(wallet).toContainText('250')

  await page.locator('[data-module="exams"]').selectOption('off')
  await expect(page.locator('[data-module="exams"]')).toHaveValue('off')

  // D170 (3) / D170.1: a Super Admin-created institution and its first admin are active at once (temporary password, no OTP);
  // the suspend/restore check still uses an existing demo institution (workers: 1, so no other flow uses it meanwhile)
  await expect(page.locator('[data-testid="institution-detail"] [data-status]').first()).toHaveAttribute('data-status', 'active')
  await page.goto('/super-admin/institutions')
  await page.getByRole('searchbox').fill('rahim-sir')
  await page.locator('main').getByText('rahim-sir').first().click()
  const status = page.locator('[data-testid="institution-detail"] [data-status]').first()
  await expect(status).toHaveAttribute('data-status', 'active')
  await page.locator('[data-action="toggle"]').click()
  await page.getByRole('alertdialog').getByRole('button').last().click()
  await expect(status).toHaveAttribute('data-status', 'suspended')
  await expect(page.locator('[data-testid="purge"]')).toBeVisible()                 // Step 8.1: "remove for good" appears once suspended
  await page.locator('[data-action="toggle"]').click()
  await page.getByRole('alertdialog').getByRole('button').last().click()
  await expect(status).toHaveAttribute('data-status', 'active')

  await page.goto('/super-admin/settings')
  await page.locator('input[name="rate"]').fill('0.40')
  await page.locator('[data-action="save"]').click()
  await expect(page.locator('[data-testid="platform-settings"]')).toContainText('0.4')

  // the owner's bKash merchant for wallet recharge (D58): saved from the panel, secrets never shown back, connection test answers
  // D265: the card keeps a live and a sandbox set side by side; the test server's set in use is the sandbox one (BKASH_SANDBOX default)
  const bk = page.locator('[data-testid="bkash-settings"] [data-testid="bkash-set-sandbox"]')
  await bk.locator('input[name="sandbox_base_url"]').fill('https://127.0.0.1:9/v1.2.0-beta/tokenized')
  for (const k of ['app_key', 'app_secret', 'username', 'password']) await bk.locator(`input[name="sandbox_${k}"]`).fill(`e2e-${k}-9876`)
  await bk.locator('[data-action="bkash-save-sandbox"]').click()
  await expect(bk).toContainText('••••9876')
  await expect(bk.locator('input[name="sandbox_app_key"]')).toHaveValue('')
  await bk.locator('[data-action="bkash-test-sandbox"]').click()
  await expect(bk.locator('[data-testid="bkash-test-sandbox"]')).toContainText('প্রত্যাখ্যান')         // a closed local port: refused at once
  noErrors()
})

// D260 SAP.2: a new look is added, changed and deleted; the preview follows the choice
test('theme presets: add, edit and delete one', async ({ page }) => {
  await loginSuper(page)
  await page.goto('/super-admin/theme-presets')
  await expect(page.locator('[data-preset="classic-blue"]')).toBeVisible()
  const key = `trial-${Date.now()}`
  const card = page.locator(`[data-preset="${key}"]`)
  await page.getByRole('button', { name: /নতুন প্রিসেট|New preset/ }).click()
  const form = page.getByTestId('preset-form')
  await form.locator('input[name=name]').fill('Trial look')
  await form.locator('input[name=key]').fill(key)
  await form.locator('select[name=layout]').selectOption('topnav')
  await expect(form.getByTestId('theme-preview')).toHaveAttribute('data-menu', 'topnav')
  await form.locator('button[type=submit]').click()
  await expect(card).toContainText('Trial look')
  await card.getByRole('button', { name: /সম্পাদনা|Edit/ }).click()
  await form.locator('input[name=name]').fill('Trial look 2')
  await form.locator('button[type=submit]').click()
  await expect(card).toContainText('Trial look 2')
  await card.getByRole('button', { name: /মুছুন|Delete/ }).click()
  await page.getByRole('alertdialog').getByRole('button', { name: /মুছুন|Delete/ }).click()
  await expect(card).toHaveCount(0)
})

// D260 SAP.3: the page opens on the waiting list; a real address needs Cloudflare, so the actions are covered by SuperDomainsTest
test('custom domains: the waiting list opens and the filter works', async ({ page }) => {
  await loginSuper(page)
  await page.goto('/super-admin/domains')
  await expect(page.getByTestId('super-domains')).toBeVisible()
  await expect(page.locator('select[name=status]')).toHaveValue('dns_verified')
  const answer = page.waitForResponse(r => /\/super\/domains\?.*status=active/.test(r.url()))
  await page.locator('select[name=status]').selectOption('active')
  expect((await answer).status()).toBe(200)
})
