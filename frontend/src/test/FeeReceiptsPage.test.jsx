import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import FeeReceipts from '../pages/admin/fees/FeeReceipts'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../features/fees/receiptImage', () => ({ downloadReceiptJpg: vi.fn(), shareReceiptJpg: vi.fn() }))

const ROW = { id: 5, receipt_no: 'R-2026-0005', paid_at: '2026-03-10T10:00:00+06:00', payment_method: 'cash', total: '300.00', lines: 1, student: { id: 1, student_id: 'S-1', name: 'Fixture' } }
const FULL = { ...ROW, lines: [{ line_no: 1, category: 'Fixture fee', period: 'once', paid_amount: '300.00' }], balance_left: '0.00', discount_total: '0.00', institution: { name: 'Fixture School' } }

// D325 RCT.2: the receipts page lists and searches receipts and opens one (print / PDF / JPG / share). Synthetic data only.
describe('receipts page (D325 RCT.2)', () => {
  beforeEach(() => { i18n.changeLanguage('en'); api.get.mockReset() })
  it('searches and opens a receipt', async () => {
    api.get.mockImplementation((url) => Promise.resolve({ data: url === '/fees/payments'
      ? { data: [ROW], meta: { current_page: 1, last_page: 1 } } : { data: FULL } }))
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><FeeReceipts /></MemoryRouter></QueryClientProvider>)
    expect((await screen.findAllByText('R-2026-0005')).length).toBeGreaterThan(0)
    fireEvent.change(screen.getByLabelText('Receipt no, student name or ID'), { target: { value: 'S-1' } })
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/fees/payments', { params: { q: 'S-1', page: 1 } }))
    fireEvent.click(screen.getAllByLabelText('Open R-2026-0005')[0])
    expect(await screen.findByTestId('receipt-view')).toHaveTextContent('Fixture School')
    expect(api.get).toHaveBeenCalledWith('/fees/receipt/5', { params: { format: 'json' } })
    expect(screen.getByText('PDF')).toBeInTheDocument()
  })
})

describe('cancel and correct (D325 RCT.3)', () => {
  beforeEach(() => { i18n.changeLanguage('en'); api.get.mockReset(); api.post.mockReset() })
  it('cancels with a reason and marks a cancelled receipt', async () => {
    let cancelled = false
    api.get.mockImplementation((url) => Promise.resolve({ data: url === '/fees/payments'
      ? { data: [{ ...ROW, cancelled }], meta: { current_page: 1, last_page: 1 } }
      : { data: { ...FULL, cancellation: cancelled ? { reason: 'Fixture', new_receipt_no: null } : null } } }))
    api.post.mockImplementation(() => { cancelled = true; return Promise.resolve({ data: { data: {} } }) })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><FeeReceipts /></MemoryRouter></QueryClientProvider>)
    fireEvent.click((await screen.findAllByLabelText('Open R-2026-0005'))[0])
    await screen.findByTestId('receipt-cancel')
    expect(screen.getByText('Cancel receipt')).toBeDisabled()   // a reason is required
    fireEvent.change(screen.getByLabelText('Reason for cancelling / correcting'), { target: { value: 'Wrong amount' } })
    fireEvent.click(screen.getByText('Cancel receipt'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/receipts/cancel', { receipt_no: 'R-2026-0005', reason: 'Wrong amount' }))
    expect(await screen.findByTestId('receipt-cancelled')).toHaveTextContent('Cancelled')
    expect(screen.queryByTestId('receipt-cancel')).toBeNull()
  })
})
