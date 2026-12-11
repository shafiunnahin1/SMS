import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import DomainSettings from '../pages/admin/settings/DomainSettings'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))

const meta = { default_url: 'https://demo.snlms.test', primary_url: 'https://demo.snlms.test', cname_target: 'customers.snlms.test', max_domains: 2, require_approval: false }
const dom = (o) => ({ id: 1, domain: 'www.demo-school.example', status: 'pending_dns', is_primary: false, failure_reason: null, dns: { type: 'CNAME', name: 'www.demo-school.example', value: 'customers.snlms.test' }, ...o })
const buy = (o) => ({ id: 7, domain: 'demo-school.example', status: 'registered', amount: '1479.00', expires_at: '2027-12-11T00:00:00+06:00', auto_renew: false, renewal_amount: null, renewal_paid_at: null, renewal_skipped_at: null, removed: false, failure_reason: null, ...o })
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><DomainSettings /></MemoryRouter></QueryClientProvider>)
const serve = ({ domains = [], purchases = [], enabled = true } = {}) => api.get.mockImplementation((url) => Promise.resolve({
  data: url === '/admin/domain-purchases' ? { data: purchases, meta: { enabled, fee: '200.00' } } : { data: domains, meta },
}))
const search = async (name) => {
  fireEvent.change(await screen.findByLabelText(/^Domain to buy/), { target: { value: name } })
  fireEvent.click(screen.getByRole('button', { name: 'Check price' }))
}

// D281 CDM.4: buying a non-.bd domain on the Domain page - the price from the server, a confirm, the wallet, a changed price,
// the refusal reasons, the bought list with its renewal, and a bought domain that needs no DNS record from the institution.
describe('buying a domain (D281 CDM.4)', () => {
  beforeEach(() => {
    api.get.mockReset(); api.post.mockReset(); api.delete.mockReset(); i18n.changeLanguage('en')
    useInstitutionStore.setState({ institution: { id: 1, slug: 'demo', web_address: 'demo.snlms.test' } })
  })

  it('checks the price and buys after a confirm, sending back the price shown', async () => {
    serve()
    api.post.mockImplementation((url) => Promise.resolve({ data: { data: url.endsWith('/check') ? { domain: 'demo-school.example', available: true, reason: null, amount: '1479.00', years: 1 } : buy() } }))
    at()
    expect(await screen.findByTestId('two-ways')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Add' })).toBeInTheDocument()   // adding one bought elsewhere stays
    await search(' Demo-School.example ')
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/domain-purchases/check', { domain: 'Demo-School.example' }))
    const q = await screen.findByTestId('buy-quote')
    expect(q).toHaveTextContent('demo-school.example')
    expect(q).toHaveTextContent('৳1,479')
    fireEvent.click(within(q).getByRole('button', { name: 'Buy' }))
    expect(api.post).not.toHaveBeenCalledWith('/admin/domain-purchases', expect.anything())
    expect(useUiStore.getState().confirmModal.description).toContain('৳1,479')
    await useUiStore.getState().confirmModal.onConfirm()
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/domain-purchases', { domain: 'demo-school.example', amount: '1479.00' }))
  })

  it('shows why a name cannot be bought (.bd)', async () => {
    serve()
    api.post.mockResolvedValue({ data: { data: { domain: 'demo.edu.bd', available: false, reason: 'extension_not_supported', amount: null, years: 1 } } })
    at()
    await search('demo.edu.bd')
    expect(await screen.findByTestId('buy-refused')).toHaveTextContent('is not sold here')
    expect(screen.queryByTestId('buy-quote')).toBeNull()
  })

  it('a changed price is checked again, and a low wallet links to the wallet', async () => {
    serve()
    let buys = 0
    api.post.mockImplementation((url) => {
      if (url.endsWith('/check')) return Promise.resolve({ data: { data: { domain: 'demo-school.example', available: true, reason: null, amount: buys ? '1558.00' : '1479.00', years: 1 } } })
      buys += 1
      return Promise.reject({ response: { status: buys === 1 ? 409 : 422, data: { error: buys === 1 ? 'domain_price_changed' : 'wallet_balance_too_low' } } })
    })
    at()
    await search('demo-school.example')
    await screen.findByTestId('buy-quote')
    fireEvent.click(screen.getByRole('button', { name: 'Buy' }))
    await useUiStore.getState().confirmModal.onConfirm()
    expect(await screen.findByText(/The price changed/)).toBeInTheDocument()
    expect(screen.getByTestId('buy-quote')).toHaveTextContent('৳1,558')

    fireEvent.click(screen.getByRole('button', { name: 'Buy' }))
    await useUiStore.getState().confirmModal.onConfirm()
    expect(api.post).toHaveBeenLastCalledWith('/admin/domain-purchases', { domain: 'demo-school.example', amount: '1558.00' })
    const low = await screen.findByTestId('wallet-low')
    expect(within(low).getByRole('link', { name: 'Recharge the wallet' })).toHaveAttribute('href', '/admin/wallet')
  })

  it('lists bought domains with their renewal, and a bought domain shows no DNS record to add', async () => {
    serve({
      domains: [dom({ domain: 'demo-school.example' })],
      purchases: [buy(), buy({ id: 8, domain: 'old-demo.example', status: 'refunded' }), buy({ id: 9, domain: 'paid-demo.example', renewal_paid_at: '2027-10-27T00:00:00+06:00', renewal_amount: '1558.00' })],
    })
    at()
    const card = await screen.findByTestId('domain-1')
    expect(await within(card).findByTestId('auto-setup')).toBeInTheDocument()
    expect(within(card).queryByTestId('dns-record')).toBeNull()
    const list = screen.getByTestId('purchases')
    expect(within(list).getByTestId('purchase-7')).toHaveTextContent('Bought')
    expect(within(list).getByTestId('purchase-7')).toHaveTextContent('45 days before expiry')
    expect(within(list).getByTestId('purchase-8')).toHaveTextContent('Refunded')
    expect(within(list).getByTestId('purchase-8')).toHaveTextContent('went back to the wallet')
    expect(within(list).getByTestId('purchase-9')).toHaveTextContent('Renewal paid (৳1,558)')
  })

  it('hides buying when the platform has it off', async () => {
    serve({ enabled: false })
    at()
    expect(await screen.findByRole('button', { name: 'Add' })).toBeInTheDocument()
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/admin/domain-purchases', { quietForbidden: true }))
    expect(screen.queryByTestId('buy-domain')).toBeNull()
    expect(screen.queryByTestId('two-ways')).toBeNull()
  })
})
