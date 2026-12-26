import { test, expect } from '@playwright/test'
import { login, tenantOf, watchConsole } from './helpers.js'

const PARENT = ['01900000001', 'Parent@1234']
const TEACHER = ['teacher@dhanmondischool.edu.bd', 'Teacher@1234']

const whoAmI = (page) => page.evaluate(() => fetch('/api/v1/auth/me', { headers: { Accept: 'application/json' } }).then(r => r.json()).then(r => r.data.user))

// D374 (3), D375 MSG.1 (school demo): a parent writes, the teacher answers, the admin opens it after a complaint and both see the date
test('MSG.1 messages: parent and teacher write, the admin opens it with a reason', async ({ browser }, testInfo) => {
  test.setTimeout(120_000)
  const stamp = Date.now().toString().slice(-6)
  const { baseURL } = testInfo.project.use
  const as = async (who) => { const c = await browser.newContext({ baseURL }); const page = await c.newPage(); const noErrors = watchConsole(page); await login(page, ...who); return { page, done: async () => { noErrors(); await c.close() } } }
  const write = async (page, text) => {
    const form = page.locator('[data-testid="message-form"]')
    await form.locator('textarea').fill(text)
    await form.locator('button[type=submit]').click()
    await expect(page.locator('[data-testid="bubbles"]')).toContainText(text)
    await expect(form.locator('textarea')).toHaveValue('')
  }

  const parent = await as(PARENT)
  const me = (await whoAmI(parent.page)).id
  await parent.page.goto('/parent/messages')
  await expect(parent.page.locator('[data-testid="messages-notice"]')).toBeVisible()
  const teacher = await as(TEACHER)
  const teacherUser = await whoAmI(teacher.page)
  await parent.page.locator(`[data-person="${teacherUser.id}"]`).click()
  await write(parent.page, `Question ${stamp}`)

  await teacher.page.goto('/teacher/messages')
  await teacher.page.locator(`[data-person="${me}"]`).click()
  await expect(teacher.page.locator('[data-testid="bubbles"]')).toContainText(`Question ${stamp}`)
  await write(teacher.page, `Answer ${stamp}`)

  const admin = await as(tenantOf(testInfo).admin)
  await admin.page.goto('/admin/settings/parent-portal')
  const card = admin.page.locator('[data-testid="complaint"]')
  await card.locator('input[name=parent_search]').fill(PARENT[0])
  await card.locator('select[name=parent]').selectOption(String(me))
  await card.locator('input[name=teacher_search]').fill(teacherUser.name)
  await card.locator('select[name=teacher]').selectOption(String(teacherUser.id))
  await card.locator('input[name=reason]').fill(`Complaint ${stamp}`)
  await card.locator('button[type=submit]').click()
  await expect(card).toContainText(`Answer ${stamp}`)
  await expect(card.locator('textarea')).toHaveCount(0)
  await admin.done()

  await parent.page.reload()
  await expect(parent.page.locator('[data-testid="opened-by-admin"]')).toBeVisible()
  await expect(parent.page.locator('body')).not.toContainText(`Complaint ${stamp}`)
  await parent.done()
  await teacher.done()
})
