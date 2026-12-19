import { describe, expect, it } from 'vitest'
import { amount, day, describe as describeRow, digits, lines, minus, paginate, reference } from '../features/cashbook/register'

// D356 CASH.1: the cash book register helpers - numbers in the chosen language, descriptions, A4 pages
const t = (k) => ({ 'r3.cash.reg.roll': 'রোল', 'r3.cash.reg.kind.donation': 'অনুদান', 'r3.cash.reg.anonymous': 'নাম প্রকাশে অনিচ্ছুক',
  'r3.cash.reg.kind.cancelled': 'বাতিল রশিদ', 'r3.cash.reg.kind.store': 'স্টোর বিক্রি' }[k] ?? k)

describe('cash book register (D356)', () => {
  it('writes every number in Bangla digits in Bangla and leaves English alone (D356 (9))', () => {
    expect(digits('2030', 'bn')).toBe('২০৩০')
    expect(digits('2030', 'en')).toBe('2030')
    expect(amount('135330.00', 'bn')).toBe('১৩৫৩৩০')
    expect(amount('1500.50', 'en')).toBe('1500.50')
    expect(day('2026-01-02', 'bn')).toBe('০২-০১-২০২৬')
    expect(day('2026-01-02', 'en')).toBe('02-01-2026')
  })

  it('composes the description like the sample: head, then the student with class, group and roll', () => {
    const fee = { kind: 'fee', head: 'বেতন আদায়', student: { name: 'সামিয়া', class: '১০ম', section: 'ক', group: 'বিজ্ঞান', roll: '35' } }
    expect(describeRow(fee, t, 'bn')).toBe('বেতন আদায়: সামিয়া, ১০ম ক, বিজ্ঞান, রোল ৩৫')
    expect(describeRow({ kind: 'donation', head: 'সাধারণ', donor: null }, t, 'bn')).toBe('অনুদান: সাধারণ, নাম প্রকাশে অনিচ্ছুক')
    expect(describeRow({ kind: 'expense', head: 'বিদ্যুৎ বিল', title: 'জানুয়ারি' }, t, 'bn')).toBe('বিদ্যুৎ বিল: জানুয়ারি')
    expect(describeRow({ kind: 'store', head: 'খাতা' }, t, 'bn')).toBe('স্টোর বিক্রি: খাতা')
    expect(reference({ kind: 'expense', ref: '12' }, 'bn')).toBe('#১২')
    expect(reference({ kind: 'fee', ref: 'R-2030' }, 'en')).toBe('R-2030')
  })

  it('lays the lines out as previous balance, rows, day total, running total', () => {
    const side = { previous: '10.00', days: [{ date: '2026-01-01', rows: [{ amount: '5.00' }, { amount: '2.00' }], total: '7.00', running: '17.00' }] }
    expect(lines(side).map(l => l.type)).toEqual(['previous', 'row', 'row', 'day', 'running'])
  })

  it('puts both tables on one A4 page when they fit, else income and expense on their own pages with the header on each', () => {
    expect(paginate({ income: [20, 20], expense: [20] }, { page: 1000, head: 50 })).toEqual([
      { parts: [{ side: 'income', from: 0, to: 2 }, { side: 'expense', from: 0, to: 1 }] }])
    const many = Array(30).fill(20)
    expect(paginate({ income: many, expense: [20, 20] }, { page: 300, head: 50 })).toEqual([
      { parts: [{ side: 'income', from: 0, to: 12 }] }, { parts: [{ side: 'income', from: 12, to: 24 }] },
      { parts: [{ side: 'income', from: 24, to: 30 }] }, { parts: [{ side: 'expense', from: 0, to: 2 }] }])
  })

  it('works out the cash in hand on whole paisa (D356: total income - total expense)', () => {
    expect(minus('143230.00', '137800.00')).toBe('5430.00')
    expect(minus('0.10', '0.30')).toBe('-0.20')
  })
})

import { render, screen, within } from '@testing-library/react'
import { vi, beforeEach } from 'vitest'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import { CashBook } from '../pages/r3/Money'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const LEDGER = {
  from: '2026-01-01', to: '2026-01-02',
  heads: { income: [{ key: 'fee:1', name: 'বেতন আদায়', kind: 'fee' }, { key: 'donation', name: null, kind: 'donation' }], expense: [{ key: 'expense:বিদ্যুৎ বিল', name: 'বিদ্যুৎ বিল', kind: 'expense' }] },
  income: { previous: '135330.00', total: '5200.00', closing: '140530.00', days: [{ date: '2026-01-01', total: '5200.00', running: '140530.00',
    rows: [{ date: '2026-01-01', kind: 'fee', head: 'বেতন আদায়', ref: '2030', amount: '500.00', student: { name: 'সামিয়া', class: '১০', section: null, group: null, roll: '35' } }] }] },
  expense: { previous: '107000.00', total: '3800.00', closing: '110800.00', days: [{ date: '2026-01-01', total: '3800.00', running: '110800.00',
    rows: [{ date: '2026-01-01', kind: 'expense', head: 'বিদ্যুৎ বিল', title: null, ref: '3254', amount: '3800.00' }] }] },
}
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)

describe('cash book page (D356)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    useInstitutionStore.setState({ institution: { name: 'Demo School' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/cashbook/ledger' ? LEDGER : { status: 'open', methods: [], history: [] } } }))
  })

  it('opens on today, shows the cash in hand and both tables of the sample in Bangla digits', async () => {
    i18n.changeLanguage('bn')
    wrap(<CashBook />)
    const register = await screen.findByTestId('cash-register')
    const today = new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' })
    expect(api.get).toHaveBeenCalledWith('/cashbook/ledger', { params: { from: today, to: today } })
    expect(within(screen.getByTestId('cash-in-hand')).getByText('২৯৭৩০')).toBeTruthy()   // 140530 - 110800
    expect(within(register).getByText('পূর্ববর্তী জের', { selector: '[data-side="income"] td' })).toBeTruthy()
    expect(within(register).getByText('বেতন আদায়: সামিয়া, ১০, রোল ৩৫')).toBeTruthy()
    expect(within(register).getByText('০১-০১-২০২৬ ইং তারিখের মোট আয়')).toBeTruthy()
    expect(within(register).getByText('০১-০১-২০২৬ ইং তারিখের মোট ব্যয়')).toBeTruthy()
    expect(within(register).getAllByText('১৪০৫৩০').length).toBeGreaterThan(0)
    expect(within(register).getAllByText('ভাউচার নং').length).toBe(1)
  })

  it('writes the same page in English with English digits', async () => {
    i18n.changeLanguage('en')
    wrap(<CashBook />)
    const register = await screen.findByTestId('cash-register')
    expect(within(register).getByText('Total income on 01-01-2026')).toBeTruthy()
    expect(within(register).getAllByText('140530').length).toBeGreaterThan(0)
    expect(within(register).getByText('#3254')).toBeTruthy()
  })
})
