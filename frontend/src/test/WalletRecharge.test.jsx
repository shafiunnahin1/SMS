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

// D218 WAL.1: the admin files a manual top-up with the receipt; the Super Admin approves one and cannot reject without a reason
describe('wallet top-up (D218 WAL.1)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put', 'delete']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {}, openConfirm: (c) => c.onConfirm() })
    api.post.mockResolvedValue({ data: { data: {} } })
  })

  it('shows where to send and files a request with the receipt', async () => {
    api.get.mockResolvedValue({ data: { data: { instructions: 'bKash: 01700000000', methods: ['bkash', 'bank'], min: '1.00', balance: '25.00',
      requests: [{ id: 3, amount: '50.00', method: 'bank', trx_reference: 'DBBL-1', status: 'rejected', decision_note: 'unclear', created_at: '2026-11-14T10:00:00Z' }] } } })
    wrap(<WalletRecharge />)
    expect(await screen.findByTestId('instructions')).toHaveTextContent('bKash: 01700000000')
    expect(screen.getByTestId('requests')).toHaveTextContent('Not accepted')
    expect(screen.getByTestId('requests')).toHaveTextContent('Reason: unclear')
    const form = screen.getByTestId('recharge-form')
    fireEvent.change(form.querySelector('[name=amount]'), { target: { value: '1' } })
    fireEvent.change(form.querySelector('[name=trx_reference]'), { target: { value: 'BK9XA1' } })
    const file = new File(['x'], 'slip.png', { type: 'image/png' })
    fireEvent.change(form.querySelector('[name=receipt]'), { target: { files: [file] } })
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/wallet/recharge-requests', expect.any(FormData), { onUploadProgress: expect.any(Function) }))
    const fd = api.post.mock.calls[0][1]
    expect([fd.get('amount'), fd.get('method'), fd.get('trx_reference'), fd.get('receipt').name]).toEqual(['1', 'bkash', 'BK9XA1', 'slip.png'])
  })

  it('the Super Admin approves; reject needs a reason', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/super/wallet/instructions' ? { instructions: '' }
      : [{ id: 7, amount: '1.00', method: 'bkash', trx_reference: 'BK9XA1', status: 'pending', has_receipt: true, institution: { id: 1, name: 'Demo School' }, created_at: '2026-11-14T10:00:00Z' }] } }))
    wrap(<WalletRecharges />)
    const queue = await screen.findByTestId('queue')
    expect(queue).toHaveTextContent('Demo School')
    expect(queue.querySelector('[data-action=reject]')).toBeDisabled()
    fireEvent.click(queue.querySelector('[data-action=approve]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/wallet/recharge-requests/7/approve'))
    fireEvent.change(queue.querySelector('[name=reason-7]'), { target: { value: 'unclear' } })
    fireEvent.click(queue.querySelector('[data-action=reject]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/wallet/recharge-requests/7/reject', { reason: 'unclear' }))
  })

  // D263 WQR.2: the bKash button and the ledger on the wallet page, the Bangla QR form (three fields or the receipt alone)
  it('shows the bKash button, the QR, the ledger and files a Bangla QR request with the receipt alone', async () => {
    globalThis.URL.createObjectURL = vi.fn(() => 'blob:qr')
    globalThis.URL.revokeObjectURL = vi.fn()
    api.get.mockImplementation((u) => Promise.resolve(u === '/wallet/bangla-qr' ? { data: new Blob(['x'], { type: 'image/png' }) }
      : u === '/subscription/sms-credits' ? { data: { data: { transactions: [{ id: 9, type: 'subscription', amount: '-300.00', balance_after: '200.00', created_at: '2026-12-01T10:00:00Z' },
        { id: 8, type: 'purchase', amount: '500.00', balance_after: '500.00', created_at: '2026-11-30T10:00:00Z' }] }, meta: { next_cursor: null } } }
      : { data: { data: { instructions: '', methods: ['bkash', 'bangla_qr'], min: '1.00', balance: '200.00', bangla_qr: true, bkash: true,
        requests: [{ id: 4, amount: null, method: 'bangla_qr', trx_reference: null, payer_account: null, status: 'pending', created_at: '2026-12-01T10:00:00Z' }] } } }))
    wrap(<WalletRecharge />)
    expect(await screen.findByTestId('bangla-qr')).toHaveAttribute('src', 'blob:qr')
    expect(screen.getByRole('button', { name: 'Top up with bKash' })).toBeInTheDocument()
    const ledger = await screen.findByTestId('wallet-ledger')
    expect(ledger).toHaveTextContent('Subscription')
    expect(ledger).toHaveTextContent('Recharge')
    expect(screen.getByTestId('requests')).toHaveTextContent('Amount to be checked')
    const form = screen.getByTestId('recharge-form')
    expect(form.querySelector('[name=payer_account]')).toBeNull()
    fireEvent.change(form.querySelector('[name=method]'), { target: { value: 'bangla_qr' } })
    expect(screen.getByTestId('qr-either')).toBeInTheDocument()
    expect(form.querySelector('[name=amount]')).not.toBeRequired()
    expect(form.querySelector('[name=receipt]')).not.toBeRequired()
    fireEvent.change(form.querySelector('[name=receipt]'), { target: { files: [new File(['x'], 'slip.pdf', { type: 'application/pdf' })] } })
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/wallet/recharge-requests', expect.any(FormData), { onUploadProgress: expect.any(Function) }))
    const fd = api.post.mock.calls[0][1]
    expect([fd.get('method'), fd.get('amount'), fd.get('trx_reference'), fd.get('payer_account'), fd.get('receipt').name]).toEqual(['bangla_qr', null, null, null, 'slip.pdf'])
  })

  it('starts the bKash top-up from the wallet page', async () => {
    api.get.mockResolvedValue({ data: { data: { instructions: '', methods: ['bkash'], min: '1.00', balance: '0.00', bangla_qr: false, bkash: true, requests: [], transactions: [] }, meta: {} } })
    api.post.mockResolvedValue({ data: { data: { bkash_url: 'https://sandbox.example/pay' } } })
    const assign = vi.fn()
    Object.defineProperty(window, 'location', { value: { ...window.location, assign }, writable: true })
    wrap(<WalletRecharge />)
    fireEvent.click(await screen.findByRole('button', { name: 'Top up with bKash' }))
    const box = await screen.findByTestId('recharge')
    fireEvent.change(box.querySelector('[name=amount]'), { target: { value: '15' } })
    fireEvent.click(box.querySelector('[data-action=pay]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/subscription/sms-credits', { amount: '15' }))
    await waitFor(() => expect(assign).toHaveBeenCalledWith('https://sandbox.example/pay'))
    expect(screen.queryByTestId('qr-block')).toBeNull()
  })

  it('the Super Admin uploads the QR and approves a receipt-only request with the amount', async () => {
    globalThis.URL.createObjectURL = vi.fn(() => 'blob:qr')
    globalThis.URL.revokeObjectURL = vi.fn()
    const toasts = []
    useUiStore.setState({ addToast: (m) => toasts.push(m), openConfirm: (c) => c.onConfirm() })
    api.get.mockImplementation((u) => Promise.resolve(u === '/super/wallet/instructions' ? { data: { data: { instructions: '', bangla_qr: false } } }
      : u === '/super/wallet/bangla-qr' ? { data: new Blob(['x']) }
      : { data: { data: [{ id: 11, amount: null, method: 'bangla_qr', trx_reference: null, payer_account: null, status: 'pending', has_receipt: true, institution: { id: 1, name: 'Demo School' }, created_at: '2026-12-01T10:00:00Z' }] } }))
    wrap(<WalletRecharges />)
    const card = await screen.findByTestId('qr-card')
    expect(card).toHaveTextContent('No QR uploaded.')
    fireEvent.change(card.querySelector('[name=qr]'), { target: { files: [new File(['x'], 'qr.png', { type: 'image/png' })] } })
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/wallet/bangla-qr', expect.any(FormData), { onUploadProgress: expect.any(Function) }))
    const queue = await screen.findByTestId('queue')
    expect(queue).toHaveTextContent('Amount to be checked')
    fireEvent.click(queue.querySelector('[data-action=approve]'))
    expect(toasts).toContain('Enter the amount from the receipt before approving')
    expect(api.post).not.toHaveBeenCalledWith('/super/wallet/recharge-requests/11/approve', expect.anything())
    fireEvent.change(queue.querySelector('[name=amount-11]'), { target: { value: '120.50' } })
    fireEvent.click(queue.querySelector('[data-action=approve]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/wallet/recharge-requests/11/approve', { amount: '120.50' }))
  })
})
