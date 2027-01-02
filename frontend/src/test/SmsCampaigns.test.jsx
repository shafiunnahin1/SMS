import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import SmsCampaigns from '../pages/admin/sms/SmsCampaigns'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const row = (o) => ({ id: 1, title: 'Camp', template_id: null, body: 'Come {student_name}', audience: { type: 'all_parents' }, audience_label: 'All guardians', status: 'draft', scheduled_at: null, recipients: 0, parts: 0, sent: 0, failed: 0, stopped: null, ...o })
const OPTIONS = { locale: 'bn', audiences: [{ type: 'all_parents', label: 'All guardians', words: [{ word: 'student_name', label: 'Student' }] }, { type: 'batch', label: 'By section', words: [] }, { type: 'staff', label: 'Staff', words: [] }], templates: [{ id: 5, name: 'Meeting', text: 'Meeting on Friday' }] }
const ESTIMATE = { recipients: 2, refused: 1, no_number: 0, parts: 2, sample: 'Come Rahim', own_route: false, enabled: true, cost: '0.80', balance: '10.00', enough: true, typed: false, goes_at: new Date().toISOString() }
let campaigns, estimate
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><SmsCampaigns /></MemoryRouter></QueryClientProvider>)
const click = (c, action) => fireEvent.click(c.querySelector(`[data-action="${action}"]`))

// D374 (5) CPL.2: written first, then the recipients and the cost, then sent now or at a set time; a big one by typing its number; a report
describe('SMS campaigns (D374 CPL.2)', () => {
  beforeEach(() => {
    api.get.mockReset(); api.post.mockReset()
    i18n.changeLanguage('en'); useAuthStore.setState({ user: { id: 1, role: 'admin' }, role: 'admin' }); useUiStore.setState({ confirmModal: null })
    campaigns = []; estimate = ESTIMATE
    api.get.mockImplementation((u) => Promise.resolve({ data: u === '/batches' ? { data: [{ id: 3, name: 'A', program: { name: 'Six' } }] }
      : u.endsWith('/report') ? { data: { campaign: campaigns[0], cost: '0.40', rows: [{ id: 9, phone: '01711000001', status: 'failed', error: 'gateway_error', at: '2026-12-26T10:00:00Z' }] }, meta: { page: 1, last_page: 1, total: 1 } }
      : { data: { campaigns, options: OPTIONS }, meta: { page: 1, last_page: 1, total: campaigns.length } } }))
    api.post.mockImplementation((u) => {
      if (u === '/sms/campaigns') { campaigns = [row({})]; return Promise.resolve({ data: { data: campaigns[0] } }) }
      if (u.endsWith('/estimate')) return Promise.resolve({ data: { data: estimate } })
      return Promise.resolve({ data: { data: row({ status: u.endsWith('/schedule') ? 'scheduled' : 'sending', scheduled_at: '2026-12-27T04:00:00Z' }) } })
    })
  })

  it('writes a draft from a template for a section, shows who and how much, and asks once more before it goes', async () => {
    const { container } = at()
    await screen.findByText('No campaign yet')
    click(container, 'new')
    fireEvent.change(screen.getByLabelText(/^Name/), { target: { value: 'Camp' } })
    fireEvent.change(container.querySelector('[name=template_id]'), { target: { value: '5' } })
    expect(container.querySelector('[name=body_bn]')).toHaveValue('Meeting on Friday')
    fireEvent.change(container.querySelector('[name=audience]'), { target: { value: 'batch' } })
    expect(container.querySelector('[data-action="to-review"]')).toBeDisabled()
    fireEvent.click(await screen.findByLabelText('Six A'))
    click(container, 'to-review')
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/sms/campaigns', { id: undefined, title: 'Camp', template_id: 5, body: 'Meeting on Friday', audience: { type: 'batch', ids: [3] } }))
    expect(await screen.findByText('Come Rahim')).toBeInTheDocument()
    expect(screen.getByText('৳0.8')).toBeInTheDocument()
    expect(screen.getByText('1 do not want SMS and get none.')).toBeInTheDocument()
    click(container, 'launch')
    expect(api.post).not.toHaveBeenCalledWith('/sms/campaigns/1/send', expect.anything())
    await useUiStore.getState().confirmModal.onConfirm()
    expect(api.post).toHaveBeenCalledWith('/sms/campaigns/1/send', {})
  })

  it('asks for the typed number of a big one, also in Bangla digits, and can wait for a set time', async () => {
    campaigns = [row({})]; estimate = { ...ESTIMATE, recipients: 500, typed: true }
    const { container } = at()
    fireEvent.click(await screen.findByText('Camp'))
    const confirm = await waitFor(() => { const e = container.querySelector('[name=confirm]'); expect(e).not.toBeNull(); return e })
    const launch = container.querySelector('[data-action="launch"]')
    fireEvent.change(confirm, { target: { value: '499' } })
    expect(launch).toBeDisabled()
    fireEvent.change(confirm, { target: { value: '৫০০' } })
    expect(launch).toBeEnabled()
    fireEvent.click(screen.getByLabelText('At a set time'))
    expect(launch).toBeDisabled()
    fireEvent.change(container.querySelector('[name=scheduled_at]'), { target: { value: '2026-12-27T10:00' } })
    fireEvent.click(launch)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/sms/campaigns/1/schedule', { confirm: '500', scheduled_at: '2026-12-27T10:00' }))
  })

  it('has no send button when the wallet is short, and says so', async () => {
    campaigns = [row({})]; estimate = { ...ESTIMATE, enough: false }
    const { container } = at()
    fireEvent.click(await screen.findByText('Camp'))
    expect(await screen.findByTestId('problem')).toHaveTextContent('not enough money')
    expect(container.querySelector('[data-action="launch"]')).toBeNull()
  })

  it('reports the phones that did not get it, and stops the rest of a running one', async () => {
    campaigns = [row({ status: 'sending', recipients: 3, sent: 1, failed: 1, scheduled_at: '2026-12-26T10:00:00Z' })]
    const { container } = at()
    fireEvent.click(await screen.findByText('Camp'))
    expect(await screen.findByText(/The SMS company refused it/)).toBeInTheDocument()
    click(container, 'stop')
    await useUiStore.getState().confirmModal.onConfirm()
    expect(api.post).toHaveBeenCalledWith('/sms/campaigns/1/cancel')
  })

  it('lets a person with the page ticked "view" read only', async () => {
    useAuthStore.setState({ user: { id: 5, role: 'teacher', admin_pages: ['sms-campaigns'], admin_page_access: { 'sms-campaigns': 'view' } }, role: 'teacher' })
    campaigns = [row({})]
    const { container } = at()
    fireEvent.click(await screen.findByText('Camp'))
    expect(screen.getByText('Come {student_name}')).toBeInTheDocument()
    expect([...container.querySelectorAll('button')].map(b => b.dataset.action)).toEqual(['open-1'])
    expect(api.post).not.toHaveBeenCalled()
  })
})
