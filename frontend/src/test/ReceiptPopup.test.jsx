import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import FeeReceipts from '../pages/admin/fees/FeeReceipts'
import { useUiStore } from '../store/uiStore'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../features/fees/receiptImage', () => ({ downloadReceiptJpg: vi.fn(), shareReceiptJpg: vi.fn() }))

const ROW = { id: 5, receipt_no: 'R-2026-0005', paid_at: '2026-03-10T10:00:00+06:00', payment_method: 'cash', total: '300.00', lines: 1, student: { id: 1, student_id: 'S-1', name: 'Fixture' } }
const FULL = { ...ROW, lines: [{ line_no: 1, category: 'Fixture fee', period: 'once', paid_amount: '300.00' }], balance_left: '0.00', discount_total: '0.00', institution: { name: 'Fixture School' } }

const page = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><FeeReceipts /></MemoryRouter></QueryClientProvider>)

// D352 RCP.1: the receipt opens in a pop-up; the PDF button never fails silently. Synthetic data only.
describe('receipt pop-up (D352 RCP.1)', () => {
  beforeEach(() => { i18n.changeLanguage('en'); api.get.mockReset(); useUiStore.setState({ toasts: [] }) })

  it('opens the receipt in a dialog and closes it with Esc', async () => {
    api.get.mockImplementation((url) => Promise.resolve({ data: url === '/fees/payments' ? { data: [ROW], meta: { current_page: 1, last_page: 1 } } : { data: FULL } }))
    page()
    expect(screen.queryByRole('dialog')).toBeNull()
    fireEvent.click((await screen.findAllByLabelText('Open R-2026-0005'))[0])
    const dialog = await screen.findByRole('dialog')
    await waitFor(() => expect(dialog).toContainElement(screen.getByTestId('receipt-view')))
    expect(dialog).toHaveTextContent('Fixture School')
    expect(screen.getByText('PDF')).toBeInTheDocument()
    fireEvent.keyDown(document, { key: 'Escape' })
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  })

  it('shows an error when the PDF answer is not a file', async () => {
    api.get.mockImplementation((url, cfg) => {
      if (url === '/fees/payments') return Promise.resolve({ data: { data: [ROW], meta: { current_page: 1, last_page: 1 } } })
      if (cfg?.responseType === 'blob') return Promise.resolve({ data: new Blob(['<html></html>'], { type: 'text/html' }) })
      return Promise.resolve({ data: { data: FULL } })
    })
    page()
    fireEvent.click((await screen.findAllByLabelText('Open R-2026-0005'))[0])
    fireEvent.click(await screen.findByText('PDF'))
    await waitFor(() => expect(useUiStore.getState().toasts.map(x => x.message)).toEqual(expect.arrayContaining([expect.stringContaining('could not be made')])))
  })
})
