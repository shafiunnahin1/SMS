import { describe, it, expect, vi } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import StudentProfile from '../pages/admin/students/StudentProfile'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))

const student = { id: 5, student_id: 'S-5', name: 'Fixture', gender: 'male', religion: 'islam', status: 'active', enrollments: [], consents: [] }
const ROWS = [
  { id: 2, label: 'Class 11 — A', roll_no: 3, status: 'active', enrolled_at: '2026-01-01', fee_override: '650.50', monthly_fee: '650.50', monthly_fee_own: true, program: { id: 2 } },
  { id: 1, label: 'Class 10 — A', roll_no: 1, status: 'promoted', enrolled_at: '2025-01-01', left_at: '2025-12-31', fee_override: null, monthly_fee: '500.00', monthly_fee_own: false, program: { id: 1 } },
]

// D324 FEE.3: the profile's enrollments tab lists each class/section with the monthly fee it charged (own or the class amount);
// the edit form changes the own fee, empty = back to the class amount. Synthetic data only.
describe('monthly fee history (D324 FEE.3)', () => {
  it('lists the fee per class and saves a changed own fee', async () => {
    i18n.changeLanguage('en')
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/students/5/enrollments' ? ROWS : u === '/students/5' ? student : [] } }))
    api.put.mockResolvedValue({ data: { data: ROWS[0] } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={['/admin/students/5']}><Routes><Route path="/admin/students/:id" element={<StudentProfile />} /></Routes></MemoryRouter></QueryClientProvider>)
    fireEvent.click(await screen.findByRole('tab', { name: /enrollment/i }))
    const fees = await screen.findAllByTestId('monthly-fee')
    expect(fees[0]).toHaveTextContent('650.50'); expect(fees[0]).toHaveTextContent('own')
    expect(fees[1]).toHaveTextContent('500.00'); expect(fees[1]).toHaveTextContent('class amount')
    fireEvent.click(screen.getAllByRole('button', { name: 'Edit' })[0])
    const dialog = await screen.findByRole('dialog')
    const box = within(dialog).getByLabelText('Monthly fee')
    expect(box).toHaveValue('650.50')
    fireEvent.change(box, { target: { value: '' } })
    fireEvent.click(within(dialog).getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/enrollments/2', expect.objectContaining({ fee_override: null })))
  })
})
