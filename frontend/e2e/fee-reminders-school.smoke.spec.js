import { test, expect } from '@playwright/test'
import { login, tenantOf, watchConsole } from './helpers.js'

// D377 DUE.1 (school demo): who has unpaid fees is listed and ticked, the cost is seen, and the reminder goes to the app only
test('DUE.1 reminders of unpaid fees: list, cost, only the app', async ({ page }, testInfo) => {
  const noErrors = watchConsole(page)
  await login(page, ...tenantOf(testInfo).admin)
  await page.goto('/admin/fees/reminders')
  await page.locator('[data-action="show-dues"]').click()
  await expect(page.getByTestId('picked')).toBeVisible({ timeout: 30000 })
  await page.locator('[name="pick-all"]').check()
  await page.locator('[data-action="to-review"]').click()
  await expect(page.getByTestId('review').locator('dl')).toContainText('৳')
  await page.locator('[name=sms][value=none]').check()
  await page.locator('[data-action="launch"]').click()
  await expect(page.getByTestId('people')).toBeVisible()
  noErrors()
})
