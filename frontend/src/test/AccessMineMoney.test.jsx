import { describe, it, expect } from 'vitest'
import { mergedNav, mineAllAt, MINE } from '../features/admin-panel/adminPanel'
import { MENU } from '../nav/menu'

const flat = (nav) => nav.flatMap(i => i.children ?? [i])
const adminKeys = new Set(flat(MENU.admin).map(i => i.key))

// D322 ACC.5: money work (accountant, staff fee desk, a teacher's own salary and payouts) in the admin pages' "mine" view
describe('money mine views (D322 ACC.5)', () => {
  it.each(['accountant', 'institution_staff', 'teacher'])('every old %s menu item still opens from the new menu', (role) => {
    const paths = flat(mergedNav(MENU[role], MENU.admin, [], role)).map(i => i.path)
    for (const i of flat(MENU[role])) expect(paths).toContain(i.path)
  })

  it('the accountant counter is the fee collection page\'s mine view; ticked, "all" opens the admin page', () => {
    const c = flat(mergedNav(MENU.accountant, MENU.admin, [], 'accountant')).find(i => i.key === 'admin:collect')
    expect(c.path).toBe('/accountant/fees/collect')
    expect(mineAllAt('accountant', ['collect'], '/accountant/fees/collect')).toMatchObject({ all: '/admin/fees/collect', scope: 'mine' })
  })

  it('own salary has only "mine" (payroll is never granted, so no switch)', () => {
    expect(mineAllAt('teacher', [], '/teacher/salary')).toBeNull()
    expect(flat(mergedNav(MENU.teacher, MENU.admin, [], 'teacher')).find(i => i.key === 'admin:hr-payroll').path).toBe('/teacher/salary')
  })

  it('every mapped admin page exists', () => {
    for (const r of Object.keys(MINE)) for (const k of Object.values(MINE[r])) expect(adminKeys.has(k)).toBe(true)
  })
})
