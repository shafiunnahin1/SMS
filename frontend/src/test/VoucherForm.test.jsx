import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { Vouchers } from '../pages/r3/Accounting'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const ACCOUNTS = [{ id: 1, code: '1100', name: 'Cash in hand' }, { id: 7, code: '5300', name: 'Rent' }]

// owner 2026-12-24: accounts are picked by name from a list (no code to type); debit and credit vouchers are separate types
describe('new voucher form', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en')
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u.startsWith('/accounting/accounts') ? ACCOUNTS : [], meta: { total: 0 } } }))
    api.post.mockResolvedValue({ data: { data: { id: 3 } } })
  })

  it('picks the debit and credit account by name and sends their ids', async () => {
    wrap(<Vouchers />)
    fireEvent.click(await screen.findByRole('button', { name: /New voucher/ }))
    const type = await screen.findByLabelText('Type')
    expect([...type.options].map(o => o.textContent)).toEqual(expect.arrayContaining(['Debit voucher (payment)', 'Credit voucher (receipt)']))
    const debit = screen.getByLabelText('Debit account (where the money goes)')
    await waitFor(() => expect([...debit.options].map(o => o.textContent)).toContain('Rent (5300)'))
    fireEvent.change(debit, { target: { value: '7' } })
    fireEvent.change(screen.getByLabelText('Credit account (where the money comes from)'), { target: { value: '1' } })
    fireEvent.change(screen.getByLabelText('Date'), { target: { value: '2026-12-24' } })
    fireEvent.change(screen.getByLabelText('Amount'), { target: { value: '500' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/accounting/vouchers', expect.objectContaining({ type: 'payment',
      lines: [{ account_id: 7, debit: '500' }, { account_id: 1, credit: '500' }] })))
  })
})
