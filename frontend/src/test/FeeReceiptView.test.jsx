import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import ReceiptView from '../features/fees/ReceiptView'
import FeeReceiptPage from '../pages/public/FeeReceiptPage'
import { downloadReceiptJpg, shareReceiptJpg } from '../features/fees/receiptImage'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../features/fees/receiptImage', () => ({ downloadReceiptJpg: vi.fn(() => Promise.resolve()), shareReceiptJpg: vi.fn(() => Promise.resolve(false)) }))
const at = (el, path = '/') => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter initialEntries={[path]}><Routes><Route path="/r/:code" element={el} /><Route path="/" element={el} /></Routes></MemoryRouter></QueryClientProvider>)

const RECEIPT = { receipt_no: 'R-2026-0001', paid_at: '2026-03-10T10:00:00+06:00', student: { name: 'Fixture', student_id: 'S-1' }, class: 'Six', section: 'A', roll: 4,
  lines: [{ line_no: 1, category: 'Session fee', period: 'once', paid_amount: '500.00' }], total: '500.00', dues_total: '1500.00', discount_total: '200.00',
  balance: '0.00', balance_left: '800.00', carried_to: 'R-2026-0002', qr_url: 'https://fixture.example.test/r/' + 'a'.repeat(48), total_words: 'Five hundred taka',
  institution: { name: 'Fixture School', address: 'Fixture road', phone: '01700000000', logo: null } }

// D324 FEE.4: the receipt with the institution's head and a QR; total due, discount, paid, balance (0 with the newer receipt's no when
// carried); JPG download and share (falls back to a download); the QR page shows it without login, tells robots not to index, and
// a wrong code shows only "not found". Synthetic data only.
describe('fee receipt view and QR page (D324 FEE.4)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en') })

  it('shows the head, QR and totals, and saves or shares a JPG', async () => {
    at(<ReceiptView receipt={RECEIPT} />)
    expect(screen.getByText('Fixture School')).toBeInTheDocument()
    expect(screen.getByTestId('receipt-qr').querySelector('svg')).not.toBeNull()
    const totals = screen.getByTestId('receipt-totals')
    expect(totals).toHaveTextContent('Total due'); expect(totals).toHaveTextContent('Discount'); expect(totals).toHaveTextContent('Paid')
    expect(screen.getByTestId('receipt-balance')).toHaveTextContent('R-2026-0002')
    expect(screen.queryByText('PDF')).toBeNull()   // no PDF without a sign-in
    fireEvent.click(screen.getByText('Download JPG'))
    await waitFor(() => expect(downloadReceiptJpg).toHaveBeenCalledWith(expect.any(HTMLElement), 'R-2026-0001'))
    fireEvent.click(screen.getByText('Share'))
    await waitFor(() => expect(shareReceiptJpg).toHaveBeenCalled())
    await waitFor(() => expect(downloadReceiptJpg).toHaveBeenCalledTimes(2))   // the browser cannot share files: downloaded instead
  })

  it('the QR page shows the receipt without login and is not indexed', async () => {
    api.get.mockResolvedValue({ data: { data: RECEIPT } })
    at(<FeeReceiptPage />, '/r/' + 'a'.repeat(48))
    expect(await screen.findByTestId('receipt-view')).toHaveTextContent('R-2026-0001')
    expect(api.get).toHaveBeenCalledWith('/public/fee-receipts/' + 'a'.repeat(48))
    expect(document.head.querySelector('meta[name="robots"]')?.content).toContain('noindex')
  })

  it('a wrong code shows only not found', async () => {
    api.get.mockRejectedValue({ response: { status: 404 } })
    at(<FeeReceiptPage />, '/r/' + 'b'.repeat(48))
    expect(await screen.findByText('Receipt not found')).toBeInTheDocument()
    expect(screen.queryByTestId('receipt-view')).toBeNull()
  })
})
