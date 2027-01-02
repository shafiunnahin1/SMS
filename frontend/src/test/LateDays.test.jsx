import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import { LateDays, StaffAttendance } from '../pages/r3/Hr'
import { DayGroups } from '../features/hr/PayrollRules'

// D400 (4) PRL.4: excusing a late day, and the days without an entry on the attendance page
vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const answer = (map) => api.get.mockImplementation((u, o) => { const v = map[u]; return Promise.resolve({ data: { data: (typeof v === 'function' ? v(o?.params ?? {}) : v) ?? [] } }) })
const row = (o) => ({ id: 1, type: 'staff', name: 'Karim', date: '2027-01-03', check_in: '09:40', excused: false, reason: null, excused_by: null, own: false, closed: false, ...o })

beforeEach(() => {
  vi.clearAllMocks(); i18n.changeLanguage('en')
  useAuthStore.setState({ role: 'admin', user: { id: 1, role: 'admin' } })
  useInstitutionStore.setState({ modules: ['hr_payroll', 'teacher_attendance'] })
  useUiStore.setState({ addToast: vi.fn(), openConfirm: ({ onConfirm }) => onConfirm() })
  api.post.mockResolvedValue({ data: {} }); api.delete.mockResolvedValue({ data: {} })
})

describe('the page of the late days', () => {
  it('excuses with a reason, takes one back, and offers nothing on the own or a closed day', async () => {
    answer({ '/teacher-attendance/late': [row(), row({ id: 2, type: 'teacher', name: 'Rahima', excused: true, reason: 'Rain', excused_by: 'Head' }), row({ id: 3, name: 'Me', own: true }), row({ id: 4, name: 'Paid', closed: true })] })
    wrap(<LateDays />)
    fireEvent.click(await screen.findByRole('button', { name: 'Karim Excuse' }))
    const submit = screen.getByRole('button', { name: 'Excuse' })
    expect(submit.disabled).toBe(true)
    fireEvent.change(screen.getByLabelText(/Reason for excusing/), { target: { value: ' Bus strike ' } })
    fireEvent.click(submit)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/teacher-attendance/late/staff/1', { reason: 'Bus strike' }))
    expect(screen.getByText('Rain (Head)')).toBeTruthy()
    fireEvent.click(screen.getByRole('button', { name: 'Rahima Take back' }))
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/teacher-attendance/late/teacher/2'))
    for (const n of ['Me', 'Paid']) expect(screen.queryByRole('button', { name: new RegExp(n) })).toBeNull()
  })
})

describe('the attendance page', () => {
  it('lists the days without an entry, opens the pressed day and marks an excused late', async () => {
    answer({ '/teachers': [{ id: 3, user_id: 30, name: 'Rahima', status: 'active' }], '/teacher-attendance': ({ date }) => (date === '2026-12-30' ? [{ id: 1, teacher_id: 3, status: 'late', check_in: '09:40:00', late_excused: true }] : []),
      '/teacher-attendance/missing': [{ date: '2026-12-30', people: [{ type: 'staff', id: 7, name: 'Karim' }, { type: 'staff', id: 8, name: 'Salam' }] }] })
    wrap(<StaffAttendance />)
    const box = within(await screen.findByTestId('missing-days'))
    fireEvent.click(await box.findByRole('button', { name: /2 people.*Karim, Salam/ }))
    await waitFor(() => expect(screen.getByLabelText('Date').value).toBe('2026-12-30'))
    expect((await screen.findAllByText('Late (excused)')).length).toBeGreaterThan(0)
  })
})

it('shows the excused late days apart in the pay', () => {
  render(<DayGroups days={{ present_days: 20, late_count: 2, excused_late_count: 1, leave_days: 0, absent_days: 0, unmarked: 0, uncounted_days: 0 }} />)
  expect(screen.getByText(/17/).textContent).toBe('Present 17 · Late 2 · Late, excused 1')
})
