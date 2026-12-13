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
