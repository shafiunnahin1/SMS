import { describe, it, expect, vi, beforeEach } from 'vitest'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useStaffDepartmentStore } from '../store/staffDepartmentStore'
import { inPanel, grantedPaths, allowedPath, panelNav } from '../features/admin-panel/adminPanel'
import { MENU } from '../nav/menu'

vi.mock('../api/axios', async (orig) => {
  const real = (await orig()).default
  return { default: Object.assign(real, { get: vi.fn(), put: vi.fn(), post: vi.fn(), patch: vi.fn() }), bindAuthStore: (await orig()).bindAuthStore }
})
const headers = () => api.interceptors.request.handlers.find(h => h)?.fulfilled({ headers: {} }).headers
const at = (path) => window.history.pushState({}, '', path)

// D312 (5)(6) DLG.5: the admin panel of a granted teacher / accountant / staff member
describe('admin panel (D312 DLG.5)', () => {
  beforeEach(() => { useStaffDepartmentStore.setState({ department: { id: 7 } }) })

  it('sends X-Admin-Panel only inside /admin for a non-admin, and no department there', () => {
    useAuthStore.setState({ role: 'institution_staff', user: { role: 'institution_staff', admin_pages: ['students'] } })
    at('/admin/students')
    expect(headers()['X-Admin-Panel']).toBe('1')
    expect(headers()['X-Department-Id']).toBeUndefined()
    at('/staff/departments')
    expect(headers()['X-Admin-Panel']).toBeUndefined()
    expect(headers()['X-Department-Id']).toBe('7')
    useAuthStore.setState({ role: 'admin', user: { role: 'admin' } })
    at('/admin/students')
    expect(headers()['X-Admin-Panel']).toBeUndefined()
  })

  it('cuts the admin menu to granted pages and keeps the user on them', () => {
    expect(inPanel('teacher', '/admin/subjects')).toBe(true)
    expect(inPanel('admin', '/admin/subjects')).toBe(false)
    expect(inPanel('teacher', '/teacher/dashboard')).toBe(false)
    const pages = ['subjects', 'students']
    expect(grantedPaths(pages)).toEqual(['/admin/students', '/admin/academic/subjects'])
    expect(allowedPath(pages, '/admin/students/12')).toBe(true)
    expect(allowedPath(pages, '/admin/batches')).toBe(false)
    expect(allowedPath(pages, '/admin/dashboard')).toBe(false)
    const nav = panelNav(MENU.admin, pages)
    expect(nav.flatMap(i => i.children ?? [i]).map(i => i.key)).toEqual(['students', 'subjects'])
    expect(nav.map(i => i.key)).toEqual(['registration', 'academic'])
  })

  it('the department screens left the admin menu (D312 (6))', () => {
    const keys = MENU.admin.flatMap(i => i.children ?? [i]).map(i => i.key)
    expect(keys).not.toContain('departments')
    expect(keys).not.toContain('staff-mode')
    expect(keys).toContain('people-access')
  })
})
