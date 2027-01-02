import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import { Revisions, SalarySetup } from '../pages/r3/Hr'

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
})
