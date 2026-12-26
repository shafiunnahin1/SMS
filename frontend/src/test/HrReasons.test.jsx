import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import { Bonus, Leave, Payroll } from '../pages/r3/Hr'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)

// the server refuses these three without a reason (PayrollRunService, LeaveService); the pages sent none, so the buttons never worked
describe('sending back or cancelling asks for the reason', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en')
    useAuthStore.setState({ role: 'admin', user: { id: 1, role: 'admin' } })
    useUiStore.setState({ addToast: vi.fn(), openConfirm: ({ onConfirm }) => onConfirm() })
    api.post.mockResolvedValue({ data: { data: {} } }); api.patch.mockResolvedValue({ data: { data: {} } })
  })
  const rows = (data) => api.get.mockImplementation((u) => Promise.resolve({ data: { data: ['/hr/payroll-runs', '/hr/bonus-schemes'].includes(u) || u === '/hr/leaves' ? data : [] } }))

  it.each([
    ['payroll sent back', Payroll, [{ id: 7, month: '2026-12', status: 'reviewed' }], 'Send back', 'post', '/hr/payroll-runs/7/reject'],
    ['payroll cancelled', Payroll, [{ id: 7, month: '2026-12', status: 'draft' }], 'Cancel', 'post', '/hr/payroll-runs/7/cancel'],
    ['leave cancelled', Leave, [{ id: 9, staff_id: 2, from_date: '2026-12-01', to_date: '2026-12-02', status: 'approved' }], 'Cancel', 'patch', '/hr/leaves/9/cancel'],
  ])('%s', async (_, Page, data, button, method, path) => {
    rows(data)
    wrap(<Page />)
    fireEvent.click((await screen.findAllByRole('button', { name: button }))[0])   // the list is drawn as a table and as cards
    fireEvent.click(await screen.findByRole('button', { name: 'Save' }))
    await screen.findAllByText('Reason')
    expect(api[method]).not.toHaveBeenCalled()
    fireEvent.change(screen.getByLabelText('Reason'), { target: { value: 'wrong month' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api[method]).toHaveBeenCalledWith(path, { reason: 'wrong month' }))
  })

  it('a bonus that is already applied has no cancel button (the server never cancels it)', async () => {
    rows([{ id: 1, name: 'Eid', pay_month: '2026-12', basis: 'basic', value: '50', status: 'applied' }])
    wrap(<Bonus />)
    await screen.findAllByText('Eid')
    expect(screen.queryAllByRole('button', { name: 'Cancel' })).toEqual([])
  })
})
