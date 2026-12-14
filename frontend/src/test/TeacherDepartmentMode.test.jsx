import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useStaffDepartmentStore } from '../store/staffDepartmentStore'
import PeopleAccess from '../pages/admin/access/PeopleAccess'

vi.mock('../api/axios', async (orig) => {
  const real = (await orig()).default
  return { default: Object.assign(real, { get: vi.fn(), put: vi.fn(), post: vi.fn(), patch: vi.fn() }), bindAuthStore: (await orig()).bindAuthStore }
})
const header = () => api.interceptors.request.handlers.find(h => h)?.fulfilled({ headers: {} }).headers['X-Department-Id']

// D206 TDM.4: a teacher's request names the selected department only from the department pages (/staff/...), never from their own
// teacher pages; the admin's access screen shows a teacher's departments and duties under their switches
describe('teacher department mode on screen (D206 TDM.4)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en'); useStaffDepartmentStore.getState().select({ id: 7, name: 'Office' }, ['staff.lead.read']) })
  afterEach(() => { useStaffDepartmentStore.getState().clear(); useAuthStore.setState({ role: null }); window.history.pushState({}, '', '/') })

  it('sends the department only from the department pages', () => {
    useAuthStore.setState({ role: 'teacher' })
    window.history.pushState({}, '', '/staff/leads')
    expect(header()).toBe('7')
    window.history.pushState({}, '', '/teacher/attendance')
    expect(header()).toBeUndefined()
    useAuthStore.setState({ role: 'institution_staff' })
    expect(header()).toBe('7')                                 // staff: always, as before
  })

  // D322 ACC.2: departments are no longer set on the access screen; it shows the page levels instead
  it('the access screen no longer shows a teacher\'s departments (D322 ACC.2)', async () => {
    api.get.mockImplementation((url) => Promise.resolve({ data: url === '/teachers' ? { data: [{ id: 1, user_id: 11, name: 'Karim' }] }
      : url === '/admin/page-grants' ? { data: { groups: { reports: ['reports'] }, people: [{ user_id: 11, name: 'Karim', role: 'teacher', pages: [], access: {} }] } } : { data: [] } }))
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PeopleAccess /></MemoryRouter></QueryClientProvider>)
    const who = await screen.findByLabelText('Teacher or staff member')
    await waitFor(() => expect(who.querySelectorAll('option')).toHaveLength(2))
    fireEvent.change(who, { target: { value: '11' } })
    expect(await screen.findByTestId('page-grants')).toBeInTheDocument()
    expect(screen.queryByTestId('access-staff')).toBeNull()
  })
})
