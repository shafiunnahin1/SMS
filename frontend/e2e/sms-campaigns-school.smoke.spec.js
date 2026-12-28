import { test, expect } from '@playwright/test'
import { login, tenantOf, watchConsole } from './helpers.js'

// D374 (5) CPL.2 (school demo): an SMS for all guardians is written, its recipients and cost are seen, and it is discarded; nothing is sent
test('CPL.2 SMS campaigns: written, counted and discarded', async ({ page }, testInfo) => {
  const noErrors = watchConsole(page)
  await login(page, ...tenantOf(testInfo).admin)
  await page.goto('/admin/sms/campaigns')
  await page.locator('[data-action="new"]').click()
  const title = `ক্যাম্প ${Date.now().toString(36)}`
  await page.locator('[name=title]').fill(title)
  await page.locator('[name=audience]').selectOption('batch')
  await expect(page.locator('[data-testid="audience-list"] input').first()).toBeVisible()
  await page.locator('[name=audience]').selectOption('all_parents')
  await page.locator('[name=body_bn]').fill('শুক্রবার স্কুলে ক্যাম্প। ')
  await page.locator('[data-word="student_name"]').click()
  await expect(page.locator('[name=body_bn]')).toHaveValue(/\{student_name\}/)
  await page.locator('[data-action="to-review"]').click()
  const review = page.locator('[data-testid="review"]')
  await expect(review.locator('dl')).toContainText('৳')
  await expect(review.locator('p').first()).not.toContainText('{student_name}')
  // the demo's wallet is empty, unless another test has filled it: then there is a send button instead of the reason
  await expect(review.locator('[data-testid="problem"], [data-action="launch"]')).toHaveCount(1)
  await review.locator('[data-action="drop"]').click()
  await page.getByRole('alertdialog').getByRole('button', { name: 'বাদ দিন' }).click()
  await expect(page.locator('[data-campaign]', { hasText: title })).toHaveAttribute('data-status', 'cancelled')
  noErrors()
})
