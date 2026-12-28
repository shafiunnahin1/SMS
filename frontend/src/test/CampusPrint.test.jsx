import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { hasPrintable } from '../features/print/PagePrintBar'
import { sheetOf } from '../features/print/pageExport'
import Library from '../pages/library/Library'
import Transport from '../pages/transport/Transport'
import Hostel from '../pages/hostel/Hostel'
import Hifz from '../pages/hifz/Hifz'
import Behavior from '../pages/behavior/Behavior'
import Health from '../pages/health/Health'
import Risk from '../pages/risk/Risk'
import MemoRegister from '../pages/admin/memo/MemoRegister'
import WalletRecharge from '../pages/wallet/WalletRecharge'
import Branches from '../pages/branches/Branches'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const answer = (map) => api.get.mockImplementation((u, o) => { const v = map[u]; return Promise.resolve({ data: typeof v === 'function' ? v(o?.params ?? {}) : { data: v ?? [] } }) })
// what lands on the paper: the tables' rows, and no form or button beside them
const paper = (container) => {
  const sheet = sheetOf(container)
  const rows = [...sheet.querySelectorAll('tbody tr')].map(r => [...r.cells].map(c => c.textContent))
  const out = { rows, captions: [...sheet.querySelectorAll('caption')].map(c => c.textContent), forms: sheet.querySelectorAll('form, button').length }
  sheet.parentElement.remove()
  return out
}

beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en'); useAuthStore.setState({ user: { role: 'admin' }, role: 'admin' }) })

describe('the lists of library, transport and hostel on paper (D360)', () => {
  const books = (n, from = 0) => Array.from({ length: n }, (_, i) => ({ id: from + i + 1, title: `Book ${from + i + 1}`, total_copies: 2, available_copies: 1 }))
  it('prints the books on the screen, and "show all" brings the rest', async () => {
    answer({ '/library/books': ({ page, per_page }) => ({ data: per_page === 50 ? books(50) : page === 1 ? books(200) : books(30, 200), meta: { total: 230, last_page: per_page === 50 ? 5 : 2, categories: [] } }) })
    const { container } = wrap(<Library />)
    await screen.findAllByTestId('book')
    let p = paper(container)
    expect([p.rows.length, p.captions, p.forms]).toEqual([50, ['Books · 50 of 230'], 0])
    fireEvent.click(screen.getByRole('button', { name: 'Show all (230)' }))
    await waitFor(() => expect(screen.getAllByTestId('book')).toHaveLength(230))
    p = paper(container)
    expect([p.rows.length, p.captions]).toEqual([230, ['Books']])
    expect(p.rows[229]).toEqual(['230', 'Book 230', '—', '—', '—', '2', '1'])
  })
  it('prints the overdue books with the fine', async () => {
    answer({ '/library/overdue': [{ id: 8, book: { id: 4, title: 'Gitanjali' }, student: { id: 2, name: 'Rafi', student_id: '25' }, due_date: '2026-11-01', status: 'overdue', fine_amount: '0.00', fine_so_far: '25.00' }] })
    const { container } = wrap(<Library />)
    expect(hasPrintable(container)).toBe(false)   // an empty list: no print bar
    fireEvent.click(screen.getByRole('tab', { name: 'Overdue and fines' }))
    await screen.findByTestId('issue-row')
    expect(paper(container).rows[0].slice(0, 6)).toEqual(['1', 'Gitanjali', 'Rafi', '25', '2026-11-01', 'Overdue'])
    expect(paper(container).rows[0][6]).toContain('25')
  })
  it('prints the routes, and an open route with its stops and students instead', async () => {
    answer({ '/transport/routes': [{ id: 1, name: 'North', vehicle: { id: 2, name: 'Bus 1', capacity: 30 }, riders: 1, morning_departure: '07:00', stops: [{ id: 5, sequence: 1, stop_name: 'Gate', pickup_time: '07:10' }] }],
      '/transport/routes/1/students': [{ id: 9, student: { id: 3, name: 'Mina', student_id: '31' }, stop: { stop_name: 'Gate' }, direction: 'both' }] })
    const { container } = wrap(<Transport />)
    fireEvent.click(await screen.findByRole('button', { name: 'North' }))
    await screen.findByTestId('rider')
    const p = paper(container)
    expect(p.captions).toEqual(['North · Bus 1 · Stops', 'North · Bus 1 · Students on this route'])
    expect(p.rows).toEqual([['1', 'Gate', '07:10', '—'], ['1', 'Mina', '31', 'Gate', 'Both ways']])
    fireEvent.click(screen.getByRole('button', { name: 'North' }))
    expect(paper(container).captions).toEqual(['Routes'])
  })
  it('prints the hostel lists under the name of the hostel; a roll call not taken stays blank', async () => {
    answer({ '/hostel': [{ id: 1, name: 'Shapla', type: 'girls', seats: 10, occupied: 1, total_rooms: 2 }],
      '/hostel/allocations': [{ id: 4, student: { name: 'Mina', student_id: '31' }, hostel: { name: 'Shapla' }, room: { room_number: '101' }, check_in_date: '2026-12-01', status: 'active', with_mess: true }],
      '/hostel/1/attendance': () => ({ data: { taken: false, rows: [{ student: { id: 3, name: 'Mina', student_id: '31' }, room_number: '101', status: 'present' }] } }) })
    const { container } = wrap(<Hostel />)
    await screen.findByTestId('allocation')
    expect(paper(container).rows).toEqual([['1', 'Mina', '31', 'Shapla', '101', '2026-12-01', 'Yes']])
    fireEvent.click(screen.getByRole('tab', { name: 'Night roll call' }))
    await screen.findByTestId('attendance-row')
    const p = paper(container)
    expect(p.rows).toEqual([['1', 'Mina', '31', '101', '—']])
    expect(p.captions[0]).toMatch(/^Shapla · Night roll call · .*not taken yet$/)
    expect(p.forms).toBe(0)
  })
})

