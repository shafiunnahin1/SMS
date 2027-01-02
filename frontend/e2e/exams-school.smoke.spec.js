import { test, expect } from '@playwright/test'
import { DEMO_TEACHER, login, newExam, tickPages, watchConsole } from './helpers.js'
import { TENANTS } from '../playwright.config.js'

// Step 4.5 Done When (school): the admin creates an exam for Class 10 (its subjects come along); the demo teacher - Class 10's
// subject teacher - enters a mark and gets the server's grade; the admin publishes; the parent of "ছাত্র 1" sees the result.
// Only the school project runs this file (playwright.config.js testIgnore).
test('4.5 exam: create, teacher enters marks, publish, the parent sees it', async ({ page, browser }, testInfo) => {
  const noErrors = watchConsole(page)
  const name = `Exam ${Date.now().toString().slice(-6).replace(/4/g, '7')}`   // never contains "404": the 4.7 panel check reads every page for "404"
  await login(page, ...TENANTS.school.admin)
  await newExam(page, name, 'Class 10')
  await expect(page.locator('[data-testid="exam-subjects"] fieldset').first()).toBeVisible()
  const examUrl = page.url()
  await tickPages(page, DEMO_TEACHER.name, ['exams'])      // D353 ONEP.1: marks are entered on the exams page the admin ticks

  const teacher = await (await browser.newContext({ baseURL: testInfo.project.use.baseURL })).newPage()
  const teacherErrors = watchConsole(teacher)
  await login(teacher, ...DEMO_TEACHER.login)
  await teacher.goto('/teacher/marks')                     // the old address leads to the exams page: year > group > exam > subject
  await expect(teacher).toHaveURL(/\/admin\/exams$/)
  await teacher.locator(`[data-action="open-folder"][data-folder="${new Date().getFullYear()}"]`).click()
  await teacher.locator('[data-action="open-folder"]', { hasText: `Group ${name}` }).click()
  await teacher.locator('main').getByRole('link').filter({ has: teacher.getByText(name, { exact: true }) }).click()
  await teacher.locator('[data-testid="subject-folder"]', { hasText: 'বাংলা' }).locator('[data-action="open-subject"]').click()
  await expect(teacher).toHaveURL(/\/admin\/exams\/\d+\/entry\/\d+$/)
  const row = teacher.locator('[data-row]').filter({ has: teacher.getByText('ছাত্র 1', { exact: true }) })
  await row.locator('input[type="number"]').fill('85')
  await teacher.locator('[data-action="save"]').click()
  await expect(row.locator('[data-testid="grade"]')).toHaveText('A+')
  teacherErrors()

  await page.goto(examUrl)
  await page.getByRole('button', { name: 'ফল প্রকাশ' }).click()
  await page.getByRole('alertdialog').getByRole('button', { name: 'ফল প্রকাশ' }).click()
  await expect(page.locator('[data-testid="page-header"]')).toContainText(/প্রকাশিত/)
  noErrors()

  const parent = await (await browser.newContext({ baseURL: testInfo.project.use.baseURL })).newPage()
  const parentErrors = watchConsole(parent)
  await login(parent, '01900000001', 'Parent@1234')
  await parent.goto('/parent/results')
  await parent.getByRole('tab', { name: 'ছাত্র 1', exact: true }).click()
  await expect(parent.locator('[data-testid="parent-exam"]', { hasText: name })).toContainText('A+')
  parentErrors()
})
