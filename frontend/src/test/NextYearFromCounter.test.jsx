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

const DUES = { total: '0.00', batches: {}, lines: [] }
const preview = (programId) => ({ academic_year: { id: 2, name: '2027' }, reason: null, current_program_id: 6, program_id: programId, group_id: null,
  programs: [{ id: 6, name: 'Six', has_groups: false }, { id: 7, name: 'Seven', has_groups: false }], groups: [],
  lines: [{ key: `new:1:2027`, fee_category_id: 1, category: `Session fee ${programId}`, batch_id: null, enrollment_id: null, academic_year: '2027', period: '2027', frequency: 'yearly', gross: '1000.00', discount: '0.00', amount: '1000.00' }] })

function mount() {
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><FeeCollect /></MemoryRouter></QueryClientProvider>)
}

// D347 YE.1: next-year admission on the fee counter - the next class is picked, it can be changed, and the receipt carries next_year
describe('next-year admission from the fee counter (D347)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post']) api[f].mockReset()
    i18n.changeLanguage('en')
    useInstitutionStore.setState({ modules: ['fees', 'students'] })
    useAuthStore.setState({ user: { role: 'accountant' } })
    api.get.mockImplementation((u, cfg) => Promise.resolve({ data: { data: u === '/students' ? [{ id: 5, name: 'Rahim', student_id: 'C-1' }]
      : u === '/fees/next-year-preview' ? preview(cfg?.params?.program_id ?? 7) : DUES } }))
    api.post.mockResolvedValue({ data: { data: { id: 9, receipt_no: 'R-1', total: '300.00', lines: [] } } })
  })

  it('pre-picks the next class and sends next_year with the new line', async () => {
    mount()
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'C-1' } })
    fireEvent.click(await screen.findByRole('button', { name: /Rahim/ }))
    fireEvent.click(await screen.findByTestId('next-year-on'))
    expect(screen.getByTestId('next-year-class')).toHaveValue('7')
    fireEvent.click(await screen.findByLabelText('Session fee 7 2027'))
    fireEvent.change(screen.getByTestId('paid-input'), { target: { value: '300' } })
    fireEvent.click(screen.getByTestId('collect'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/collect', expect.objectContaining({ keys: ['new:1:2027'], paid: '300.00', next_year: { program_id: 7 } })))
  })

  it('lets the class be changed (the same class again)', async () => {
    mount()
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'C-1' } })
    fireEvent.click(await screen.findByRole('button', { name: /Rahim/ }))
    fireEvent.click(await screen.findByTestId('next-year-on'))
    fireEvent.change(screen.getByTestId('next-year-class'), { target: { value: '6' } })
    fireEvent.click(await screen.findByLabelText('Session fee 6 2027'))
    fireEvent.click(screen.getByTestId('collect'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/collect', expect.objectContaining({ next_year: { program_id: 6 } })))
  })
})
