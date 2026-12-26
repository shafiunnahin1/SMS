import { describe, it, expect } from 'vitest'
import { mergedNav, ownRedirect, ownHidden, MINE } from '../features/admin-panel/adminPanel'
import { MENU } from '../nav/menu'

const flat = (nav) => nav.flatMap(i => i.children ?? [i])
const adminKeys = new Set(flat(MENU.admin).map(i => i.key))

// D353 ONEP.1 (replaces D322 ACC.5's "mine | all"): money work is the admin page itself; the own salary slips stay own.
// D359 PGR.1: payroll and salary revisions can be ticked now, so the accountant has them with a tick only
describe('money one page per admin page (D353 ONEP.1)', () => {
  it('the accountant counter is the fee collection page: gone when "none", at the admin address when ticked', () => {
    expect(flat(mergedNav(MENU.accountant, MENU.admin, [], 'accountant')).find(i => i.key === 'admin:collect')).toBeUndefined()
    expect(flat(mergedNav(MENU.accountant, MENU.admin, ['collect'], 'accountant')).find(i => i.key === 'admin:collect').path).toBe('/admin/fees/collect')
    expect(ownRedirect('accountant', ['collect'], '/accountant/fees/collect')).toBe('/admin/fees/collect')
    expect(ownHidden('accountant', [], '/accountant/fees/collect')).toBe(true)
  })

  it('own salary stays, also beside a ticked payroll page', () => {
    expect(flat(mergedNav(MENU.teacher, MENU.admin, [], 'teacher')).find(i => i.key === 'admin:hr-payroll').path).toBe('/teacher/salary')
    expect(ownHidden('teacher', [], '/teacher/salary')).toBe(false)
    const own = flat(mergedNav(MENU.teacher, MENU.admin, [], 'teacher'))
    expect(own.find(i => i.path === '/teacher/salary').label).toBe(flat(MENU.teacher).find(i => i.path === '/teacher/salary').label)   // own name, not "payroll"
    const names = own.filter(i => i.key.startsWith('admin:') || i.key.startsWith('mine:')).map(i => i.label)
    expect(new Set(names).size).toBe(names.length)   // no two items with the same name (messages and notices)
    const ticked = flat(mergedNav(MENU.teacher, MENU.admin, ['hr-payroll'], 'teacher')).map(i => i.path)
    expect(ticked).toEqual(expect.arrayContaining(['/admin/hr/payroll', '/teacher/salary']))
    expect(ownRedirect('teacher', ['hr-payroll'], '/teacher/salary')).toBeNull()
  })

  it.each([['payroll', '/accountant/hr/payroll', 'hr-payroll', '/admin/hr/payroll'], ['revisions', '/accountant/hr/revisions', 'hr-revisions', '/admin/hr/revisions']])(
    'the accountant\'s %s page: gone when "none" (the server refuses it), at the admin address when ticked', (_, own, key, admin) => {
      const paths = (pages) => flat(mergedNav(MENU.accountant, MENU.admin, pages, 'accountant')).map(i => i.path)
      expect(flat(MENU.accountant).map(i => i.path)).toContain(own)
      expect(paths([])).not.toContain(own)
      expect(paths([])).not.toContain(admin)
      expect(ownHidden('accountant', [], own)).toBe(true)
      expect(paths([key])).toContain(admin)
      expect(paths([key])).not.toContain(own)
      expect(ownHidden('accountant', [key], own)).toBe(false)
      expect(ownRedirect('accountant', [key], own)).toBe(admin)
    })

  it('every mapped admin page exists', () => {
    for (const r of Object.keys(MINE)) for (const k of Object.values(MINE[r])) expect(adminKeys.has(k) || k === 'year-end').toBe(true)
  })
})