describe('the lists of the specialised menu on paper (D360 MENU.19)', () => {
  it('hifz: the progress of a batch, and an open student\'s entries instead', async () => {
    const student = { id: 3, name: 'Mina', student_id: '31' }
    answer({ '/batches': [{ id: 1, name: 'A' }], '/hifz/batches/1/overview': () => ({ data: { stale_days: 7, students: [{ student, paras: 2, percent: 6.7, stale: true }] } }),
      '/hifz/students/3/progress': () => ({ data: { progress: { paras: 2, percent: 6.7, pages: 40 }, timeline: [{ id: 5, record_date: '2026-12-01', kind: 'sabaq', from: [2, 1], to: [2, 5], pages: 1, quality: 4, mistakes: 0, remarks: null }] } }) })
    const { container } = wrap(<Hifz />)
    await waitFor(() => expect(container.querySelector('select[name=batch] option[value="1"]')).not.toBeNull())
    fireEvent.change(container.querySelector('select[name=batch]'), { target: { value: '1' } })
    await screen.findByTestId('hifz-students')
    expect(paper(container).rows).toEqual([['1', 'Mina', '31', '2', '6.7', 'behind (no new lesson in 7 days)']])
    fireEvent.click(screen.getByRole('button', { name: 'Open' }))
    await screen.findByText('Mina (31)')
    expect(paper(container).captions).toEqual(['Mina (31)'])
    const p = paper(container)
    expect(p.rows[0].slice(2)).toEqual(['Sabaq (new lesson)', '2:1 – 2:5', '1', '4', '0', '—'])
    expect([p.rows.length, p.forms]).toEqual([1, 0])
  })
  it('behaviour: the recent entries, and an open student\'s entries instead', async () => {
    const e = { id: 1, type: 'positive', category: 'social', title: 'Helped a friend', date: '2026-12-01', student: { name: 'Rafi' } }
    answer({ '/behavior': [e], '/behavior/find': () => ({ data: { id: 2 } }),
      '/students/2/behavior': () => ({ data: { student: { name: 'Mina', student_id: '31' }, summary: { positive: 0, negative: 1, neutral: 0 }, entries: [{ id: 4, type: 'negative', title: 'Late', date: '2026-12-02' }] } }) })
    const { container } = wrap(<Behavior />)
    await screen.findByTestId('behavior-recent')
    expect(paper(container).rows).toEqual([['1', 'Rafi', '2026-12-01', 'Positive', 'Social', 'Helped a friend', '—', '—']])
    fireEvent.change(container.querySelector('input[name=student_code]'), { target: { value: '31' } })
    fireEvent.submit(screen.getByTestId('find-form'))
    await screen.findByTestId('behavior-summary')
    const p = paper(container)
    expect([p.captions, p.rows, p.forms]).toEqual([['Mina (31)'], [['1', '2026-12-02', 'Negative', '—', 'Late', '—', '—']], 0])
  })
  it('health: names and blood groups of a class, never the conditions', async () => {
    answer({ '/health/reports': [{ id: 1, name: 'Class 8', records: 1, students: 2, batches: [{ id: 5, name: 'A' }] }],
      '/health/reports/1': () => ({ data: { students: 2, missing: 1, with_conditions: 1, no_blood_group: 0, blood_groups: { 'O+': 1 }, rows: [{ id: 2, name: 'Rafi', student_id: '25', has_record: true, blood_group: 'O+', medical_conditions: 'asthma' }, { id: 3, name: 'Mina', student_id: '31', has_record: false }] } }) })
    const { container } = wrap(<Health />)
    fireEvent.click(await screen.findByText('Class 8'))
    await screen.findByTestId('health-summary')
    const p = paper(container)
    expect(p.captions).toEqual(['Class 8'])
    expect(p.rows).toEqual([['1', 'Rafi', '25', 'O+'], ['2', 'Mina', '31', 'No record']])
  })
  it('needs support: name, level and why, and how many of the total', async () => {
    answer({ '/risk/flags': () => ({ data: [{ id: 1, level: 'high', status: 'open', computed_on: '2026-12-01', student: { name: 'Rafi', student_id: '25' }, batch: { name: 'A' }, reasons: [{ kind: 'dues', details: { months_due: 3 } }] }], meta: { total: 60 } }) })
    const { container } = wrap(<Risk />)
    await screen.findByTestId('risk-list')
    const p = paper(container)
    expect(p.captions).toEqual(['Alerts · 1 of 60'])
    expect(p.rows).toEqual([['1', 'Rafi', '25', 'A', 'High', 'Fees: 3 months of fees due', '—']])
    expect(p.forms).toBe(0)
  })
})

