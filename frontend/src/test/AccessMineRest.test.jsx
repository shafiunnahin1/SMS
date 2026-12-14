import { describe, it, expect } from 'vitest'
import { mergedNav, MINE } from '../features/admin-panel/adminPanel'
import { MENU } from '../nav/menu'

const flat = (nav) => nav.flatMap(i => i.children ?? [i])

// D322 ACC.6: the rest of the own work; only profile, dashboard and (until ACC.9) "my department" stay outside the admin groups
describe('remaining mine views (D322 ACC.6)', () => {
  it.each(['teacher', 'accountant', 'institution_staff'])('%s: every old item still opens, and only profile / dashboard / department stay outside', (role) => {
    const nav = mergedNav(MENU[role], MENU.admin, [], role)
    for (const i of flat(MENU[role])) expect(flat(nav).map(x => x.path)).toContain(i.path)
    const outside = flat(nav).filter(i => !i.key.startsWith('admin:') && !i.key.startsWith('mine:')).map(i => i.key)
    expect(outside.every(k => ['dashboard', 'profile', 'departments'].includes(k))).toBe(true)
  })

  it('a staff member\'s referrals ride with admission requests under the same admin group', () => {
    const nav = mergedNav(MENU.institution_staff, MENU.admin, [], 'institution_staff')
    const g = nav.find(i => i.children?.some(c => c.key === 'admin:leads'))
    expect(g.children.map(c => c.path)).toEqual(expect.arrayContaining(['/staff/leads', '/staff/referrals']))
    expect(MINE.institution_staff['/staff/referrals']).toBe('leads')
  })
})
