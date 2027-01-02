import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import PlatformSettings from '../pages/super/PlatformSettings'
import WalletRecharge from '../pages/wallet/WalletRecharge'
import ConfirmModal from '../components/ConfirmModal'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../features/landing/LandingVideoCard', () => ({ default: () => null }))
vi.mock('../features/brand/PlatformLogoCard', () => ({ default: () => null }))

const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}<ConfirmModal /></MemoryRouter></QueryClientProvider>)
const secret = (set, hint = null, source = null) => ({ set, hint, source })
const setOf = (ready, base) => ({ base_url: base, ready, app_key: secret(ready, ready ? '••••1111' : null, ready ? 'panel' : null),
  app_secret: secret(ready, null, ready ? 'panel' : null), username: secret(ready, null, ready ? 'panel' : null), password: secret(ready, null, ready ? 'panel' : null) })
const settings = (over = {}) => {
  const sets = { live: setOf(false, 'https://tokenized.pay.bka.sh/v1.2.0-beta'), sandbox: setOf(true, 'https://tokenized.sandbox.bka.sh/v1.2.0-beta') }
  return { rate: '0.40', sender_id: null, api_key_set: false, driver: 'log', sent_this_month: 0, charged_this_month: '0.00', effective_sender: null,
    bkash: { ...sets.sandbox, sandbox: true, active: 'sandbox', enabled: true, configured: true, callback_base: null, callback_default: 'https://admin.example.test', sets, ...over } }
}

// D265 (4) BKM.2: Off / Live / Sandbox, a Live part and a Sandbox part each with its own save, test and remove; the wallet button
describe('bKash live and sandbox settings (D265)', () => {
  afterEach(() => vi.clearAllMocks())

  it('shows both sets, which is in use, and switches the platform off', async () => {
    await i18n.changeLanguage('en')
    api.get.mockResolvedValue({ data: { data: settings() } })
    api.put.mockResolvedValue({ data: { data: settings({ enabled: false, configured: false }) } })
    wrap(<PlatformSettings />)
    const card = await screen.findByTestId('bkash-settings')
    expect(within(card).getByTestId('bkash-set-live')).toBeInTheDocument()
    expect(within(card).getByTestId('bkash-set-sandbox')).toBeInTheDocument()
    expect(within(card).getByTestId('bkash-in-use-sandbox')).toBeInTheDocument()
    expect(within(card).queryByTestId('bkash-in-use-live')).toBeNull()
    expect(within(card).getByTestId('bkash-ready-live')).toHaveTextContent('Incomplete')
    expect(within(card).getByTestId('bkash-ready-sandbox')).toHaveTextContent('Complete')
    expect(within(card).getByRole('radio', { name: 'Sandbox (test)' })).toBeChecked()
    fireEvent.click(within(card).getByRole('radio', { name: 'Off' }))
    fireEvent.click(card.querySelector('[data-action="bkash-apply"]'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/super/sms-settings', { bkash: { enabled: false, callback_base: null } }))
    expect(await within(card).findByTestId('bkash-in-use')).toHaveTextContent('bKash is off now')
  })

  it('choosing Live turns bKash on with the live set', async () => {
    api.get.mockResolvedValue({ data: { data: settings({ enabled: false }) } })
    api.put.mockResolvedValue({ data: { data: settings({ active: 'live', sandbox: false }) } })
    wrap(<PlatformSettings />)
    const card = await screen.findByTestId('bkash-settings')
    expect(within(card).getByRole('radio', { name: 'Off' })).toBeChecked()
    fireEvent.click(within(card).getByRole('radio', { name: 'Live' }))
    fireEvent.click(card.querySelector('[data-action="bkash-apply"]'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/super/sms-settings', { bkash: { enabled: true, sandbox: false, callback_base: null } }))
  })

  it('saves and tests each set on its own; the test is off for an incomplete set', async () => {
    api.get.mockResolvedValue({ data: { data: settings() } })
    api.put.mockResolvedValue({ data: { data: { ...settings(), bkash: { ...settings().bkash, test_ok: false, test_error: 'token: refused' } } } })
    wrap(<PlatformSettings />)
    const live = await screen.findByTestId('bkash-set-live')
    expect(live.querySelector('[data-action="bkash-test-live"]')).toBeDisabled()
    fireEvent.change(live.querySelector('[name="live_app_key"]'), { target: { value: 'live-key-2222' } })
    fireEvent.click(live.querySelector('[data-action="bkash-save-live"]'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/super/sms-settings',
      { bkash: { mode: 'live', base_url: 'https://tokenized.pay.bka.sh/v1.2.0-beta', app_key: 'live-key-2222' } }))
    await waitFor(() => expect(live.querySelector('[name="live_app_key"]')).toHaveValue(''))
    const sandbox = screen.getByTestId('bkash-set-sandbox')
    fireEvent.click(sandbox.querySelector('[data-action="bkash-test-sandbox"]'))
    await waitFor(() => expect(api.put).toHaveBeenLastCalledWith('/super/sms-settings', { bkash_test: true, bkash_test_mode: 'sandbox' }))
    expect(await within(sandbox).findByTestId('bkash-test-error-sandbox')).toHaveTextContent('token: refused')
  })

  it('removes the keys of one set only after a confirmation', async () => {
    api.get.mockResolvedValue({ data: { data: settings() } })
    api.put.mockResolvedValue({ data: { data: settings() } })
    wrap(<PlatformSettings />)
    const sandbox = await screen.findByTestId('bkash-set-sandbox')
    expect(screen.getByTestId('bkash-set-live').querySelector('[data-action="bkash-clear-live"]')).toBeNull()   // nothing saved there
    fireEvent.click(sandbox.querySelector('[data-action="bkash-clear-sandbox"]'))
    expect(api.put).not.toHaveBeenCalled()
    const dialog = await screen.findByRole('alertdialog')
    fireEvent.click(within(dialog).getAllByRole('button').at(-1))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/super/sms-settings', { bkash: { mode: 'sandbox', clear: true } }))
  })

  it('the wallet page hides the bKash button while bKash is off', async () => {
    const wallet = (flag) => ({ data: { data: { instructions: '', methods: ['bkash'], min: '1.00', balance: '0.00', bangla_qr: false, bkash: flag, bkash_enabled: flag, requests: [], transactions: [] }, meta: {} } })
    api.get.mockResolvedValue(wallet(false))
    const { unmount } = wrap(<WalletRecharge />)
    await screen.findByTestId('wallet-recharge')
    expect(screen.queryByRole('button', { name: 'Top up with bKash' })).toBeNull()
    unmount()
    api.get.mockResolvedValue(wallet(true))
    wrap(<WalletRecharge />)
    expect(await screen.findByRole('button', { name: 'Top up with bKash' })).toBeInTheDocument()
  })
})
