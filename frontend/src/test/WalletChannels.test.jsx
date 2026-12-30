import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import WalletRecharge from '../pages/wallet/WalletRecharge'
import WalletRecharges from '../pages/super/WalletRecharges'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)

// D264 WQR.3: each method's number and QR on the wallet page; the Super Admin sets them per method
describe('wallet payment channels (D264 WQR.3)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put', 'delete']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {}, openConfirm: (c) => c.onConfirm() })
    globalThis.URL.createObjectURL = vi.fn(() => 'blob:qr')
    globalThis.URL.revokeObjectURL = vi.fn()
  })

  it('shows each configured method, copies a number and outlines the chosen method', async () => {
    const writeText = vi.fn(() => Promise.resolve())
    Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true })
    api.get.mockImplementation((u) => Promise.resolve(u.endsWith('/qr') || u === '/wallet/bangla-qr' ? { data: new Blob(['x'], { type: 'image/png' }) }
      : u === '/subscription/sms-credits' ? { data: { data: { transactions: [] }, meta: {} } }
      : { data: { data: { instructions: '', methods: ['bkash', 'nagad', 'bangla_qr'], min: '1.00', balance: '0.00', bangla_qr: true, bkash: false, requests: [],
        channels: [{ method: 'bkash', account: '01700000000', label: 'Personal - Send Money', has_qr: false }, { method: 'nagad', account: null, label: null, has_qr: true }, { method: 'bangla_qr', account: null, label: null, has_qr: true }] } } }))
    wrap(<WalletRecharge />)
    const bkash = await screen.findByTestId('channel-bkash')
    expect(bkash).toHaveTextContent('01700000000')
    expect(bkash).toHaveTextContent('Personal - Send Money')
    expect(bkash).toHaveAttribute('data-active', 'true')
    fireEvent.click(bkash.querySelector('[data-action=copy]'))
    await waitFor(() => expect(writeText).toHaveBeenCalledWith('01700000000'))
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/wallet/channels/nagad/qr', { responseType: 'blob' }))
    expect(api.get).toHaveBeenCalledWith('/wallet/bangla-qr', { responseType: 'blob' })
    fireEvent.change(screen.getByTestId('recharge-form').querySelector('[name=method]'), { target: { value: 'nagad' } })
    expect(screen.getByTestId('channel-nagad')).toHaveAttribute('data-active', 'true')
    expect(screen.getByTestId('channel-bkash')).not.toHaveAttribute('data-active')
    expect(screen.getByRole('button', { name: 'Top up with bKash' })).toBeInTheDocument()   // D58: always offered, as on the SMS page before D263
  })

  it('the Super Admin saves a number and uploads a QR for a method', async () => {
    api.get.mockImplementation((u) => Promise.resolve(u === '/super/wallet/instructions' ? { data: { data: { instructions: '', bangla_qr: false } } }
      : u === '/super/wallet/channels' ? { data: { data: [{ method: 'bkash', account: null, label: null, has_qr: false }, { method: 'rocket', account: '01800000000', label: null, has_qr: true }, { method: 'bangla_qr', account: null, label: null, has_qr: false }] } }
      : u.endsWith('/qr') ? { data: new Blob(['x']) } : { data: { data: [] } }))
    api.put.mockResolvedValue({ data: { data: [] } })
    api.post.mockResolvedValue({ data: { data: [] } })
    api.delete.mockResolvedValue({ data: { data: [] } })
    wrap(<WalletRecharges />)
    const row = await screen.findByTestId('channel-row-bkash')
    fireEvent.change(row.querySelector('[name=account-bkash]'), { target: { value: '01700000000' } })
    fireEvent.change(row.querySelector('[name=label-bkash]'), { target: { value: 'Personal' } })
    fireEvent.click(row.querySelector('[data-action=save-channel]'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/super/wallet/channels/bkash', { account: '01700000000', label: 'Personal' }))
    fireEvent.change(row.querySelector('[name=qr-bkash]'), { target: { files: [new File(['x'], 'qr.png', { type: 'image/png' })] } })
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/wallet/channels/bkash/qr', expect.any(FormData), { onUploadProgress: expect.any(Function) }))
    const rocket = screen.getByTestId('channel-row-rocket')
    expect(rocket.querySelector('[name=account-rocket]')).toHaveValue('01800000000')
    fireEvent.click(rocket.querySelector('[data-action=remove-channel-qr]'))
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/super/wallet/channels/rocket/qr'))
    expect(screen.getByTestId('channel-row-bangla_qr').querySelector('[name=qr-bangla_qr]')).toBeNull()
  })
})
