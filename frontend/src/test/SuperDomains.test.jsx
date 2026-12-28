import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import SuperDomains from '../pages/super/SuperDomains'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const row = (over) => ({ id: 1, domain: 'www.one.edu.bd', status: 'dns_verified', is_primary: false, failure_reason: null, last_checked_at: null, dns_verified_at: '2026-12-20T05:00:00Z', created_at: '2026-12-19T05:00:00Z',
  institution: { id: 7, name: 'One School', default_host: 'one.snlms.com' }, ...over })
const answer = (rows, meta) => api.get.mockResolvedValue({ data: { data: rows, meta: { next_cursor: null, require_approval: true, waiting: 1, ...meta } } })
const show = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><SuperDomains /></MemoryRouter></QueryClientProvider>)

// D260 SAP.3
describe('Super Admin custom domains (D260 SAP.3)', () => {
  beforeEach(() => { api.get.mockReset(); api.post.mockReset(); i18n.changeLanguage('en') })

  it('opens on the waiting ones and approves after a question', async () => {
    answer([row()]); show()
    const list = await screen.findByTestId('domain-list')
    expect(api.get.mock.calls[0][1].params.status).toBe('dns_verified')
    expect(list).toHaveTextContent('One School'); expect(list).toHaveTextContent('one.snlms.com')
    expect(screen.getByLabelText('Status')).toHaveTextContent('Waiting for approval (1)')
    fireEvent.click(within(list).getByRole('button', { name: 'Approve' }))
    expect(api.post).not.toHaveBeenCalled()
    expect(useUiStore.getState().confirmModal.description).toContain('One School')
    api.post.mockResolvedValue({ data: {} })
    await useUiStore.getState().confirmModal.onConfirm()
    expect(api.post).toHaveBeenCalledWith('/super/domains/1/approve', undefined)
  })

  it('rejects only with a reason, and shows what the server says', async () => {
    answer([row()]); show()
    fireEvent.click(await screen.findByRole('button', { name: 'Reject' }))
    expect(screen.getByRole('button', { name: 'Reject' })).toBeDisabled()
    fireEvent.change(screen.getByLabelText('Reason for rejecting'), { target: { value: ' not theirs ' } })
    api.post.mockRejectedValueOnce({ response: { data: { message: 'Not verified yet' } } })
    fireEvent.click(screen.getByRole('button', { name: 'Reject' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Not verified yet')
    expect(api.post).toHaveBeenCalledWith('/super/domains/1/reject', { reason: 'not theirs' })
  })

  it('offers what the state allows, and filters', async () => {
    answer([row({ status: 'active', is_primary: true }), row({ id: 2, domain: 'www.two.edu.bd', status: 'disabled' })], { require_approval: false }); show()
    const [on, off] = within(await screen.findByTestId('domain-list')).getAllByRole('listitem')
    const names = (li) => within(li).getAllByRole('button').map(b => b.textContent)
    expect(names(on)).toEqual(['Check again', 'Switch off']); expect(names(off)).toEqual(['Check again'])
    expect(on).toHaveTextContent('Main address')
    expect(screen.getByRole('note')).toHaveTextContent('without approval')
    fireEvent.change(screen.getByLabelText('Status'), { target: { value: 'failed' } })
    await waitFor(() => expect(api.get.mock.calls.at(-1)[1].params.status).toBe('failed'))
  })
})
