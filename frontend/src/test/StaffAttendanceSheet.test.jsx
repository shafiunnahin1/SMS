import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import { HrReports, Leave, MyLeave, Payroll, StaffAttendance } from '../pages/r3/Hr'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const answer = (map) => api.get.mockImplementation((u, o) => { const v = map[u]; const d = typeof v === 'function' ? v(o?.params ?? {}) : v; return Promise.resolve({ data: Array.isArray(d) || !d ? { data: d ?? [] } : d }) })
const first = (els) => els[0]   // the list is drawn as a table and as cards

beforeEach(() => {
  vi.clearAllMocks(); i18n.changeLanguage('en')
  useAuthStore.setState({ role: 'admin', user: { id: 1, role: 'admin' } })
  useInstitutionStore.setState({ modules: ['hr_payroll', 'teacher_attendance'] })
  useUiStore.setState({ addToast: vi.fn(), openConfirm: ({ onConfirm }) => onConfirm() })
  api.post.mockResolvedValue({ data: { data: {} } })
})
const PEOPLE = {
  '/teachers': [{ id: 3, user_id: 30, name: 'Rahima', status: 'active' }, { id: 4, user_id: 31, name: 'Gone', status: 'inactive' }],
  '/hr/staff': ({ page = 1 }) => (page === 1 ? { data: [{ id: 7, user_id: null, name: 'Karim', status: 'active' }], meta: { last_page: 2 } } : { data: [{ id: 8, user_id: 50, name: 'Salam', status: 'active' }], meta: { last_page: 2 } }),
  '/teacher-attendance': [],
  '/hr/staff-attendance': [{ id: 1, staff_id: 7, status: 'late', check_in: '09:10:00', check_out: null }],
}

describe('the attendance page of teachers and staff', () => {
  it('lists every working person of all pages, fills the empty ones and sends only what changed', async () => {
    answer(PEOPLE); wrap(<StaffAttendance />)
    await screen.findAllByText('Salam')
    expect(screen.queryAllByText('Gone')).toEqual([])
    expect(first(screen.getAllByLabelText('Karim Status')).value).toBe('late')
    expect(first(screen.getAllByLabelText('Karim In')).value).toBe('09:10')
    fireEvent.click(screen.getByRole('button', { name: 'Everyone else present' }))
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(2))
    expect(api.post.mock.calls.map(c => [c[0], c[1].records])).toEqual([
      ['/teacher-attendance', [{ teacher_id: 3, status: 'present', check_in: null, check_out: null }]],
      ['/hr/staff-attendance', [{ staff_id: 8, status: 'present', check_in: null, check_out: null }]]])
  })
  it('leaves out one\'s own row for a person who works here by a tick', async () => {
    useAuthStore.setState({ role: 'teacher', user: { id: 30, role: 'teacher', admin_pages: ['t-att'], admin_page_access: { 't-att': 'edit' } } })
    answer(PEOPLE); wrap(<StaffAttendance />)
    await screen.findAllByText('Salam')
    expect(first(screen.getAllByLabelText('Rahima Status')).disabled).toBe(true)
    fireEvent.click(screen.getByRole('button', { name: 'Everyone else present' }))
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1))
    expect(api.post.mock.calls[0][0]).toBe('/hr/staff-attendance')
  })
  it('asks for the teachers alone when the pay module is off', async () => {
    useInstitutionStore.setState({ modules: ['teacher_attendance'] })
    answer(PEOPLE); wrap(<StaffAttendance />)
    await screen.findAllByText('Rahima')
    expect(api.get.mock.calls.some(([u]) => u.startsWith('/hr/'))).toBe(false)
  })
})

describe('leave', () => {
  it.each([['teacher:30', { user_id: 30 }], ['staff:7', { staff_id: 7 }]])('is entered for %s', async (value, who) => {
    answer({ ...PEOPLE, '/hr/leave-types': [{ id: 2, name: 'Casual', max_days_per_year: 10, is_paid: true }] }); wrap(<Leave />)
    fireEvent.click(await screen.findByRole('button', { name: 'New leave' }))
    const select = await screen.findByLabelText('Teacher / staff member')
    await waitFor(() => expect([...select.options].map(o => o.value)).toContain(value))
    fireEvent.change(select, { target: { value } })
    await waitFor(() => expect(screen.getByLabelText('Type').options.length).toBeGreaterThan(0))
    fireEvent.change(screen.getByLabelText('Type'), { target: { value: '2' } })
    fireEvent.change(screen.getByLabelText('From'), { target: { value: '2027-01-03' } })
    fireEvent.change(screen.getByLabelText('To'), { target: { value: '2027-01-04' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/hr/leaves', { ...who, leave_type_id: '2', from_date: '2027-01-03', to_date: '2027-01-04' }))
  })
  it('a teacher asks for their own, or is told that no type is set yet', async () => {
    answer({ '/teacher/leave': { data: [], types: [{ id: 2, name: 'Casual', max_days_per_year: 10 }], balance: [{ leave_type_id: 2, name: 'Casual', year: 2026, allowed: 10, used: 4, remaining: 6, pending: 1 }] } })
    const { unmount } = wrap(<MyLeave />)
    fireEvent.click(await screen.findByRole('button', { name: 'Ask for leave' }))
    await screen.findByRole('option', { name: 'Casual (10 days a year)' })
    expect(screen.getByTestId('leave-balance')).toHaveTextContent('Casual10461')   // D393 LVF.1
    unmount(); answer({ '/teacher/leave': { data: [], types: [] } }); wrap(<MyLeave />)
    await screen.findByText('No leave type is set yet; tell the admin.')
  })
})

describe('who gets how much', () => {
  it('opens from a run that is not approved yet, with the reason of a held line', async () => {
    answer({ '/hr/payroll-runs': [{ id: 5, month: '2026-12', status: 'draft' }], '/hr/payroll-runs/5': { data: { items: [{ id: 1, payee_type: 'staff', payee_id: 7, payee_name: 'Karim', gross: '9000.00', total_deductions: '500.00', net: '8500.00', paid_days: 30, days_in_month: 31, status: 'held', hold_reason: 'no_pay_account' }] } } })
    wrap(<Payroll />)
    fireEvent.click(first(await screen.findAllByRole('button', { name: 'Who gets what' })))
    await screen.findAllByText('Karim'); expect(screen.getAllByText('No pay account set').length).toBeGreaterThan(0)
  })
  it('stands in the register, person by person with the total', async () => {
    answer({ '/hr/reports/register': [{ run: { id: 5, month: '2026-12', label: '' }, net: '8500.00', items: [{ id: 1, payee_type: 'staff', payee_id: 7, payee_name: 'Karim', gross: '9000.00', total_deductions: '500.00', net: '8500.00', status: 'paid', slip_no: 'PS-1' }] }] })
    wrap(<HrReports />)
    await screen.findAllByText('Karim'); expect(screen.getAllByText('Total (2026-12)').length).toBeGreaterThan(0)
    expect(screen.getAllByText('PS-1').length).toBeGreaterThan(0)
  })
})
