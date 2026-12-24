import { dayOf, fmtMoney, fmtNumber } from '../i18n/format'

// docs/I18N.md section 3.4: Latin digits in every language (receipts and IDs stay unambiguous)
it('formats money and numbers with Latin digits in Bengali and English', () => {
  expect(fmtMoney(1700, 'bn')).toMatch(/^৳1,700$/)
  expect(fmtMoney('1200.50', 'en')).toBe('৳1,200.5')
  expect(fmtNumber(100000, 'bn')).not.toMatch(/[০-৯]/)
})

// a day the server sends as its first moment in Dhaka is that day, not the one before
it('reads the day of a date and of a moment', () => {
  expect(dayOf('2027-01-01')).toBe('2027-01-01')
  expect(dayOf('2026-12-31T18:00:00.000000Z')).toBe('2027-01-01')
  expect(dayOf('2027-01-01T23:59:00+06:00')).toBe('2027-01-01')
})
