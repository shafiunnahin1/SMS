import { describe, it, expect } from 'vitest'
import { mergedNav, ownRedirect, ownHidden, MINE } from '../features/admin-panel/adminPanel'
import { MENU } from '../nav/menu'

const flat = (nav) => nav.flatMap(i => i.children ?? [i])
const adminKeys = new Set(flat(MENU.admin).map(i => i.key))

// D353 ONEP.1 (replaces D322 ACC.5's "mine | all"): money work is the admin page itself; never-grantable payroll stays own
describe('money one page per admin page (D353 ONEP.1)', () => {
  it('the accountant counter is the fee collection page: gone when "none", at the admin address when ticked', () => {
    expect(flat(mergedNav(MENU.accountant, MENU.admin, [], 'accountant')).find(i => i.key === 'admin:collect')).toBeUndefined()
    expect(flat(mergedNav(MENU.accountant, MENU.admin, ['collect'], 'accountant')).find(i => i.key === 'admin:collect').path).toBe('/admin/fees/collect')
    expect(ownRedirect('accountant', ['collect'], '/accountant/fees/collect')).toBe('/admin/fees/collect')
    expect(ownHidden('accountant', [], '/accountant/fees/collect')).toBe(true)
  })

  it('own salary stays (payroll is never granted); the accountant\'s payroll and revisions stay too', () => {
    expect(flat(mergedNav(MENU.teacher, MENU.admin, [], 'teacher')).find(i => i.key === 'admin:hr-payroll').path).toBe('/teacher/salary')
    expect(ownHidden('teacher', [], '/teacher/salary')).toBe(false)
    const own = flat(mergedNav(MENU.teacher, MENU.admin, [], 'teacher'))
    expect(own.find(i => i.path === '/teacher/salary').label).toBe(flat(MENU.teacher).find(i => i.path === '/teacher/salary').label)   // own name, not "payroll"
    const names = own.filter(i => i.key.startsWith('admin:') || i.key.startsWith('mine:')).map(i => i.label)
    expect(new Set(names).size).toBe(names.length)   // no two items with the same name (messages and notices)
    const paths = flat(mergedNav(MENU.accountant, MENU.admin, [], 'accountant')).map(i => i.path)
    for (const p of flat(MENU.accountant).map(i => i.path).filter(p => ['/accountant/hr/payroll', '/accountant/hr/revisions'].includes(p))) expect(paths).toContain(p)
  })

  it('every mapped admin page exists', () => {
    for (const r of Object.keys(MINE)) for (const k of Object.values(MINE[r])) expect(adminKeys.has(k) || k === 'year-end').toBe(true)
  })
})
