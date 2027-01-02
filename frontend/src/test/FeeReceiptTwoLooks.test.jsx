import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import i18n from '../i18n'
import ReceiptView from '../features/fees/ReceiptView'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../features/fees/receiptImage', () => ({ downloadReceiptJpg: vi.fn(), shareReceiptJpg: vi.fn() }))

const RECEIPT = { id: 7, receipt_no: 'R-2026-0011', paid_at: '2026-11-10T10:00:00+06:00', payment_method: 'cash', student: { name: 'Fixture', student_id: 'S-1' }, class: 'Six', roll: 12,
  lines: [{ line_no: 1, category: 'Session fee', period: 'once', paid_amount: '900.00' }], total: '900.00', dues_total: '900.00', discount_total: '0.00',
  balance: '0.00', balance_left: '0.00', footer: 'Sample slogan', institution: { name: 'Sample School' } }

// D330 RCT.6: black-and-white by default (no primary colour), colour on request (the band solid primary); the PDF follows the
// choice; both print their backgrounds. Synthetic data only.
describe('receipt in black-and-white or colour (D330 RCT.6)', () => {
  beforeEach(() => { i18n.changeLanguage('en') })
  it('switches the look and the PDF follows it', () => {
    const onPdf = vi.fn()
    render(<MemoryRouter><ReceiptView receipt={RECEIPT} onPdf={onPdf} /></MemoryRouter>)
    const v = screen.getByTestId('receipt-view')
    expect(v).toHaveAttribute('data-look', 'bw')
    expect(v.className).toContain('[print-color-adjust:exact]')
    expect(screen.getByTestId('receipt-band').className).not.toContain('bg-primary')
    fireEvent.click(screen.getByRole('button', { name: 'PDF' }))
    expect(onPdf).toHaveBeenLastCalledWith(1)

    fireEvent.click(screen.getByLabelText('Colour'))
    expect(screen.getByTestId('receipt-view')).toHaveAttribute('data-look', 'colour')
    expect(screen.getByTestId('receipt-band').className).toContain('bg-primary text-on-primary')
    fireEvent.click(screen.getByRole('button', { name: 'PDF' }))
    expect(onPdf).toHaveBeenLastCalledWith(1, 'colour')
  })
})
