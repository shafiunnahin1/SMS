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
