import { test, expect } from '@playwright/test'
import { login, tenantOf, watchConsole } from './helpers.js'

// D374 (6) CPL.3 (school demo): an emergency message is written and its people and cost are seen; without the typed word nothing can be sent
test('CPL.3 emergency message: the cost first, then the word', async ({ page }, testInfo) => {
  const noErrors = watchConsole(page)
  await login(page, ...tenantOf(testInfo).admin)
  await page.goto('/admin/sms/emergency')
  await page.locator('[name=body_bn]').fill('আজ স্কুল বন্ধ। ')
  await page.locator('[data-word="short_name"]').click()
  await expect(page.locator('[name=body_bn]')).toHaveValue(/\{short_name\}/)
  await page.locator('[data-action="to-review"]').click()
  const review = page.locator('[data-testid="review"]')
  await expect(review.locator('dl')).toContainText('৳')
  await expect(review.locator('[data-action="launch"]')).toBeDisabled()
  await review.locator('[name=confirm_word]').fill('জরুরি')
  await expect(review.locator('[data-action="launch"]')).toBeEnabled()
  noErrors()
})
