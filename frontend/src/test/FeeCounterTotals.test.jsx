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

const line = (key, category, period, amount, extra = {}) => ({ key, fee_category_id: extra.cat ?? 1, category, batch_id: 4, enrollment_id: 9, period, gross: amount, discount: '0.00', amount, frequency: 'once', receipt_no: null, ...extra })
const DUES = { total: '2850.00', batches: { 4: 'A' }, lines: [
  line('9:1:once', 'Session fee', 'once', '800.00', { receipt_no: 'RCP-2026-00001' }),
  line('9:2:2026-01', 'Tuition', '2026-01', '500.00', { cat: 2, frequency: 'monthly' }),
  line('9:2:2026-02', 'Tuition', '2026-02', '500.00', { cat: 2, frequency: 'monthly' }),
  line('9:2:2026-03', 'Tuition', '2026-03', '500.00', { cat: 2, frequency: 'monthly' }),
  line('9:3:once', 'Exam fee', 'once', '550.00', { cat: 3 })] }

const open = async () => {
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><FeeCollect /></MemoryRouter></QueryClientProvider>)
  fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'S-7' } })
  fireEvent.click(await screen.findByRole('button', { name: /Karim/ }))
  await screen.findByText('Previous balance · receipt RCP-2026-00001')
}

// D324 FEE.2: the counter's rows, one paid and one discount box, the balance live; months together or apart
describe('fee counter by totals (D324 FEE.2)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post']) api[f].mockReset()
    window.localStorage.clear()
    i18n.changeLanguage('en')
    useInstitutionStore.setState({ modules: ['fees', 'students'] })
    useAuthStore.setState({ user: { role: 'admin' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/students' ? [{ id: 5, name: 'Karim', student_id: 'S-7' }] : DUES } }))
    api.post.mockResolvedValue({ data: { data: { id: 11, receipt_no: 'RCP-2026-00002', total: '2000.00', balance: '750.00', lines: [{}, {}, {}, {}, {}] } } })
  })

  it('shows the earlier balance, the months in one row and the exam fee; paid and discount leave a balance', async () => {
    await open()
    const rows = screen.getAllByRole('row').slice(1)
    expect(rows.map(r => r.getAttribute('data-row'))).toEqual(['previous', 'months', 'line'])
    expect(within(rows[1]).getByText('2026-01, 2026-02, 2026-03')).toBeInTheDocument()
    for (const r of rows) fireEvent.click(within(r).getByRole('checkbox'))
    expect(screen.getByTestId('counter-totals')).toHaveTextContent('2,850')
    fireEvent.change(screen.getByTestId('discount-input'), { target: { value: '100' } })
    fireEvent.change(screen.getByTestId('paid-input'), { target: { value: '2000' } })
    expect(screen.getByTestId('balance')).toHaveTextContent('750')

    // too much is refused before sending
    fireEvent.change(screen.getByTestId('paid-input'), { target: { value: '2800' } })
    expect(screen.getByRole('alert')).toHaveTextContent('cannot exceed the total')
    expect(screen.getByTestId('collect')).toBeDisabled()

    fireEvent.change(screen.getByTestId('paid-input'), { target: { value: '2000' } })
    fireEvent.click(screen.getByTestId('collect'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/collect', { student_id: 5, payment_method: 'cash',
      keys: ['9:1:once', '9:2:2026-01', '9:2:2026-02', '9:2:2026-03', '9:3:once'], paid: '2000.00', discount: '100' }))
    expect(await screen.findByTestId('receipt-card')).toHaveTextContent('Balance left')
  })

  it('shows the months apart and remembers the choice', async () => {
    await open()
    fireEvent.click(screen.getByRole('button', { name: 'Apart' }))
    expect(screen.getAllByRole('row').slice(1).map(r => r.getAttribute('data-row'))).toEqual(['previous', 'line', 'line', 'line', 'line'])
    fireEvent.click(screen.getByLabelText('Tuition 2026-02'))
    expect(screen.getByTestId('paid-input')).toHaveValue('500.00')   // "paid" starts as the ticked total
    expect(window.localStorage.getItem('sms.fees.months_view')).toBe('apart')
  })
})
