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

// D377 DUE.2: the automatic reminders are switched on for the app only, and off again
test('DUE.2 automatic reminders: on, what it would cost, off', async ({ page }, testInfo) => {
  const noErrors = watchConsole(page)
  await login(page, ...tenantOf(testInfo).admin)
  await page.goto('/admin/fees/reminders')
  const turn = async (on) => {
    await page.locator('[data-action="auto-edit"]').click()
    await page.locator('[name="auto-on"]').setChecked(on)
    await page.locator('[data-action="auto-save"]').click()
    await expect(page.getByTestId('auto-form')).toHaveCount(0)
  }
  const off = await page.getByTestId('auto-state').textContent()
  await turn(true)
  await expect(page.getByTestId('auto-state')).not.toHaveText(off)
  await page.locator('[data-action="auto-cost"]').click()
  await expect(page.getByTestId('auto-cost')).toBeVisible({ timeout: 30000 })
  await turn(false)
  await expect(page.getByTestId('auto-state')).toHaveText(off)
  noErrors()
})
