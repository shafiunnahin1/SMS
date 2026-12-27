import { test, expect } from '@playwright/test'
import { login, tenantOf } from './helpers.js'

// D379 LGL.1: the admin publishes the terms from the general settings; the public page shows them without the draft note
test('the terms of service are published from the general settings', async ({ page }, ti) => {
  await login(page, ...tenantOf(ti).admin)
  await page.goto('/admin/settings/general')
  const box = page.getByTestId('legal-edit-terms')
  await box.locator('[name=terms_bn]').fill('# আমাদের শর্ত\n{{institution_name}} এই শর্ত দিয়েছে।\n- নিয়ম মানুন')
  await Promise.all([page.waitForResponse(r => r.url().endsWith('/legal/terms/publish') && r.ok()), box.locator('[data-action=publish-terms]').click()])
  await expect(box.getByText('শেষ প্রকাশ')).toBeVisible()
  await page.goto('/terms')
  await expect(page.getByTestId('legal-terms').locator('h1')).toHaveText('আমাদের শর্ত')
  await expect(page.getByTestId('legal-terms')).not.toContainText('{{')
  await expect(page.getByTestId('legal-draft')).toHaveCount(0)
})
