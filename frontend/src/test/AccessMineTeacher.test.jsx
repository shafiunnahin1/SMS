import { describe, it, expect } from 'vitest'
import { mergedNav, mineAllAt, MINE } from '../features/admin-panel/adminPanel'
import { MENU } from '../nav/menu'

const flat = (nav) => nav.flatMap(i => i.children ?? [i])
const adminKeys = new Set(MENU.admin.flatMap(i => i.children ?? [i]).map(i => i.key))

// D322 ACC.4: a teacher's class / attendance / exam work sits in the admin pages' "mine" view
describe('teacher mine views (D322 ACC.4)', () => {
  it('every old teacher menu item still opens from the new menu', () => {
    const nav = mergedNav(MENU.teacher, MENU.admin, [], 'teacher')
    const paths = flat(nav).map(i => i.path)
    for (const i of flat(MENU.teacher)) expect(paths).toContain(i.path)
  })

  it('mapped own pages sit under the admin groups with the admin names; nothing ticked = no "all" page', () => {
    const nav = mergedNav(MENU.teacher, MENU.admin, [], 'teacher')
    const att = flat(nav).find(i => i.key === 'admin:attendance')
    expect(att.path).toBe('/teacher/attendance')
    expect(att.label).toBe(flat(MENU.admin).find(i => i.key === 'attendance').label)
    expect(flat(nav).some(i => i.path?.startsWith('/admin/'))).toBe(false)
    expect(nav.find(i => i.key === 'admin:exam-group').children.map(i => i.path)).toEqual(expect.arrayContaining(['/teacher/exams', '/teacher/marks']))
    expect(flat(nav).find(i => i.path === '/teacher/attendance' && !i.key.startsWith('admin:'))).toBeUndefined()   // no second copy
  })

  it('a ticked page without own work is added at its admin address', () => {
    const nav = mergedNav(MENU.teacher, MENU.admin, ['visitors'], 'teacher')
    expect(flat(nav).find(i => i.key === 'admin:visitors').path).toBe('/admin/visitors')
  })

  it('the mine | all switch appears only when the page is ticked, on both sides', () => {
    expect(mineAllAt('teacher', [], '/teacher/attendance')).toBeNull()
    expect(mineAllAt('teacher', ['attendance'], '/teacher/attendance')).toEqual({ key: 'attendance', mine: '/teacher/attendance', all: '/admin/attendance', scope: 'mine' })
    expect(mineAllAt('teacher', ['attendance'], '/admin/attendance')).toMatchObject({ mine: '/teacher/attendance', scope: 'all' })
    expect(mineAllAt('teacher', ['exams'], '/teacher/marks/5/7')).toMatchObject({ key: 'exams', all: '/admin/exams' })
    expect(mineAllAt('teacher', ['visitors'], '/admin/visitors')).toBeNull()   // no own work there
  })

  it('every mapped admin page exists', () => {
    for (const k of Object.values(MINE.teacher)) expect(adminKeys.has(k)).toBe(true)
  })
})
