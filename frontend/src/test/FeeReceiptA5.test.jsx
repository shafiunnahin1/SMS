import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import i18n from '../i18n'
import ReceiptView from '../features/fees/ReceiptView'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../features/fees/receiptImage', () => ({ downloadReceiptJpg: vi.fn(), shareReceiptJpg: vi.fn() }))

const RECEIPT = { id: 7, receipt_no: 'R-2026-0009', paid_at: '2026-03-10T10:00:00+06:00', student: { name: 'Fixture', student_id: 'S-1' }, class: 'Six', roll: 4,
  lines: [{ line_no: 1, category: 'Session fee', period: 'once', paid_amount: '500.00' }], total: '500.00', dues_total: '500.00', discount_total: '0.00',
  balance: '300.00', balance_left: '300.00', next_due_date: '2026-04-10', footer: 'Fixture slogan', institution: { name: 'Fixture School' } }

// D325 RCT.1: one A5 copy without labels by default; "with office copy" shows two labelled copies and the PDF asks for copies=2;
// the totals are table rows (no overlap in the JPG); the footer line and the next due date are printed. Synthetic data only.
describe('A5 receipt (D325 RCT.1)', () => {
  beforeEach(() => { i18n.changeLanguage('en') })
  it('single copy by default, two labelled copies on request, footer and next due date', () => {
    const onPdf = vi.fn()
    render(<MemoryRouter><ReceiptView receipt={RECEIPT} onPdf={onPdf} /></MemoryRouter>)
    expect(screen.getAllByTestId('receipt-view')).toHaveLength(1)
    expect(screen.queryByTestId('receipt-copy-label')).toBeNull()
    expect(screen.getByTestId('receipt-footer')).toHaveTextContent('Fixture slogan')
    expect(screen.getByTestId('receipt-next-due')).toBeInTheDocument()
    expect(screen.getByTestId('receipt-balance').tagName).toBe('TR')
    fireEvent.click(screen.getByText('PDF')); expect(onPdf).toHaveBeenLastCalledWith(1)
    fireEvent.click(screen.getByText('With office copy'))
    expect(screen.getAllByTestId('receipt-view')).toHaveLength(2)
    expect(screen.getAllByTestId('receipt-copy-label').map(e => e.textContent)).toEqual(['Office copy', 'Student copy'])
    fireEvent.click(screen.getByText('PDF')); expect(onPdf).toHaveBeenLastCalledWith(2)
  })
})
