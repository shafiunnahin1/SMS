import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import FeeCollect from '../pages/admin/fees/FeeCollect'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn() }, bindAuthStore: () => {} }))

const DUES = { total: '500.00', batches: { 4: 'A' }, lines: [{ key: '9:3:once', fee_category_id: 3, category: 'Exam fee', batch_id: 4, enrollment_id: 9, period: 'once', gross: '500.00', discount: '0.00', amount: '500.00', frequency: 'once', receipt_no: null }] }

// D325 RCT.4: a payment date (default today, a past day allowed) and, only with a balance left, the next due date: any time (default)
// or within a date (then a date picker). Synthetic data only.
describe('fee counter dates (D325 RCT.4)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post']) api[f].mockReset()
    i18n.changeLanguage('en')
    useInstitutionStore.setState({ modules: ['fees', 'students'] })
    useAuthStore.setState({ user: { role: 'admin' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/students' ? [{ id: 5, name: 'Karim', student_id: 'S-7' }] : DUES } }))
    api.post.mockResolvedValue({ data: { data: { id: 11, receipt_no: 'RCP-2026-00002', total: '300.00', balance: '200.00', lines: [{}] } } })
  })

  it('sends a past payment date and a next due date only with a balance', async () => {
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><FeeCollect /></MemoryRouter></QueryClientProvider>)
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'S-7' } })
    fireEvent.click(await screen.findByRole('button', { name: /Karim/ }))
    const row = (await screen.findAllByRole('row')).slice(1)[0]
    fireEvent.click(within(row).getByRole('checkbox'))
    expect(screen.getByTestId('paid-on').value).toBe(new Date().toLocaleDateString('en-CA'))
    expect(screen.queryByTestId('next-due')).toBeNull()   // nothing left
    fireEvent.change(screen.getByTestId('paid-input'), { target: { value: '300' } })
    expect(screen.getByTestId('next-due')).toBeInTheDocument()
    expect(screen.queryByTestId('next-due-date')).toBeNull()   // "any time" by default
    fireEvent.click(screen.getByLabelText('Within a date'))
    fireEvent.change(screen.getByTestId('next-due-date'), { target: { value: '2026-11-05' } })
    fireEvent.change(screen.getByTestId('paid-on'), { target: { value: '2026-01-02' } })
    fireEvent.click(screen.getByTestId('collect'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/collect', { student_id: 5, payment_method: 'cash', keys: ['9:3:once'], paid: '300.00',
      paid_on: '2026-01-02', next_due_date: '2026-11-05' }))
  })
})
