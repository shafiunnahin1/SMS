import { describe, it, expect } from 'vitest'
import { mergedNav, MINE } from '../features/admin-panel/adminPanel'
import { MENU } from '../nav/menu'

const flat = (nav) => nav.flatMap(i => i.children ?? [i])

// D353 ONEP.1: everything ticked = every old own page is reachable as its admin page (or stays own); only profile / dashboard /
// department sit outside the admin groups
describe('remaining own pages (D353 ONEP.1)', () => {
  const all = flat(MENU.admin).map(i => i.key)
  it.each(['teacher', 'accountant'])('%s: with every page ticked each old item opens, and only profile / dashboard / department stay outside', (role) => {
    const nav = mergedNav(MENU[role], MENU.admin, all, role)
    const paths = flat(nav).map(x => x.path)
    for (const i of flat(MENU[role])) {
      const k = MINE[role][i.path]
      expect(paths).toContain(k && paths.includes(flat(MENU.admin).find(a => a.key === k)?.path) ? flat(MENU.admin).find(a => a.key === k).path : i.path)
    }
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
