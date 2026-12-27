import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { everyRow } from '../features/r3/ResourcePage'
import { DonationList } from '../pages/r3/Donations'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const all = Array.from({ length: 230 }, (_, i) => ({ id: i + 1, receipt_no: `DON-${i + 1}`, received_on: '2026-12-01', amount: '10.00', method: 'cash', status: 'received' }))
const page = (p = {}) => { const n = p.per_page ?? 25; const at = ((p.page ?? 1) - 1) * n; return { data: { data: all.slice(at, at + n), meta: { total: all.length, current_page: p.page ?? 1 } } } }
const receipts = () => new Set(screen.getAllByText(/^DON-\d+$/).map(e => e.textContent)).size

beforeEach(() => {
  vi.clearAllMocks(); i18n.changeLanguage('en'); useAuthStore.setState({ user: { role: 'admin' }, role: 'admin' })
  api.get.mockImplementation((u, o) => Promise.resolve(page(o?.params)))
})
const show = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><DonationList /></MemoryRouter></QueryClientProvider>)

describe('a list that comes in pages of 25', () => {
  it('says how many there are, brings the next page, and then all', async () => {
    show()
    expect(await screen.findByText('Showing 25 of 230')).toBeInTheDocument()
    expect(receipts()).toBe(25)
    fireEvent.click(screen.getByRole('button', { name: 'Show more' }))
    await screen.findByText('Showing 50 of 230')
    expect(receipts()).toBe(50)
    fireEvent.click(screen.getByRole('button', { name: 'Show all (230)' }))
    await waitFor(() => expect(screen.queryByTestId('more-rows')).toBeNull())
    expect(receipts()).toBe(230)
  }, 20000)   // draws 230 rows: over the default 5 seconds on a busy CI machine
  it('shows no buttons when the first page is everything or the server names no total', async () => {
    api.get.mockResolvedValue({ data: { data: all.slice(0, 3) } })
    show()
    await screen.findAllByText('DON-3')
    expect(screen.queryByTestId('more-rows')).toBeNull()
  })
  it('gives a chooser every row also where the server names only the total', async () => {
    expect(await everyRow('donors')).toHaveLength(230)
  })
})
