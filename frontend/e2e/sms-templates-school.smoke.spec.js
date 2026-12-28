import { test, expect } from '@playwright/test'
import { login, tenantOf, watchConsole } from './helpers.js'

// D374 (4) CPL.1 (school demo): the absence SMS is reworded with its sample and parts, then put back as it was
test('CPL.1 SMS templates: a text is changed and taken back', async ({ page }, testInfo) => {
  const noErrors = watchConsole(page)
  await login(page, ...tenantOf(testInfo).admin)
  await page.goto('/admin/sms/templates')
  const row = page.locator('[data-code="absent_alert"]')
  const open = row.locator('[data-action="text-absent_alert"]')
  await open.click()
  const box = row.locator('textarea')
  const before = await box.inputValue()
  expect(before).toContain('{student_name}')
  await box.fill('আজ আসেনি: {student_name}, {date}')
  await expect(row.locator('[data-testid="preview"]')).toContainText('আজ আসেনি: রাহিম উদ্দিন')
  await row.locator('button[type=submit]').click()
  await expect(box).toHaveCount(0)
  await expect(open).toContainText('আজ আসেনি')
  await open.click()
  await row.locator('[data-action="reset"]').click()
  await expect(box).toHaveValue(before)
  await row.locator('button[type=submit]').click()
  await expect(open).toContainText(before.slice(0, 20))
  noErrors()
})
