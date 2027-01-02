import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import { Payroll } from '../pages/r3/Hr'

// D400 (3) PRL.3: the institution's own rules for what is taken from a salary
vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const show = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><Payroll /></MemoryRouter></QueryClientProvider>)
const rules = (o) => ({ lates_per_day: 0, attendance_from: null, weekly_holiday_set: true, may_edit: true, ...o })
const answer = (map) => api.get.mockImplementation(url => Promise.resolve({ data: map[url] ?? { data: [] } }))

beforeEach(() => {
  vi.clearAllMocks(); i18n.changeLanguage('en')
  useAuthStore.setState({ role: 'admin', user: { id: 1, role: 'admin' } })
  useUiStore.setState({ addToast: vi.fn() })
})

describe('the rules for pay deductions (D400)', () => {
  it('are read on the page and changed by the admin, with Bangla digits', async () => {
    answer({ '/hr/payroll-rules': { data: rules({ weekly_holiday_set: false }) } })
    api.put.mockResolvedValue({ data: { data: rules({ lates_per_day: 3, attendance_from: '2027-01-01' }) } })
    show()
    await screen.findByText('Late days take nothing'); screen.getByText(/No weekly holiday is set/)
    fireEvent.click(screen.getByRole('button', { name: 'Change the rules' }))
    const late = screen.getByLabelText(/How many late days/)
    fireEvent.change(late, { target: { value: '৪০' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await screen.findByText('Write a number from 0 to 31.'); expect(api.put).not.toHaveBeenCalled()
    fireEvent.change(late, { target: { value: '৩' } })
    fireEvent.change(screen.getByLabelText(/Attendance counts from/), { target: { value: '2027-01-01' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/hr/payroll-rules', { lates_per_day: 3, attendance_from: '2027-01-01' }))
    await screen.findByText('3 late days = 1 absent day')
  })

  it('are only shown to a person who may not change them', async () => {
    answer({ '/hr/payroll-rules': { data: rules({ lates_per_day: 3, may_edit: false }) } })
    show()
    await screen.findByText('3 late days = 1 absent day')
    expect(screen.queryByRole('button', { name: 'Change the rules' })).toBeNull(); expect(screen.queryByText(/No weekly holiday/)).toBeNull()
  })

  it('tell per person the days and what each reason deducted, and that something changed since', async () => {
    const item = { id: 1, payee_type: 'staff', payee_id: 7, payee_name: 'Karim', gross: '28000.00', total_deductions: '4516.13', net: '23483.87', paid_days: 26, days_in_month: 31, late_count: 5, status: 'ready',
      breakdown: [{ code: 'absence', amount: '4516.13', parts: [{ reason: 'absent', days: '2.00', amount: '1806.45' }, { reason: 'late', days: '1.00', amount: '903.23' }] }] }
    answer({ '/hr/payroll-rules': { data: rules() }, '/hr/payroll-runs': { data: [{ id: 5, month: '2026-12', status: 'draft' }] },
      '/hr/payroll-runs/5': { data: { items: [item] }, stale: true, unmarked_days: { 1: ['2026-12-20'] }, days: { 1: { present_days: 20, late_count: 5, leave_days: 1, absent_days: 3, lwp_days: 0, uncounted_days: 0 } } } })
    show()
    fireEvent.click((await screen.findAllByRole('button', { name: 'Who gets what' }))[0])
    await screen.findByTestId('stale-run')
    expect(screen.getAllByText('Present 15 · Late 5 · Leave 1 · Absent 2 · No entry 1').length).toBeGreaterThan(0)
    expect(screen.getAllByText(/Late 5 days, deducted as 1/)[0].textContent).toContain('903.23')
  })
})
