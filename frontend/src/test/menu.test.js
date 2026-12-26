import { buildNav, MENU } from '../nav/menu'

const R1 = { modules: ['students', 'enrollments', 'attendance', 'fees', 'exams', 'sms', 'reports', 'data_migration'], settings: { use_programs: true }, roles: ['admin', 'teacher', 'parent', 'accountant'], release: 'R1' }
const keys = (nav) => nav.flatMap(i => [i.key, ...(i.children ?? []).map(c => `${i.key}.${c.key}`)])

describe('buildNav', () => {
  it('shows only shipped modules and releases', () => {
    const k = keys(buildNav('admin', R1))
    expect(k).toContain('registration.students')   // D285 (5) MNU.1: students sit in the Registration group
    expect(k).toContain('fees.collect')
    expect(k).not.toContain('fees.waivers')          // since R2
    expect(k).not.toContain('fees.expenses')         // module not in R1
    expect(k).not.toContain('settings.appearance')   // since R2
  })

  it('takes the batch/program labels from the institution terms (D5)', () => {
    const nav = buildNav('admin', R1, (k) => ({ batches: 'ব্যাচসমূহ', programs: 'কোর্সসমূহ' })[k])
    const academic = nav.find(i => i.key === 'academic')
    expect(academic.children.map(c => c.label)).toEqual(['কোর্সসমূহ', 'ব্যাচসমূহ', 'বিষয়'])
  })

  it('hides programs when the institution does not use them and teachers when the type has none', () => {
    const k = keys(buildNav('admin', { ...R1, settings: { use_programs: false }, roles: ['admin', 'parent'] }))
    expect(k).not.toContain('academic.programs')
    expect(k).not.toContain('registration.teachers')
  })

  it('has at most four bottom-bar items per role (mobile-compact)', () => {
    for (const role of Object.keys(MENU)) {
      const flat = buildNav(role, R1).flatMap(i => i.children ?? [i])
      expect(flat.filter(i => i.primary).length).toBeLessThanOrEqual(4)
    }
  })
})

it('a menu label without a translation falls back to the Bengali text itself, never to English (ar -> bn)', async () => {
  const { default: i18n, navLabel } = await import('../i18n')
  await i18n.changeLanguage('ar')
  expect(navLabel('ড্যাশবোর্ড')).toBe('ড্যাশবোর্ড')
  await i18n.changeLanguage('en')
  expect(navLabel('ড্যাশবোর্ড')).toBe('Dashboard')
  await i18n.changeLanguage('bn')
})

it('every R1 Bengali menu label of every role has an English translation (term keys and Latin labels are not nav text)', async () => {
  const { default: i18n, navLabel } = await import('../i18n')
  const missing = []
  for (const role of ['admin', 'teacher', 'accountant', 'parent', 'student', 'super_admin']) {
    const all = buildNav(role, { ...R1, settings: { ...R1.settings, parent_portal: true }, roles: [...R1.roles, role] })
    for (const item of all.flatMap(i => [i, ...(i.children ?? [])])) if (/[\u0980-\u09FF]/.test(item.label) && navLabel(item.label, 'en') === item.label) missing.push(`${role}: ${item.label}`)
  }
  expect(missing).toEqual([])
  expect(i18n.language).toBeDefined()
})

it('D285 (5) MNU.1: the admin menu is grouped Registration, Attendance, Class, Exams, Fees, Communication, Staff, Campus, Specialised', () => {
  const all = { modules: ['students', 'enrollments', 'attendance', 'routine', 'exams', 'fees', 'notices', 'hr_payroll', 'library', 'hifz', 'reports'], settings: {}, roles: ['admin', 'teacher'], release: 'R7' }
  expect(buildNav('admin', all).map(i => i.key)).toEqual(['dashboard', 'profile', 'registration', 'attendance-group', 'academic', 'exam-group', 'fees', 'communication', 'hr', 'campus', 'specialised', 'reports', 'settings'])
  // a module the institution has not bought is hidden (its API answers 403 module_disabled)
  const k = keys(buildNav('admin', { ...all, modules: all.modules.filter(m => m !== 'hr_payroll') }))
  expect(k).not.toContain('hr.hr-payroll')
  expect(k).toContain('registration.staff-accounts')   // D311 MNU.3: moved from the Staff group
  expect(keys(buildNav('admin', all))).toContain('registration.hr-staff')
})

it('D374 (9) SAP.7: the platform\'s menu has no payout accounts and no settlements until a real gateway collects for it', () => {
  const k = keys(buildNav('super_admin', { modules: [], settings: {}, roles: [], release: 'R3' }))
  expect(k).toEqual(expect.arrayContaining(['online', 'senders']))
  expect(k.filter(x => ['payouts', 'settlements'].includes(x))).toEqual([])
})
