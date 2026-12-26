import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import i18n from '../i18n'
import ReceiptView from '../features/fees/ReceiptView'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../features/fees/receiptImage', () => ({ downloadReceiptJpg: vi.fn(), shareReceiptJpg: vi.fn() }))

const RECEIPT = { id: 7, receipt_no: 'R-2026-0010', paid_at: '2026-11-10T10:00:00+06:00', payment_method: 'cash', student: { name: 'Fixture', student_id: 'S-1' }, class: 'Six', roll: 12,
  lines: [{ line_no: 1, category: 'Session fee', period: 'once', paid_amount: '900.00' }], total: '900.00', dues_total: '900.00', discount_total: '0.00',
  balance: '0.00', balance_left: '0.00', footer: 'Sample slogan', collector: 'Sample collector', institution: { name: 'Sample School', address: 'Samplepur', phone: '01700000001', email: 'info@example.test' } }

// D328 RCT.5: the new receipt - the "Tuition / Fee Receipt" title, the payment method, two signatures with the collector, the footer
// line of the name and slogan; in Bangla the whole receipt (title, digits) is Bangla. Synthetic data only.
describe('receipt look (D328 RCT.5)', () => {
  beforeEach(() => { i18n.changeLanguage('en') })
  it('shows the new design in English', () => {
    render(<MemoryRouter><ReceiptView receipt={RECEIPT} /></MemoryRouter>)
    const v = screen.getByTestId('receipt-view')
    expect(v).toHaveTextContent('Tuition / Fee Receipt')
    expect(v).toHaveTextContent('Payment method: Cash')
    expect(v).toHaveTextContent("Depositor's signature")
    expect(v).toHaveTextContent('Sample collector')
    expect(v).toHaveTextContent('info@example.test')
    expect(screen.getByTestId('receipt-footer')).toHaveTextContent('Sample School · Sample slogan')
  })
  it('is all Bangla in Bangla', async () => {
    await i18n.changeLanguage('bn')
    render(<MemoryRouter><ReceiptView receipt={RECEIPT} /></MemoryRouter>)
    const v = screen.getByTestId('receipt-view')
    expect(v).toHaveTextContent('বেতন / ফি আদায়ের রসিদ')
    expect(v).toHaveTextContent('জমাদানকারীর স্বাক্ষর')
    expect(v).toHaveTextContent('১২')
  })
})
