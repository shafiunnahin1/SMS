import { describe, it, expect } from 'vitest'
import { mergedNav, MINE } from '../features/admin-panel/adminPanel'
import { MENU } from '../nav/menu'

const flat = (nav) => nav.flatMap(i => i.children ?? [i])

// D322 ACC.6: the rest of the own work; only profile, dashboard and (until ACC.9) "my department" stay outside the admin groups
describe('remaining mine views (D322 ACC.6)', () => {
  it.each(['teacher', 'accountant'])('%s: every old item still opens, and only profile / dashboard / department stay outside', (role) => {
    const nav = mergedNav(MENU[role], MENU.admin, [], role)
    for (const i of flat(MENU[role])) expect(flat(nav).map(x => x.path)).toContain(i.path)
    const outside = flat(nav).filter(i => !i.key.startsWith('admin:') && !i.key.startsWith('mine:')).map(i => i.key)
    expect(outside.every(k => ['dashboard', 'profile', 'departments'].includes(k))).toBe(true)
  })

  // D322 ACC.9: a staff member's own pages needed a department; with departments gone their work is only the ticked admin pages
  it('a staff member has no own-work pages any more; ticked admin pages are their menu', () => {
    expect(MINE.institution_staff).toEqual({})
    const nav = mergedNav([], MENU.admin, ['leads', 'library'], 'institution_staff')
    expect(flat(nav).map(i => i.path)).toEqual(['/admin/leads', '/admin/library'])
    expect(flat(nav).every(i => i.key.startsWith('admin:'))).toBe(true)
  })
})
