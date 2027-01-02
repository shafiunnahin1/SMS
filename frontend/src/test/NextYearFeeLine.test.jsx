import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import FeeCollect from '../pages/admin/fees/FeeCollect'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn() }, bindAuthStore: () => {} }))

const DUES = { total: '1200.00', batches: {}, lines: [
  { key: 'y3:1:once', fee_category_id: 1, category: 'Admission fee', batch_id: null, enrollment_id: null, academic_year: '2027', period: 'once', gross: '1200.00', discount: '0.00', amount: '1200.00' }] }

// D305 FCS.2: the admission fee of a place in the coming year shows at the normal counter, marked with that year
describe('coming-year admission fee at the counter (D305)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post']) api[f].mockReset()
    i18n.changeLanguage('en')
    useInstitutionStore.setState({ modules: ['fees', 'students'] })
    useAuthStore.setState({ user: { role: 'accountant' } })
  })

  it('shows and collects the line', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/students' ? [{ id: 5, name: 'Rahim', student_id: 'C-1' }] : DUES } }))
    api.post.mockResolvedValue({ data: { data: { id: 9, receipt_no: 'R-1', total: '1200.00', lines: [] } } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><FeeCollect /></MemoryRouter></QueryClientProvider>)
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'C-1' } })
    fireEvent.click(await screen.findByRole('button', { name: /Rahim/ }))
    expect(await screen.findByText('Admission for 2027')).toBeInTheDocument()
    fireEvent.click(screen.getByLabelText('Admission fee once'))
    fireEvent.click(screen.getByTestId('collect'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/collect', expect.objectContaining({ student_id: 5, keys: ['y3:1:once'] })))   // D324 FEE.2: ticked dues by key
  })
})
