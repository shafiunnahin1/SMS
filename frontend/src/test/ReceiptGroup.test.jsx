import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import i18n from '../i18n'
import ReceiptView from '../features/fees/ReceiptView'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../features/fees/receiptImage', () => ({ downloadReceiptJpg: vi.fn(), shareReceiptJpg: vi.fn() }))

const BASE = { id: 7, receipt_no: 'R-2026-0011', paid_at: '2026-11-10T10:00:00+06:00', payment_method: 'cash', student: { name: 'Fixture', student_id: 'S-1' }, roll: 5,
  lines: [{ line_no: 1, category: 'Session fee', period: '2027', paid_amount: '500.00' }], total: '500.00', dues_total: '500.00', discount_total: '0.00',
  balance: '0.00', balance_left: '0.00', institution: { name: 'Sample School' } }

// Owner 2026-12-19: the receipt shows class · group · section, leaving out what is missing. Synthetic data only.
describe('receipt class, group and section', () => {
  beforeEach(() => { i18n.changeLanguage('en') })
  it.each([
    [{ class: 'Nine', group: 'Science', section: 'A' }, 'Nine · Science · A'],
    [{ class: 'Nine', group: 'Science', section: null }, 'Nine · Science'],
    [{ class: 'Six', group: null, section: 'B' }, 'Six · B'],
    [{ class: 'Six', group: null, section: null }, 'Six'],
  ])('%o shows %s', (extra, text) => {
    render(<MemoryRouter><ReceiptView receipt={{ ...BASE, ...extra }} /></MemoryRouter>)
    const v = screen.getByTestId('receipt-view')
    expect(v).toHaveTextContent(text)
    if (!extra.group) expect(v).not.toHaveTextContent('Science')
  })
})
