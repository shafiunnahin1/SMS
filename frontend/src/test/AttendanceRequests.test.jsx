import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import MyAttendance from '../pages/r3/MyAttendance'
import { StaffAttendance } from '../pages/r3/Hr'
import { mergedNav } from '../features/admin-panel/adminPanel'
import { MENU } from '../nav/menu'
import { targetOf } from '../features/notifications/target'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const answer = (map) => api.get.mockImplementation(u => Promise.resolve({ data: map[u] ?? { data: [] } }))

beforeEach(() => {
  vi.clearAllMocks(); i18n.changeLanguage('en')
  useAuthStore.setState({ role: 'admin', user: { id: 1, role: 'admin' } })
  useInstitutionStore.setState({ modules: ['teacher_attendance'] })
  useUiStore.setState({ addToast: vi.fn(), openConfirm: ({ onConfirm }) => onConfirm() })
  api.post.mockResolvedValue({ data: { data: {} } })
})

// D383 (11)-(13) WIFI.6
describe('attendance requests', () => {
  it('a person sees the own day, asks, and withdraws', async () => {
    answer({ '/presence/me': { data: { date: '2026-11-18', row: null, on_leave: false } }, '/presence/requests': { days_back: 3, data: [{ id: 5, date: '2026-11-17', check_in: '09:00', check_out: null, status: 'pending' }] } })
    wrap(<MyAttendance />)
    await screen.findByText('No attendance yet today.')
    expect(screen.getByRole('button', { name: 'Send request' }).disabled).toBe(true)
    fireEvent.change(screen.getByLabelText('In'), { target: { value: '09:05' } })
    fireEvent.click(screen.getByRole('button', { name: 'Send request' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/presence/requests', expect.objectContaining({ check_in: '09:05', check_out: null })))
    fireEvent.click(await screen.findByRole('button', { name: 'Withdraw' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/presence/requests/5/cancel', {}))
  })
  it('says so when the person has no record', async () => {
    answer({ '/presence/me': { data: null } }); wrap(<MyAttendance />)
    await screen.findByText(/no teacher or staff record/)
  })
  it('whoever enters the attendance corrects and decides, but not on the own', async () => {
    answer({ '/teacher-attendance/requests/teacher': { data: [{ id: 8, type: 'teacher', name: 'Rahima', date: '2026-11-18', check_in: '09:05', check_out: null, row: { status: 'late', check_in: '09:30', check_out: null }, own: false }] },
      '/teacher-attendance/requests/staff': { data: [{ id: 9, type: 'staff', name: 'Me', date: '2026-11-18', check_in: '09:00', check_out: null, row: null, own: true }] } })
    wrap(<StaffAttendance />)
    await screen.findByText('Attendance requests waiting: 2')
    expect(screen.getByText(/The day has now:/).textContent).toContain('09:30')
    expect(screen.getAllByRole('button', { name: 'Approve' })).toHaveLength(1)
    fireEvent.change(screen.getByLabelText('In'), { target: { value: '09:10' } })
    fireEvent.click(screen.getByRole('button', { name: 'Approve' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/teacher-attendance/requests/teacher/8/decision', { decision: 'approve', note: null, status: null, check_in: '09:10', check_out: null }))
  })
  it('names who has no entry and cancels a wrong one', async () => {
    answer({ '/teachers': { data: [{ id: 3, user_id: 30, name: 'Rahima', status: 'active' }, { id: 4, user_id: 31, name: 'Karim', status: 'active' }] }, '/teacher-attendance': { data: [{ teacher_id: 3, status: 'present', check_in: '09:00:00' }] } })
    wrap(<StaffAttendance />)
    expect((await screen.findByTestId('no-entry')).textContent).toBe('No entry for 1: Karim')
    expect(screen.queryAllByRole('button', { name: 'Karim Cancel entry' })).toEqual([])
    fireEvent.click(screen.getAllByRole('button', { name: 'Rahima Cancel entry' })[0])
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/teacher-attendance/cancel', expect.objectContaining({ teacher_id: 3 })))
  })
  it('a message opens its page', () => {
    const nav = [{ key: 'my-attendance', path: '/teacher/my-attendance' }, { key: 'admin:t-att', path: '/admin/hr/attendance' }]
    expect(targetOf({ type: 'presence_request' }, 'teacher', nav)).toBe('/teacher/my-attendance')
    const own = mergedNav(MENU.teacher, MENU.admin, [], 'teacher')
    expect(targetOf({ type: 'presence_out' }, 'teacher', own)).toBe('/teacher/my-attendance')
    const ticked = mergedNav(MENU.accountant, MENU.admin, ['t-att'], 'accountant')
    expect(targetOf({ type: 'presence_out' }, 'accountant', ticked)).toBe('/accountant/my-attendance')
    expect(targetOf({ type: 'request_waiting', data: { of: 'staff_attendance' } }, 'accountant', ticked)).toBe('/admin/hr/attendance')
    expect(targetOf({ type: 'presence_out' }, 'institution_staff', MENU.institution_staff)).toBe('/staff/my-attendance')
    expect(targetOf({ type: 'request_waiting', data: { of: 'staff_attendance' } }, 'teacher', nav)).toBe('/admin/hr/attendance')
  })
})
