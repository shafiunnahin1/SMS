import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import StudentWallet from '../pages/wallet/StudentWallet'
import ChildGiftCoupon from '../features/wallet/ChildGiftCoupon'
import GiftCoupons, { mostPaisa } from '../features/wallet/GiftCoupons'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const type = (box, name, value) => fireEvent.change(box.querySelector(`[name=${name}]`), { target: { value } })

// D390 GIFT.2: gift money stands apart from the real balance; the cost of a coupon is shown before it is made
describe('gift money (D390 GIFT.2)', () => {
  let toasts, asked
  beforeEach(() => {
    for (const f of ['get', 'post']) api[f].mockReset()
    i18n.changeLanguage('en')
    toasts = []; asked = []
    useUiStore.setState({ addToast: (m) => toasts.push(m), openConfirm: (c) => asked.push(c) })
  })

  it('shows the gift balance apart and adds a coupon', async () => {
    api.get.mockResolvedValue({ data: { data: { balance: '20.00', gift_balance: '30.00', gifts: [{ id: 1, type: 'coupon', amount: '30.00', created_at: null }], min: '1.00', methods: ['bkash'], instructions: '', bkash: false, transactions: [], requests: [] } } })
    api.post.mockRejectedValueOnce({ response: { data: { message: 'This coupon has expired.' } } }).mockResolvedValueOnce({ data: { data: { amount: '50.00', gift_balance: '80.00' } } })
    wrap(<StudentWallet />)
    expect(await screen.findByTestId('wallet-balance')).toHaveTextContent('20')
    expect(screen.getByTestId('gift-balance')).toHaveTextContent('30')
    expect(screen.getByTestId('gift-ledger')).toHaveTextContent('Gift coupon')
    const box = screen.getByTestId('gift-code')
    type(box, 'code', ' OLD ')
    fireEvent.submit(box)
    expect(await screen.findByText('This coupon has expired.')).toBeInTheDocument()
    type(box, 'code', 'NEW')
    fireEvent.submit(box)
    await waitFor(() => expect(api.post).toHaveBeenLastCalledWith('/student/wallet/gift-coupon', { code: 'NEW' }))
    await waitFor(() => expect(toasts.join()).toContain('50'))
  })

  it('a guardian chooses the child', async () => {
    api.get.mockResolvedValue({ data: { data: [{ id: 4, name: 'One' }, { id: 9, name: 'Two' }] } })
    api.post.mockResolvedValue({ data: { data: { amount: '5.00', gift_balance: '5.00' } } })
    wrap(<ChildGiftCoupon />)
    type(await screen.findByTestId('child-gift'), 'child', '9')
    type(screen.getByTestId('child-gift'), 'code', 'KID1')
    fireEvent.submit(screen.getByTestId('gift-code'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/parent/children/9/gift-coupon', { code: 'KID1' }))
  })

  it('shows the most a coupon can cost, asks, and then makes it', async () => {
    expect([mostPaisa('12.5', '3'), mostPaisa('12.345', '3'), mostPaisa('10', ''), mostPaisa('0', '4')]).toEqual([3750, null, null, null])
    api.get.mockResolvedValue({ data: { data: { coupons: [{ id: 7, code: 'OPEN1', amount: '10.00', max_redemptions: 4, redeemed_count: 1, last_day: '2027-01-31', audience: 'student', note: null, given: '10.00', most: '40.00', state: 'open' }],
      totals: { given: '10.00', spent: '0.00', held: '10.00', bills_real: '900.00', bills_gift: '0.00' } } } })
    api.post.mockResolvedValue({ data: { data: {} } })
    wrap(<GiftCoupons />)
    expect(await screen.findByTestId('gift-totals')).toHaveTextContent('900')
    const form = screen.getByTestId('gift-new')
    type(form, 'code', 'eid-27'); type(form, 'amount', '100'); type(form, 'max_redemptions', '50'); type(form, 'last_day', '2027-03-31')
    expect(screen.getByTestId('gift-most')).toHaveTextContent('5,000')
    fireEvent.submit(form)
    expect(api.post).not.toHaveBeenCalled()
    expect(asked[0].description).toContain('5,000')
    await asked[0].onConfirm()
    expect(api.post).toHaveBeenCalledWith('/super/wallet/gift-coupons', { code: 'eid-27', amount: '100', max_redemptions: 50, last_day: '2027-03-31', audience: 'all', note: null })
    fireEvent.click(document.querySelector('[data-gift=OPEN1]'))
    await asked[1].onConfirm()
    expect(api.post).toHaveBeenLastCalledWith('/super/wallet/gift-coupons/7/stop')
  })

  it('makes the code by itself when none is typed, and shows it to copy', async () => {
    api.get.mockResolvedValue({ data: { data: { coupons: [], totals: null } } })
    api.post.mockResolvedValue({ data: { data: { code: 'K7QM4XRT' } } })
    wrap(<GiftCoupons />)
    const form = await screen.findByTestId('gift-new')
    type(form, 'amount', '100'); type(form, 'max_redemptions', '5'); type(form, 'last_day', '2027-03-31')
    fireEvent.submit(form)
    expect(asked[0].title).toBe('Make this coupon?')
    await asked[0].onConfirm()
    expect(api.post).toHaveBeenCalledWith('/super/wallet/gift-coupons', { code: null, amount: '100', max_redemptions: 5, last_day: '2027-03-31', audience: 'all', note: null })
    expect(await screen.findByTestId('gift-made')).toHaveTextContent('K7QM4XRT')
  })
})
