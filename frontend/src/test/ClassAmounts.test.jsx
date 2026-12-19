import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import ClassAmounts from '../features/fees/ClassAmounts'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))

// D304 FCS.1: one amount for several ticked classes
describe('fee amount per class (D304)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en') })

  it('ticks classes and sets one amount', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? [{ id: 7, name: '2026' }]
      : { academic_year_id: 0, classes: [{ program_id: 1, name: 'Six', amount: null }, { program_id: 2, name: 'Seven', amount: '1500.00' }, { program_id: 3, name: 'Eight', amount: null }] } } }))
    api.put.mockResolvedValue({ data: { data: {} } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><ClassAmounts category={{ id: 4, name: 'Admission', amount: '0.00' }} /></QueryClientProvider>)
    fireEvent.click(await screen.findByText('Six'))
    fireEvent.click(screen.getByText('Eight'))
    fireEvent.change(screen.getByLabelText('Amount for the 2 ticked (BDT)'), { target: { value: '1200' } })
    fireEvent.click(screen.getByRole('button', { name: 'Set amount' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/fees/categories/4/class-amounts', { academic_year_id: 0, program_ids: [1, 3], amount: '1200' }))
  })
})

// D324 FEE.1: an amount for boys or girls only; the separate amounts show under the everyone amount
describe('fee amount per class for boys and girls (D324)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en') })

  it('shows the boys and girls amounts and sets a girls-only amount', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? []
      : { academic_year_id: 0, classes: [{ program_id: 1, name: 'Six', amount: '2000.00', amount_male: null, amount_female: '1800.00' }, { program_id: 2, name: 'Seven', amount: '2000.00', amount_male: null, amount_female: null }] } } }))
    api.put.mockResolvedValue({ data: { data: {} } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><ClassAmounts category={{ id: 4, name: 'Session', amount: '0.00' }} /></QueryClientProvider>)
    await screen.findByText('Six')
    const rows = screen.getAllByTestId('class-amount')
    expect(rows[0].querySelector('[data-gender="female"]').textContent).toContain('Girls')
    expect(rows[0].querySelector('[data-gender="male"]')).toBeNull()
    expect(rows[1].querySelector('[data-gender]')).toBeNull()
    fireEvent.click(screen.getByText('Seven'))
    fireEvent.change(screen.getByTestId('amount-gender'), { target: { value: 'female' } })
    fireEvent.change(screen.getByLabelText('Amount for the 1 ticked (BDT)'), { target: { value: '1700' } })
    fireEvent.click(screen.getByRole('button', { name: 'Set amount' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/fees/categories/4/class-amounts', { academic_year_id: 0, program_ids: [2], amount: '1700', gender: 'female' }))
  })
})
