import { describe, it, expect } from 'vitest'
import { mergedNav, ownRedirect, ownHidden, MINE } from '../features/admin-panel/adminPanel'
import { MENU } from '../nav/menu'

const flat = (nav) => nav.flatMap(i => i.children ?? [i])
const adminKeys = new Set(MENU.admin.flatMap(i => i.children ?? [i]).map(i => i.key))

// D353 ONEP.1 (replaces D322 ACC.4's "mine | all"): a teacher's class / attendance / exam work is the admin page itself -
// "none" hides it, view or edit opens one page at its admin address
describe('teacher one page per admin page (D353 ONEP.1)', () => {
  it('nothing ticked: the own-work pages with an admin page are gone; own matters stay', () => {
    const paths = flat(mergedNav(MENU.teacher, MENU.admin, [], 'teacher')).map(i => i.path)
    for (const p of ['/teacher/attendance', '/teacher/marks', '/teacher/exams', '/teacher/batches', '/teacher/homework']) expect(paths).not.toContain(p)
    for (const p of ['/teacher/salary', '/teacher/leave', '/teacher/payouts']) expect(paths).toContain(p)
    expect(paths.some(p => p?.startsWith('/admin/'))).toBe(false)
  })

  it('a ticked page opens once, at its admin address, with the admin name', () => {
    const nav = mergedNav(MENU.teacher, MENU.admin, ['attendance', 'exams'], 'teacher')
    const att = flat(nav).find(i => i.key === 'admin:attendance')
    expect(att.path).toBe('/admin/attendance')
    expect(att.label).toBe(flat(MENU.admin).find(i => i.key === 'attendance').label)
    expect(flat(nav).filter(i => i.path === '/teacher/attendance' || i.path === '/teacher/marks')).toEqual([])   // no second copy
    expect(nav.find(i => i.key === 'admin:exam-group').children.map(i => i.path)).toEqual(['/admin/exams'])
  })

  it('a ticked page without own work is added at its admin address', () => {
    const nav = mergedNav(MENU.teacher, MENU.admin, ['visitors'], 'teacher')
    expect(flat(nav).find(i => i.key === 'admin:visitors').path).toBe('/admin/visitors')
  })

  it('an old own address leads to the admin page when ticked, and is gone when "none"; own matters stay', () => {
    expect(ownRedirect('teacher', ['attendance'], '/teacher/attendance')).toBe('/admin/attendance')
    expect(ownRedirect('teacher', ['exams'], '/teacher/marks/5/7')).toBe('/admin/exams')
    expect(ownRedirect('teacher', ['results'], '/teacher/marks/5/7')).toBe('/admin/exams')   // D323: an older results grant
    expect(ownHidden('teacher', [], '/teacher/attendance')).toBe(true)
    expect(ownHidden('teacher', ['attendance'], '/teacher/attendance')).toBe(false)
    expect(ownHidden('teacher', [], '/teacher/leave/students')).toBe(true)
    for (const p of ['/teacher/leave', '/teacher/salary', '/teacher/payouts', '/notices', '/teacher/profile']) {
      expect(ownHidden('teacher', [], p)).toBe(false)
      expect(ownRedirect('teacher', [], p)).toBeNull()
    }
  })

  // D200 / D366: the asked teacher accepts or declines a cover and names a substitute for their own leave there - the admin's page
  // (the desk that offers the periods) has neither, and the server keeps this own work whatever is ticked (AdminPanel OWN_KEEPS)
  it('the covers asked of me stay, with nothing ticked and beside the ticked desk', () => {
    const own = flat(MENU.teacher).find(i => i.path === '/teacher/substitutions')
    for (const pages of [[], ['substitution']]) {
      expect(ownHidden('teacher', pages, own.path)).toBe(false)
      expect(ownRedirect('teacher', pages, own.path)).toBeNull()
      const items = flat(mergedNav(MENU.teacher, MENU.admin, pages, 'teacher'))
      expect(items.filter(i => i.path === own.path).map(i => i.label)).toEqual([own.label])
      expect(items.some(i => i.path === '/admin/academic/substitutions')).toBe(pages.length > 0)
    }
  })

  it('every mapped admin page exists', () => {
    for (const k of Object.values(MINE.teacher)) expect(adminKeys.has(k) || k === 'year-end').toBe(true)
  })
})