describe('the lists of the settings menu on paper (D360 MENU.21)', () => {
  it('a table that never goes on paper brings no print bar', () => {
    const { container } = render(<div><div data-noprint><table /></div></div>)
    expect(hasPrintable(container)).toBe(false)
    container.append(document.createElement('table'))
    expect(hasPrintable(container)).toBe(true)
  })
  const memo = (id) => ({ id, memo_no: `${id}`, memo_no_bn: `M-${id}`, doc_kind: 'tc', recipient: 'Rafi', status: id === 2 ? 'cancelled' : 'issued', cancel_reason: id === 2 ? 'wrong name' : null, issued_by: 'Admin', issued_at: '2026-11-14T10:00:00Z' })
  it('prints the memo register: what is on the screen, then the whole of it', async () => {
    answer({ '/memo-register': ({ page = 1 }) => ({ data: page === 1 ? Array.from({ length: 50 }, (_, i) => memo(i + 1)) : [memo(51)], meta: { total: 51, last_page: 2 } }) })
    const { container } = wrap(<MemoRegister />)
    await screen.findByTestId('memo-rows')
    let p = paper(container)
    expect([p.rows.length, p.captions, p.forms]).toEqual([50, ['Memo register · 50 of 51'], 0])
    expect(p.rows[1].slice(0, 4)).toEqual(['2', 'M-2', 'Transfer certificate (TC)', 'Rafi'])
    expect(p.rows[1][6]).toBe('Cancelled (wrong name)')
    fireEvent.click(screen.getByRole('button', { name: 'Show all (51)' }))
    await waitFor(() => expect(screen.getByTestId('memo-rows').children).toHaveLength(51))
    p = paper(container)
    expect([p.rows.length, p.captions]).toEqual([51, ['Memo register']])
  })
  it('prints the top-up requests and the ledger of the wallet, never the account paid from', async () => {
    answer({ '/wallet/recharge-requests': { instructions: 'x', methods: ['bank'], min: '1.00', balance: '25.00', requests: [{ id: 3, amount: '50.00', method: 'bank', trx_reference: 'DBBL-1', payer_account: '0199', status: 'approved', created_at: '2026-11-14T10:00:00Z' }] },
      '/subscription/sms-credits': { transactions: [{ id: 9, type: 'usage', amount: '-3.00', balance_after: '22.00', created_at: '2026-12-01T10:00:00Z' }] } })
    const { container } = wrap(<WalletRecharge />)
    await screen.findByTestId('wallet-ledger')
    const p = paper(container)
    expect([p.captions, p.rows.length, p.forms]).toEqual([['Top-up requests', 'Recharges and spending'], 2, 0])
    expect(p.rows[0][3]).toBe('DBBL-1')
    expect(p.rows[1][2]).toBe('SMS')
    expect(JSON.stringify(p.rows)).not.toContain('0199')
  })
  it('prints the branches without the form', async () => {
    answer({ '/branches': { is_head_office: true, is_branch: false, branches: [{ id: 7, name: 'Rose Mirpur', branch_name: 'Mirpur', host: 'm.example.test', status: 'active', pending_activation: false }] } })
    const { container } = wrap(<Branches />)
    await screen.findByTestId('branch-list')
    const p = paper(container)
    expect([p.captions, p.forms]).toEqual([['Branches'], 0])
    expect(p.rows[0].slice(0, 4)).toEqual(['1', 'Mirpur', 'Rose Mirpur', 'm.example.test'])
  })
})
