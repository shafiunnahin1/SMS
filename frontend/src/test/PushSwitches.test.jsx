import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import PushSwitches from '../pages/admin/settings/PushSwitches'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PushSwitches /></MemoryRouter></QueryClientProvider>)
const state = (over = {}) => ({ data: { data: { enabled: false, ready: true, events: { fee_paid: true, notice_new: true }, ...over } } })

// D365 (7) PUSH.1: the main switch first, then one per event
describe('push switches (D365 PUSH.1)', () => {
  beforeEach(() => { api.get.mockReset(); api.put.mockReset(); i18n.changeLanguage('en') })

  it('opens the event switches with the main one and saves one change at a time', async () => {
    api.get.mockResolvedValue(state())
    api.put.mockResolvedValueOnce(state({ enabled: true })).mockResolvedValueOnce(state({ enabled: true, events: { fee_paid: false, notice_new: true } }))
    at()
    const main = await screen.findByLabelText('Push to phones on')
    expect(screen.getByLabelText('Fee payment')).toBeDisabled()
    expect(screen.queryByText(/not ready yet/)).toBeNull()
    fireEvent.click(main)
    await waitFor(() => expect(screen.getByLabelText('Fee payment')).toBeEnabled())
    expect(api.put).toHaveBeenCalledWith('/admin/settings/push', { enabled: true })
    fireEvent.click(screen.getByLabelText('Fee payment'))
    await waitFor(() => expect(screen.getByLabelText('Fee payment')).not.toBeChecked())
    expect(api.put).toHaveBeenLastCalledWith('/admin/settings/push', { events: { fee_paid: false } })
  })

  it('says when the server cannot send yet', async () => {
    api.get.mockResolvedValue(state({ enabled: true, ready: false }))
    at()
    expect(await screen.findByText(/not ready yet/)).toBeInTheDocument()
  })
})
