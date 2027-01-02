import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import CashPeriodClose from '../features/cashbook/CashPeriodClose'
import { describe as describeRow, reference } from '../features/cashbook/register'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el, path = '/') => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[path]}>{el}</MemoryRouter></QueryClientProvider>)
const STATE = (preview) => ({ periods: [{ id: 4, period_start: null, closed_on: '2025-12-31', direction: 'deposit', settlement: '700.00', account_name: 'Sonali Bank', voucher_id: 9, reopened: false }],
  open_from: '2026-01-01', accounting: true, accounts: { bank: [{ code: '1200', name: 'Bank' }], other: [{ code: '3100', name: 'Fund' }] }, preview })

// D357 CASHC.1: the period close card
describe('cash book period close (D357)', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en')
    useUiStore.setState({ openConfirm: (c) => c.onConfirm() })
    api.post.mockResolvedValue({ data: { data: { id: 5 } } })
  })

  it.each(['admin', 'accountant'])('shows the surplus to deposit and lets the %s close into a bank account', async (role) => {
    useAuthStore.setState({ user: { role } })
    api.get.mockResolvedValue({ data: { data: STATE({ income_total: '1000.00', expense_total: '300.00', cash: '700.00', settlement: '700.00', direction: 'deposit' }) } })
    wrap(<CashPeriodClose />)
    expect(await screen.findByText('Surplus to deposit into a bank: 700')).toBeInTheDocument()
    expect(screen.getByText('The open period started on 01-01-2026')).toBeInTheDocument()
    expect(screen.getByText('Deposited into Sonali Bank: 700')).toBeInTheDocument()
    fireEvent.change(screen.getByLabelText('Bank account'), { target: { value: '1200' } })
    fireEvent.click(screen.getByRole('button', { name: 'Close the period' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/cashbook/periods', expect.objectContaining({ source: 'bank', account_code: '1200' })))
  })

  it('lets other staff only check the figures (D358: the admin and the accountant close)', async () => {
    useAuthStore.setState({ user: { role: 'institution_staff' } })
    api.get.mockResolvedValue({ data: { data: STATE({ income_total: '100.00', expense_total: '250.00', cash: '-150.00', settlement: '150.00', direction: 'withdraw' }) } })
    wrap(<CashPeriodClose />)
    expect(await screen.findByText('Shortfall to bring in: 150')).toBeInTheDocument()
    expect(screen.getByText('Only the admin or the accountant can close a period. You can check the figures here.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Close the period' })).toBeNull()
  })

  // D353 (3): the cash book ticked "edit" for a teacher or staff member is the admin's page; "view" (the accountant too) only checks
  it.each(['teacher', 'institution_staff', 'accountant'])('on the admin page the tick of the %s decides: edit closes, view only checks', async (role) => {
    api.get.mockResolvedValue({ data: { data: STATE({ income_total: '1000.00', expense_total: '300.00', cash: '700.00', settlement: '700.00', direction: 'deposit' }) } })
    for (const [level, buttons] of [['edit', 1], ['view', 0]]) {
      useAuthStore.setState({ role, user: { role, admin_pages: ['cashbook'], admin_page_access: { cashbook: level } } })
      const { unmount } = wrap(<CashPeriodClose />, '/admin/fees/cashbook')
      expect(await screen.findByText('Surplus to deposit into a bank: 700')).toBeInTheDocument()
      expect(screen.queryAllByRole('button', { name: 'Close the period' }), level).toHaveLength(buttons)
      unmount()
    }
  })

  it('describes the settlement row in the register without a voucher number', () => {
    const t = (k) => i18n.t(k)
    expect(describeRow({ kind: 'settlement_out', source: 'bank', head: 'Sonali Bank' }, t, 'en')).toBe('Surplus deposited into the bank: Sonali Bank')
    expect(describeRow({ kind: 'settlement_in', source: 'other', head: 'Owner' }, t, 'en')).toBe('Money brought in to close the period: Owner')
    expect(reference({ kind: 'settlement_out', ref: '4', settlement: true }, 'en')).toBe('')
  })
})
