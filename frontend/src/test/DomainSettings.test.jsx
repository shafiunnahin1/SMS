import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import DomainSettings from '../pages/admin/settings/DomainSettings'
import { isRootDomain } from '../features/domain/rootDomain'
import { buildNav } from '../nav/menu'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))

const meta = { default_url: 'https://demo.snlms.test', primary_url: 'https://demo.snlms.test', cname_target: 'customers.snlms.test', max_domains: 2, require_approval: false }
const dom = (o) => ({ id: 1, domain: 'www.demo-school.example', status: 'pending_dns', is_primary: false, failure_reason: null, dns: { type: 'CNAME', name: 'www.demo-school.example', value: 'customers.snlms.test' }, ...o })
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><DomainSettings /></MemoryRouter></QueryClientProvider>)

// D270 CDM.2: the admin's domain screen - the default address, adding a domain, the one CNAME record to add, the root-domain note,
// check now / make main / remove, and the explanation when the feature is not on.
describe('domain settings (D270 CDM.2)', () => {
  beforeEach(() => {
    api.get.mockReset(); api.post.mockReset(); api.delete.mockReset(); i18n.changeLanguage('en')
    useInstitutionStore.setState({ institution: { id: 1, slug: 'demo', web_address: 'demo.snlms.test' } })
  })

  it('shows the default address and adds a domain with its CNAME record', async () => {
    api.get.mockResolvedValueOnce({ data: { data: [], meta } })
    api.get.mockResolvedValue({ data: { data: [dom()], meta } })
    api.post.mockResolvedValue({ data: { data: dom() } })
    at()
    expect(await screen.findByTestId('default-address')).toHaveTextContent('https://demo.snlms.test')
    expect(screen.getByText('No domain of your own yet')).toBeInTheDocument()
    fireEvent.change(screen.getByLabelText(/^Domain/), { target: { value: ' www.demo-school.example ' } })
    fireEvent.click(screen.getByRole('button', { name: 'Add' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/domains', { domain: 'www.demo-school.example' }))
    const card = await screen.findByTestId('domain-1')
    expect(within(card).getByText('Waiting for DNS')).toBeInTheDocument()
    const rec = within(card).getByTestId('dns-record')
    expect(rec).toHaveTextContent('CNAME')
    expect(rec).toHaveTextContent('customers.snlms.test')
    expect(within(card).queryByTestId('root-note')).toBeNull()
    fireEvent.click(within(card).getByRole('button', { name: 'Check now' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/domains/1/verify'))
  })

  it('shows the server error on the domain field', async () => {
    api.get.mockResolvedValue({ data: { data: [], meta } })
    api.post.mockRejectedValue({ response: { status: 422, data: { errors: { domain: ['This domain is already in use.'] } } } })
    at()
    fireEvent.change(await screen.findByLabelText(/^Domain/), { target: { value: 'taken.example' } })
    fireEvent.click(screen.getByRole('button', { name: 'Add' }))
    expect(await screen.findByText('This domain is already in use.')).toBeInTheDocument()
  })

  it('notes a root domain, makes an active one main and removes after confirming', async () => {
    api.get.mockResolvedValue({ data: { data: [dom({ id: 2, domain: 'demo-school.edu.bd', dns: { type: 'CNAME', name: 'demo-school.edu.bd', value: 'customers.snlms.test' } }), dom({ id: 3, domain: 'www.other.example', status: 'active' })], meta } })
    api.post.mockResolvedValue({ data: { data: {} } })
    api.delete.mockResolvedValue({ data: {} })
    at()
    expect(await screen.findByTestId('root-note')).toHaveTextContent('www.demo-school.edu.bd')
    const active = screen.getByTestId('domain-3')
    expect(within(active).queryByTestId('dns-record')).toBeNull()
    fireEvent.click(within(active).getByRole('button', { name: 'Make main address' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/domains/3/primary'))
    fireEvent.click(within(active).getByRole('button', { name: 'Remove' }))
    expect(api.delete).not.toHaveBeenCalled()
    await useUiStore.getState().confirmModal.onConfirm()
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/admin/domains/3'))
    expect(screen.queryByRole('button', { name: 'Add' })).toBeNull()   // max_domains reached
  })

  it('explains a feature that is not on and still shows the default address', async () => {
    api.get.mockRejectedValue({ response: { status: 403, data: { error: 'feature_not_available' } } })
    at()
    expect(await screen.findByTestId('domain-off')).toHaveTextContent('Your own domain is not on yet')
    expect(screen.getByTestId('default-address')).toHaveTextContent('https://demo.snlms.test')
    expect(api.get).toHaveBeenCalledWith('/admin/domains', { quietForbidden: true })
    expect(screen.queryByRole('button', { name: 'Add' })).toBeNull()
  })

  it('lists Domain in the admin menu only when custom_domain is on (bootstrap features)', () => {
    const paths = (features) => buildNav('admin', { release: 'R3', features }).flatMap(i => [i.path, ...(i.children ?? []).map(c => c.path)])
    expect(paths({ custom_domain: true })).toContain('/admin/settings/domain')
    expect(paths({ custom_domain: false })).not.toContain('/admin/settings/domain')
    expect(paths({})).not.toContain('/admin/settings/domain')
  })

  it('tells a root domain from a subdomain', () => {
    expect(isRootDomain('example.com')).toBe(true)
    expect(isRootDomain('school.edu.bd')).toBe(true)
    expect(isRootDomain('www.example.com')).toBe(false)
    expect(isRootDomain('portal.school.edu.bd')).toBe(false)
    expect(isRootDomain('app.example.com')).toBe(false)
  })
})
