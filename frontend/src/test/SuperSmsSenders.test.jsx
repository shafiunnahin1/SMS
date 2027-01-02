import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import SmsSenders from '../pages/super/SmsSenders'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const row = (over) => ({ id: 1, name: 'Alpha School', sender_id: 'ALPHASCH', own_enabled: true, universal_enabled: false, has_api_key: true, changed_at: null, ...over })

// D261 SAP.1: read-only overview of each institution's own SMS route; no approve or reject (D59)
describe('Super Admin SMS sender overview (D261 SAP.1)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en') })

  it('lists sender, switches and whether a key is stored, with no approve action', async () => {
    api.get.mockResolvedValue({ data: { data: [row(), row({ id: 2, name: 'Beta', sender_id: null, own_enabled: false, universal_enabled: true, has_api_key: false })], meta: { next_cursor: null } } })
    wrap(<SmsSenders />)
    const list = await screen.findByTestId('senders')
    const [a, b] = within(list).getAllByRole('listitem')
    expect(a).toHaveTextContent('ALPHASCH'); expect(a).toHaveTextContent('API key: stored'); expect(a).toHaveTextContent('Own: on'); expect(a).toHaveTextContent('Universal: off')
    expect(b).toHaveTextContent('Sender ID: none'); expect(b).toHaveTextContent('API key: not stored'); expect(b).toHaveTextContent('Universal: on')
    expect(screen.queryByRole('button', { name: /approve|reject/i })).toBeNull()
  })

  it('filters to own routes and loads more with the cursor', async () => {
    api.get.mockResolvedValueOnce({ data: { data: [row()], meta: { next_cursor: 'C2' } } })
    wrap(<SmsSenders />)
    fireEvent.click(await screen.findByRole('button', { name: 'More' }))
    await waitFor(() => expect(api.get).toHaveBeenLastCalledWith('/super/sms-senders', { params: { per_page: 50, own: undefined, cursor: 'C2' } }))
    fireEvent.change(screen.getByLabelText('Show'), { target: { value: '1' } })
    await waitFor(() => expect(api.get).toHaveBeenLastCalledWith('/super/sms-senders', { params: { per_page: 50, own: '1', cursor: undefined } }))
  })

  it('shows the empty state', async () => {
    api.get.mockResolvedValue({ data: { data: [], meta: { next_cursor: null } } })
    wrap(<SmsSenders />)
    expect(await screen.findByText('No institutions')).toBeInTheDocument()
  })
})
