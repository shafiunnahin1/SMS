import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import '../i18n'
import api from '../api/axios'
import { CashDialog, CashList } from '../pages/super/CashRecharge'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>{el}</QueryClientProvider>)
const rows = [{ wallet: 'student', id: 5, name: 'Rima', student_id: '1025', institution: 'School A', class: 'Six · A', balance: '10.00', open: true },
  { wallet: 'student', id: 6, name: 'Karim', student_id: '1025', institution: 'School B', class: null, balance: '0.00', open: true },
  { wallet: 'student', id: null, name: 'Old', student_id: '1025', institution: 'School C', class: null, balance: '0.00', open: false }]

// D390 (1) GIFT.1: find, look who it is, then the amount; the same key again after a lost answer
describe('top-up for cash', () => {
  afterEach(() => vi.clearAllMocks())

  it('shows every match, then the chosen one, and sends the same key again after a failure', async () => {
    api.get.mockResolvedValue({ data: { data: { rows, more: false } } })
    api.post.mockRejectedValueOnce(new Error('network')).mockResolvedValueOnce({ data: { data: { id: 1, amount: '50.00', balance: '60.00' } } })
    const close = vi.fn()
    wrap(<CashDialog onClose={close} />)
    fireEvent.change(document.querySelector('[name="cash-q"]'), { target: { value: '1025' } })
    fireEvent.submit(document.querySelector('[name="cash-q"]').form)
    await screen.findByText('Karim')
    expect(api.get).toHaveBeenCalledWith('/super/wallet/cash/find', { params: { q: '1025' } })
    expect(document.querySelectorAll('[data-action="cash-pick"]')).toHaveLength(2)
    fireEvent.click(document.querySelectorAll('[data-action="cash-pick"]')[0])
    const form = screen.getByTestId('cash-give')
    for (const s of ['Rima', '1025', 'School A', 'Six · A']) expect(form.textContent).toContain(s)
    fireEvent.change(document.querySelector('[name="cash-amount"]'), { target: { value: '50' } })
    fireEvent.submit(form)
    await screen.findByText(/জবাব আসেনি|No answer/)
    fireEvent.submit(form)
    await waitFor(() => expect(close).toHaveBeenCalled())
    const [a, b] = api.post.mock.calls.map(c => c[1])
    expect(a).toEqual(b)
    expect(a).toMatchObject({ wallet: 'student', id: 5, amount: '50' })
    expect(a.key).toMatch(/^[0-9a-f-]{36}$/)
  })

  it('takes back at most what the wallet holds, and only once', async () => {
    api.get.mockResolvedValue({ data: { data: [{ wallet: 'institution', id: 3, name: 'School A', amount: '100.00', balance: '30.00', reversed: null, created_at: null }, { wallet: 'student', id: 3, name: 'Rima', amount: '5.00', balance: '0.00', reversed: '5.00', created_at: null }] } })
    api.post.mockResolvedValue({ data: { data: {} } })
    wrap(<CashList />)
    await screen.findByText('Rima')
    expect(document.querySelectorAll('[data-action="cash-undo"]')).toHaveLength(1)
    fireEvent.click(document.querySelector('[data-action="cash-undo"]'))
    expect(document.querySelector('[name="back-amount"]').value).toBe('30.00')
    fireEvent.change(document.querySelector('[name="back-reason"]'), { target: { value: 'wrong' } })
    fireEvent.submit(screen.getByTestId('cash-back'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/wallet/cash/institution/3/reverse', { amount: '30.00', reason: 'wrong' }))
  })
})
