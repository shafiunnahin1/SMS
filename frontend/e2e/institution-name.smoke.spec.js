import { test, expect } from '@playwright/test'
import { login, tenantOf } from './helpers.js'

// CONT.1: the admin writes the institution's name in the general settings; the header, the browser tab and the website follow. The old name is put back.
test('the name of the institution is changed in one place and shows everywhere', async ({ page }, ti) => {
  await login(page, ...tenantOf(ti).admin)
  await page.goto('/admin/settings/general')
  const field = page.locator('[data-testid=institution-names] [name=name]')
  await expect(field).not.toHaveValue('')
  const old = await field.inputValue(), next = `${old} (নতুন)`
  const save = async (name) => {
    await field.fill(name)
    await Promise.all([page.waitForResponse(r => r.url().endsWith('/admin/settings/general') && r.request().method() === 'PUT' && r.ok()), page.locator('form button[type=submit]').first().click()])
    await expect(page.locator('header, aside').getByText(name, { exact: true }).first()).toBeVisible()
  }
  try {
    await save(next)
    await expect(page.getByTestId('institution-name-log')).toContainText(next)
    await expect(page).toHaveTitle(new RegExp(next.replace(/[()]/g, '\\$&')))
    await page.goto('/')
    await expect(page.getByText(next).first()).toBeVisible()
    await page.goto('/privacy')
    await expect(page.getByText(next).first()).toBeVisible()
  } finally {
    await page.goto('/admin/settings/general')
    await expect(field).toHaveValue(next)
    await save(old)
  }
})
