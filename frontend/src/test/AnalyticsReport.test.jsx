import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import Analytics from '../pages/analytics/Analytics'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const att = { present: 1, late: 0, absent: 0, leave: 0, rate: 100, series: [] }
const student = { student: { id: 11, name: 'Rafi', student_id: 'S-1', batch: 'A' }, period: { type: 'month', from: '2026-03-01', to: '2026-03-31', label: '2026-03', previous: null }, attendance: att,
  results: { exams: [], subjects: [], weak_subjects: [], avg_percentage: null } }
const fees = { period: { type: 'year', from: '2026-01-01', to: '2026-12-31', label: '2026', previous: { from: '2025-01-01', to: '2025-12-31', label: '2025' } },
  fees: { collected: '500.00', due: '0.00', students_with_due: 0, series: [] }, previous: { collected: '300.00' } }

// D248 ANL.3: the PDF report button asks for the same period as the page
describe('analytics PDF report (D248 ANL.3)', () => {
  beforeEach(() => {
    api.get.mockReset()
    i18n.changeLanguage('en')
    globalThis.URL.createObjectURL = vi.fn(() => 'blob:x')
    globalThis.URL.revokeObjectURL = vi.fn()
  })

  it('a student downloads their monthly report', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: u.endsWith('.pdf') ? new Blob(['%PDF']) : { data: student } }))
    wrap(<Analytics mode="student" />)
    await screen.findByTestId('anl-student')
    fireEvent.click(screen.getByTestId('anl-pdf').querySelector('button'))
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/student/analytics.pdf', { params: { period: 'month', month: expect.stringMatching(/^\d{4}-\d{2}$/) }, responseType: 'blob' }))
  })

  it('the accountant downloads the yearly fee report', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: u.endsWith('.pdf') ? new Blob(['%PDF']) : { data: fees } }))
    wrap(<Analytics mode="accountant" />)
    fireEvent.click(screen.getByTestId('anl-period').querySelector('[data-period=year]'))
    expect(await screen.findByTestId('anl-prev-collected')).toHaveTextContent('Previous year: 300.00')
    fireEvent.click(screen.getByTestId('anl-pdf').querySelector('button'))
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/analytics/institution.pdf', { params: { period: 'year' }, responseType: 'blob' }))
    expect(screen.getByTestId('anl-pdf')).toHaveTextContent('PDF report')
  })
})
