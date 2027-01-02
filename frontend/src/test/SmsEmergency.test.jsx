import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import SmsEmergency from '../pages/admin/sms/SmsEmergency'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const row = (o) => ({ id: 1, title: 'School closed', body: 'School closed', audience: { type: 'all_parents' }, audience_label: 'All guardians', status: 'done', scheduled_at: '2026-12-26T10:00:00Z', recipients: 2, sent: 2, failed: 0, stopped: null, is_clear: false, ...o })
const OPTIONS = { locale: 'bn', words: [], audiences: [{ type: 'all_parents', label: 'All guardians' }], templates: [{ id: 5, name: 'Closed', text: 'School closed' }] }
let campaigns, estimate, clear
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><SmsEmergency /></MemoryRouter></QueryClientProvider>)
const click = (c, action) => fireEvent.click(c.querySelector(`[data-action="${action}"]`))

// D374 (6) CPL.3: the cost first, a typed word, then at once; a short wallet is told, not refused; "all is well" with one tap, once
describe('emergency message (D374 CPL.3)', () => {
  beforeEach(() => {
    api.get.mockReset(); api.post.mockReset()
    i18n.changeLanguage('en'); useAuthStore.setState({ user: { id: 1, role: 'admin' }, role: 'admin' }); useUiStore.setState({ confirmModal: null })
    campaigns = []; clear = { sent_at: null, recipients: 2, cost: '0.80', text: 'All is well.' }
    estimate = { recipients: 2, accounts: 1, no_number: 0, parts: 2, cost: '0.80', balance: '10.00', payable: 2, enabled: true }
    api.get.mockImplementation((u) => Promise.resolve({ data: u.endsWith('/report') ? { data: { campaign: campaigns[0], cost: '0.80', rows: [], all_clear: clear }, meta: { page: 1, last_page: 1 } }
      : { data: { campaigns, options: OPTIONS }, meta: { page: 1, last_page: 1 } } }))
    api.post.mockImplementation((u) => {
      if (u.endsWith('/estimate')) return Promise.resolve({ data: { data: estimate } })
      if (u === '/sms/emergency') campaigns = [row({})]
      return Promise.resolve({ data: { data: row({}) } })
    })
  })

  it('sends only after the cost was seen and the word typed; a changed text asks for both again', async () => {
    const { container } = at()
    await screen.findByText('No emergency message sent yet')
    fireEvent.change(container.querySelector('[name=template_id]'), { target: { value: '5' } })
    click(container, 'to-review')
    expect(await screen.findByText('৳0.8')).toBeInTheDocument()
    expect(container.querySelector('[data-action="launch"]')).toBeDisabled()
    fireEvent.change(container.querySelector('[name=confirm_word]'), { target: { value: 'Emergency' } })
    expect(container.querySelector('[data-action="launch"]')).toBeEnabled()
    fireEvent.change(container.querySelector('[name=body_bn]'), { target: { value: 'School closed today' } })
    expect(container.querySelector('[data-action="launch"]')).toBeNull()
    click(container, 'to-review')
    fireEvent.change(await waitFor(() => { const e = container.querySelector('[name=confirm_word]'); expect(e).toHaveValue(''); return e }), { target: { value: 'জরুরি' } })
    click(container, 'launch')
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/sms/emergency', { template_id: 5, body: 'School closed today', audience: { type: 'all_parents' }, confirm_word: 'জরুরি' }))
    expect(await screen.findByTestId('report')).toBeInTheDocument()
  })

  it('says how many a short wallet pays for, and still sends', async () => {
    estimate = { ...estimate, payable: 1 }
    const { container } = at()
    await screen.findByText('No emergency message sent yet')
    fireEvent.change(container.querySelector('[name=body_bn]'), { target: { value: 'x' } })
    click(container, 'to-review')
    expect(await screen.findByTestId('short')).toHaveTextContent('1 of 2')
    expect(container.querySelector('[data-action="launch"]')).not.toBeNull()
  })

  it('tells the same people that all is well, once', async () => {
    campaigns = [row({})]
    const { container, unmount } = at()
    fireEvent.click(await screen.findByText('School closed', { selector: 'span' }))
    await screen.findByText('Tell them all is well')
    click(container, 'all-clear')
    expect(api.post).not.toHaveBeenCalled()
    expect(useUiStore.getState().confirmModal.description).toContain('"All is well."')
    await useUiStore.getState().confirmModal.onConfirm()
    expect(api.post).toHaveBeenCalledWith('/sms/emergency/1/all-clear')
    unmount()
    clear = { ...clear, sent_at: '2026-12-26T11:00:00Z' }
    const again = at()
    fireEvent.click(await screen.findByText('School closed', { selector: 'span' }))
    expect(await screen.findByText(/All is well was sent/)).toBeInTheDocument()
    expect(again.container.querySelector('[data-action="all-clear"]')).toBeNull()
  })
})
