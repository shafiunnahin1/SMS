import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import BatchList from '../pages/admin/batches/BatchList'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const years = [{ id: 8, name: '2027', is_current: false }, { id: 7, name: '2026', is_current: true }]

// D300 (1) AY.1: sections by academic year; the current year by default. D349 YE.4: the next year is created on the year-end page, not here
describe('sections by academic year (D300)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en'); useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} }) })

  it('shows the current year by default; the next-year button is on the year-end page (D349)', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? years : u === '/batches'
      ? [{ id: 1, name: 'A', program: { id: 1, name: 'Six' }, students_count: 3, max_capacity: 40, status: 'running' }] : [] } }))
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><BatchList /></MemoryRouter></QueryClientProvider>)
    expect(await screen.findByLabelText('Academic year')).toHaveValue('7')
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/batches', { params: expect.objectContaining({ academic_year_id: '7' }) }))
    expect(screen.queryByRole('button', { name: /Create next academic year/ })).toBeNull()   // test changed by D349 (moved to YearEnd.test.jsx)
    expect(screen.getByText('2026 (current)')).toBeInTheDocument()
  })
})
