import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import SmsSettings from '../pages/admin/settings/SmsSettings'
import PlatformSettings from '../pages/super/PlatformSettings'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../pages/admin/settings/SmsEventSwitches', () => ({ default: () => null }))
vi.mock('../pages/admin/settings/PushSwitches', () => ({ default: () => null }))
vi.mock('../features/landing/LandingVideoCard', () => ({ default: () => null }))
vi.mock('../features/brand/PlatformLogoCard', () => ({ default: () => null }))

const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const sender = (over = {}) => ({ universal_enabled: true, own_enabled: true, sender_id: 'OWNID', api_key_set: true, api_key_hint: '••••5678',
  universal_sender: 'EDU', effective: 'own', rate: '0.40', ...over })
const universal = (over = {}) => ({ rate: '0.40', sender_id: null, api_key_set: true, api_key_source: 'panel', api_key_hint: '••••4321', driver: 'bulksmsbd',
  sent_this_month: 0, charged_this_month: '0.00', effective_sender: 'EDU',
  bkash: { base_url: null, ready: false, sandbox: true, active: 'sandbox', enabled: false, configured: false, callback_base: null, callback_default: 'https://a.test',
    sets: { live: { base_url: null, ready: false }, sandbox: { base_url: null, ready: false } } }, ...over })
const at = '2026-12-10T08:00:00+06:00'

// D267 SBAL.2: the own key's balance on the institution SMS settings; the universal key's balance on the Super Admin settings
describe('BulkSMSBD balance (D267)', () => {
  afterEach(() => vi.clearAllMocks())

  it('shows the own balance with the time, and asks again with refresh', async () => {
    await i18n.changeLanguage('en')
    api.get.mockImplementation((url, cfg) => Promise.resolve({ data: { data: cfg?.params?.balance
      ? { ...sender(), balance: cfg.params.refresh ? { amount: '99.50', checked_at: at } : { amount: '107.95', checked_at: at } } : sender() } }))
    wrap(<SmsSettings />)
    const box = await screen.findByTestId('sms-balance')
    expect(box).toHaveTextContent('Your BulkSMSBD balance')
    expect(await within(box).findByTestId('sms-balance-amount')).toHaveTextContent('৳107.95')
    expect(box).toHaveTextContent('Checked at')
    expect(api.get).toHaveBeenCalledWith('/admin/settings/sms-sender', { params: { balance: 1 } })
    fireEvent.click(box.querySelector('[data-action="balance-refresh"]'))
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/admin/settings/sms-sender', { params: { balance: 1, refresh: 1 } }))
    expect(await within(box).findByText('৳99.5')).toBeInTheDocument()
  })

  it('shows the provider code when the balance is not available, and nothing without an own key', async () => {
    api.get.mockImplementation((url, cfg) => Promise.resolve({ data: { data: cfg?.params?.balance ? { ...sender(), balance: { error_code: '1011', checked_at: at } } : sender() } }))
    const { unmount } = wrap(<SmsSettings />)
    expect(await screen.findByTestId('sms-balance-error')).toHaveTextContent('Balance not available (1011)')
    unmount()
    vi.clearAllMocks()
    api.get.mockResolvedValue({ data: { data: sender({ api_key_set: false, api_key_hint: null, own_enabled: false, effective: 'universal' }) } })
    wrap(<SmsSettings />)
    await screen.findByTestId('sms-settings')
    expect(screen.queryByTestId('sms-balance')).toBeNull()
    expect(api.get).not.toHaveBeenCalledWith('/admin/settings/sms-sender', expect.objectContaining({ params: expect.anything() }))
  })

  it('shows a loading state, then an error state when the request fails', async () => {
    let fail
    api.get.mockImplementation((url, cfg) => cfg?.params?.balance ? new Promise((_, rej) => { fail = rej }) : Promise.resolve({ data: { data: sender() } }))
    wrap(<SmsSettings />)
    expect(await screen.findByTestId('sms-balance-loading')).toBeInTheDocument()
    await waitFor(() => expect(fail).toBeTypeOf('function'))   // the balance request has started (on a slow runner it starts after the first paint)
    fail(new Error('down'))
    expect(await screen.findByTestId('sms-balance-error')).toHaveTextContent('Could not check the balance')
  })

  it('Super Admin sees the universal balance on bulksmsbd only', async () => {
    api.get.mockImplementation((url, cfg) => Promise.resolve({ data: { data: cfg?.params?.balance ? { ...universal(), universal_balance: { amount: '107.95', checked_at: at } } : universal() } }))
    const { unmount } = wrap(<PlatformSettings />)
    const box = await screen.findByTestId('sms-balance')
    expect(box).toHaveTextContent('Universal BulkSMSBD account balance')
    expect(await within(box).findByTestId('sms-balance-amount')).toHaveTextContent('৳107.95')
    expect(api.get).toHaveBeenCalledWith('/super/sms-settings', { params: { balance: 1 } })
    unmount()
    vi.clearAllMocks()
    api.get.mockResolvedValue({ data: { data: universal({ driver: 'log' }) } })
    wrap(<PlatformSettings />)
    await screen.findByTestId('platform-settings')
    expect(screen.queryByTestId('sms-balance')).toBeNull()
  })
})
