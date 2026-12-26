import { test, expect } from '@playwright/test'
import { login, tenantOf, watchConsole } from './helpers.js'

// D374 TERM.1: the admin's own word reaches the pages without a reload, and an empty field brings the default back
test('TERM.1 terminology: an own word and back to the default', async ({ page }, testInfo) => {
  const noErrors = watchConsole(page)
  await login(page, ...tenantOf(testInfo).admin)
  await page.goto('/admin/settings/terminology')
  const field = page.locator('input[name="batch.bn"]')
  const word = await field.getAttribute('placeholder')
  await field.fill('পাঠদল')
  await page.locator('form button[type=submit]').click()
  const shared = () => page.evaluate(() => JSON.parse(localStorage.getItem('bootstrap-cache:' + location.hostname)).terms.batch.bn)
  await expect.poll(shared).toBe('পাঠদল')
  await expect(field).toHaveValue('পাঠদল')
  await field.fill('')
  await page.locator('form button[type=submit]').click()
  await expect.poll(shared).toBe(word)
  noErrors()
})
