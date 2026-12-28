import { test, expect } from '@playwright/test'
import { login, tenantOf, watchConsole } from './helpers.js'

// D374 THM.1: a change shows in the sample, reaches the whole page after the save, and the first look comes back
test('THM.1 appearance: change the colour and the menu, then put them back', async ({ page }, testInfo) => {
  const noErrors = watchConsole(page)
  await login(page, ...tenantOf(testInfo).admin)
  await page.goto('/admin/settings/appearance')
  const form = page.locator('[data-testid="look-form"]')
  const menu = form.locator('select[name=layout]')
  const colour = form.locator('input[name=primary_color]')
  const before = [await menu.inputValue(), await form.locator('select[name=pack]').inputValue(), await colour.inputValue(), await form.locator('input[name=secondary_color]').inputValue(), await form.locator('input[name=accent_color]').inputValue()]
  const onPage = () => page.evaluate(() => document.documentElement.style.getPropertyValue('--color-primary').toUpperCase())
  await form.locator('[data-palette=maroon]').click()
  await menu.selectOption('topnav')
  await expect(form.locator('[data-testid="theme-preview"]')).toHaveAttribute('data-menu', 'topnav')
  expect(await onPage()).toBe(before[2].toUpperCase())
  await form.locator('button[type=submit]').click()
  await expect.poll(onPage).toBe('#9F1239')
  await expect(menu).toHaveValue('topnav')
  await expect(form.locator('button[type=submit]')).toBeDisabled()

  await menu.selectOption(before[0])
  await form.locator('select[name=pack]').selectOption(before[1])
  for (const [k, v] of [['primary_color', before[2]], ['secondary_color', before[3]], ['accent_color', before[4]]]) await form.locator(`input[name=${k}]`).fill(v)
  await form.locator('button[type=submit]').click()
  await expect.poll(onPage).toBe(before[2].toUpperCase())
  await expect(form.locator('button[type=submit]')).toBeDisabled()
  await expect(menu).toHaveValue(before[0])
  noErrors()
})
