import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import WelcomeOffers, { accountsFor } from '../features/wallet/WelcomeOffers'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), patch: vi.fn() }, bindAuthStore: () => {} }))
const offer = { id: 3, audience: 'student', amount: '20.00', first_day: '2027-01-01', last_day: '2027-01-31', budget: '1000.00', spent: '40.00', given_count: 2, most: 50, state: 'open' }

// D390 (3) GIFT.3: how many accounts a budget covers is shown before the offer is made; an offer is turned off and on
describe('opening balances (D390 GIFT.3)', () => {
  let asked, toasts
  beforeEach(() => {
    for (const f of ['get', 'post', 'patch']) api[f].mockReset()
    i18n.changeLanguage('en')
    asked = []; toasts = []
    useUiStore.setState({ addToast: (m) => toasts.push(m), openConfirm: (c) => asked.push(c) })
    api.get.mockResolvedValue({ data: { data: [offer, { ...offer, id: 4, state: 'finished' }] } })
  })

  it('counts accounts, asks, makes the offer and turns one off', async () => {
    expect([accountsFor('20', '50'), accountsFor('0.10', '0.30'), accountsFor('', '50'), accountsFor('20', 'x')]).toEqual([2, 3, 0, 0])
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><WelcomeOffers /></MemoryRouter></QueryClientProvider>)
    await waitFor(() => expect(document.querySelector('[data-offer="3"]')).toBeTruthy())
    expect(document.querySelector('[data-offer="4"]')).toBeNull()
    const form = screen.getByTestId('offer-new')
    const type = (n, value) => fireEvent.change(form.querySelector(`[name=${n}]`), { target: { value } })
    type('amount', '20'); type('budget', '1000'); type('first_day', '2027-02-01'); type('last_day', '2027-02-28')
    expect(screen.getByTestId('offer-people')).toHaveTextContent('50 accounts')
    fireEvent.submit(form)
    expect(api.post).not.toHaveBeenCalled()
    api.post.mockRejectedValueOnce({ response: { data: { message: 'Another offer is on.' } } })
    await asked[0].onConfirm()
    expect(toasts).toContain('Another offer is on.')
    expect(api.post).toHaveBeenCalledWith('/super/wallet/welcome-offers', { audience: 'student', amount: '20', budget: '1000', first_day: '2027-02-01', last_day: '2027-02-28' })
    api.patch.mockResolvedValue({ data: {} })
    fireEvent.click(document.querySelector('[data-offer="3"]'))
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/super/wallet/welcome-offers/3', { on: false }))
  })
})
