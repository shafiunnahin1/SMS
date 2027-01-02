import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import { Payroll, Revisions, SalarySetup } from '../pages/r3/Hr'

// D400 (1) PRL.1: the first salary of many people on one page
vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const first = (els) => els[0]   // the list is drawn as a table and as cards
const row = (o) => ({ payee_type: 'staff', own: false, state: 'none', revision_id: null, basic: null, gross: null, effective_from: null, lines: [], ...o })
const components = [{ id: 1, code: 'house_rent', name: { en: 'House rent' }, type: 'earning', calc: 'percent_basic' }, { id: 2, code: 'medical', name: { en: 'Medical' }, type: 'earning', calc: 'fixed' }]
const answer = (rows, approver = true) => api.get.mockResolvedValue({ data: { data: { components, rows, approver } } })
const type = (label, value) => fireEvent.change(first(screen.getAllByLabelText(label)), { target: { value } })

beforeEach(() => {
  vi.clearAllMocks(); i18n.changeLanguage('en')
  useAuthStore.setState({ role: 'admin', user: { id: 1, role: 'admin' } })
  useUiStore.setState({ addToast: vi.fn(), openConfirm: ({ onConfirm }) => onConfirm() })
})

describe('the page that sets the first salaries (D400)', () => {
  it('sends only the filled rows, with Bangla digits and commas read, and keeps a refused row with its reason', async () => {
    answer([row({ payee_type: 'teacher', payee_id: 3, name: 'Rahima' }), row({ payee_id: 7, name: 'Karim' }), row({ payee_id: 8, name: 'Salam' })])
    api.post.mockResolvedValue({ data: { data: { saved: 1, failed: [{ payee_type: 'staff', payee_id: 7, message: 'Basic is wrong' }] } } })
    wrap(<SalarySetup />)
    await screen.findAllByText('Salam')
    const save = () => screen.getByRole('button', { name: /Save the salary/ })
    expect(save().disabled).toBe(true)
    fireEvent.change(screen.getByLabelText('Effective from (everybody)'), { target: { value: '2027-01-01' } })
    type('Rahima Basic salary', '১৫,০০০'); type('Rahima House rent ৳', '4000'); type('Rahima Medical ৳', '500')
    expect(screen.getAllByText('৳19,500').length).toBeGreaterThan(0)
    type('Karim Medical ৳', '300'); type('Karim Effective from', '2027-01-10')
    fireEvent.click(save())
    await screen.findAllByText('Basic is wrong')
    expect(api.post).toHaveBeenCalledTimes(1)
    expect(api.post.mock.calls[0]).toEqual(['/hr/salary-setup', { rows: [
      { payee_type: 'teacher', payee_id: 3, basic: '15000', effective_from: '2027-01-01', lines: [{ component_id: 1, mode: 'fixed', value: '4000' }, { component_id: 2, mode: 'fixed', value: '500' }] },
      { payee_type: 'staff', payee_id: 7, basic: '', effective_from: '2027-01-10', lines: [{ component_id: 2, mode: 'fixed', value: '300' }] }] }])
    await waitFor(() => expect(first(screen.getAllByLabelText('Rahima Basic salary')).value).toBe(''))
    expect(first(screen.getAllByLabelText('Karim Medical ৳')).value).toBe('300')
  })

  it('writes the house rent as a percent of the basic when chosen', async () => {
    answer([row({ payee_id: 7, name: 'Karim' })]); api.post.mockResolvedValue({ data: { data: { saved: 1, failed: [] } } })
    wrap(<SalarySetup />)
    await screen.findAllByText('Karim')
    fireEvent.change(screen.getByLabelText('How to write House rent'), { target: { value: 'percent_basic' } })
    type('Karim Basic salary', '20000'); type('Karim House rent %', '40')
    expect(screen.getAllByText('৳28,000').length).toBeGreaterThan(0)
    fireEvent.click(screen.getByRole('button', { name: /Save the salary/ }))
    await waitFor(() => expect(api.post.mock.calls[0][1].rows[0].lines).toEqual([{ component_id: 1, mode: 'percent_basic', value: '40' }]))
  })

  it('approves the chosen ones together, never the own row; only an approver sees the button', async () => {
    const waiting = [row({ payee_id: 7, name: 'Karim', state: 'proposed', revision_id: 21, basic: '15000.00', gross: '19500.00', effective_from: '2027-01-01' }),
      row({ payee_id: 8, name: 'Salam', state: 'proposed', revision_id: 22, basic: '1.00', gross: '1.00', effective_from: '2027-01-01' }),
      row({ payee_id: 9, name: 'Me', own: true, state: 'proposed', revision_id: 23, basic: '1.00', gross: '1.00', effective_from: '2027-01-01' })]
    answer(waiting); api.post.mockResolvedValue({ data: { data: { saved: 1, failed: [] } } })
    const { unmount } = wrap(<SalarySetup />)
    fireEvent.click(await screen.findByLabelText('Salam'))
    fireEvent.click(screen.getByRole('button', { name: 'Approve the salary of 1' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/hr/salary-setup/approve', { ids: [21] }))
    unmount()
    answer(waiting, false); wrap(<SalarySetup />)
    await screen.findByText('Waiting for approval: 3')
    expect(screen.queryByRole('button', { name: /Approve the salary/ })).toBeNull()
  })

  it('no longer offers a first salary in the form of the changes', async () => {
    api.get.mockResolvedValue({ data: { data: [] } })
    wrap(<Revisions />)
    fireEvent.click(await screen.findByRole('button', { name: /Propose/ }))
    const kinds = [...(await screen.findByLabelText('Type')).options].map(o => o.value)
    expect(kinds).toEqual(expect.arrayContaining(['increment', 'decrement', 'promotion', 'correction']))
    expect(kinds).not.toContain('initial')
  })

  it('sets the pay methods that changed, reads Bangla digits and keeps a refused one', async () => {
    const bank = { method: 'bank', masked_number: '****2222', bank_name: 'First Bank', is_default: true }
    answer([row({ payee_id: 7, name: 'Karim', state: 'set', accounts: [bank] }), row({ payee_id: 8, name: 'Salam', state: 'set', accounts: [] }), row({ payee_id: 9, name: 'Me', own: true, state: 'set', accounts: [] }), row({ payee_id: 10, name: 'Rahim', state: 'set', accounts: [] })])
    api.post.mockResolvedValue({ data: { data: { saved: 1, failed: [{ payee_type: 'staff', payee_id: 8, message: 'Number is wrong' }] } } })
    wrap(<SalarySetup />)
    await screen.findByText('No pay method: 3')
    const save = () => screen.getByRole('button', { name: /Save the pay method/ })
    expect(save().disabled).toBe(true)
    expect(screen.getByText('****2222')).toBeTruthy()
    expect(screen.getByLabelText('Karim Account number').placeholder).toContain('****2222')
    expect(screen.getByLabelText('Me Pay method').disabled).toBe(true)
    type('Karim Bank', 'Second Bank')
    fireEvent.change(screen.getByLabelText('Salam Pay method'), { target: { value: 'bkash' } })
    type('Salam Mobile number', '+88 ০১৭০০-০০০০০০')
    fireEvent.click(save())
    await screen.findByText('Number is wrong')
    expect(api.post.mock.calls).toEqual([['/hr/salary-setup/pay-methods', { rows: [{ payee_type: 'staff', payee_id: 7, method: 'bank', bank_name: 'Second Bank' }, { payee_type: 'staff', payee_id: 8, method: 'bkash', account_number: '01700000000' }] }]])
    expect(screen.getByLabelText('Karim Bank').value).toBe('')
    expect(screen.getByLabelText('Salam Mobile number').value).toBe('+88 ০১৭০০-০০০০০০')
  })

  it('gives cash at once to everybody without a method, but not to oneself', async () => {
    answer([row({ payee_id: 7, name: 'Karim', accounts: [{ method: 'bkash', masked_number: '****0000', is_default: true }] }), row({ payee_id: 8, name: 'Salam', accounts: [] }), row({ payee_id: 9, name: 'Me', own: true, accounts: [] })])
    api.post.mockResolvedValue({ data: { data: { saved: 1, failed: [] } } })
    wrap(<SalarySetup />)
    fireEvent.click(await screen.findByRole('button', { name: 'Cash for all 1 without one' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/hr/salary-setup/pay-methods', { rows: [{ payee_type: 'staff', payee_id: 8, method: 'cash' }] }))
  })

  it('lets go the pay that waited for a method, and tells how many still wait', async () => {
    const item = (id, o) => ({ id, payee_type: 'staff', payee_id: id, payee_name: `P${id}`, status: 'held', hold_reason: 'no_pay_account', net: '1.00', gross: '1.00', total_deductions: '0.00', paid_days: '1', days_in_month: 30, ...o })
    api.get.mockImplementation(u => Promise.resolve({ data: { data: u === '/hr/payroll-runs/5' ? { items: [item(1), item(2), item(3, { hold_reason: 'asked by the head' }), item(4, { status: 'ready', hold_reason: null })] } : [{ id: 5, month: '2026-12', status: 'approved' }] } }))
    api.patch.mockImplementation(u => (u.endsWith('/2') ? Promise.reject({ response: { status: 409 } }) : Promise.resolve({ data: {} })))
    const addToast = vi.fn(); useUiStore.setState({ addToast })
    wrap(<Payroll />)
    fireEvent.click(first(await screen.findAllByRole('button', { name: 'Who gets what' })))
    fireEvent.click(await screen.findByRole('button', { name: 'Release the pay held for a missing method' }))
    await waitFor(() => expect(addToast).toHaveBeenCalledTimes(2))
    expect(api.patch.mock.calls).toEqual([['/hr/payroll-items/1', { action: 'release' }], ['/hr/payroll-items/2', { action: 'release' }]])
    expect(addToast.mock.calls[0][0]).toBe('Pay of 1 released')
    expect(addToast.mock.calls[1][0]).toMatch(/^Pay of 1 is still held/)
  })
})
