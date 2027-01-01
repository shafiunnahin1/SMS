import { beforeEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import ExamDetail from '../pages/admin/exams/ExamDetail'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))

// owner, 2027-01-01: the marks tab of an exam without subjects says what to do, not "try again"
describe('the marks tab of an exam without subjects', () => {
  beforeEach(() => {
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: { role: 'admin' }, role: 'admin' })
    useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} })
  })

  it('asks for a subject first and never asks the server for marks', async () => {
    const exam = { id: 9, name: 'Weekly 01', program: { id: 1, name: 'Class 10' }, status: 'upcoming', exam_type: 'class_test', academic_year: 2026 }
    api.get.mockImplementation(u => Promise.resolve({ data: { data: u === '/exams/9' ? exam : [] } }))
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={['/admin/exams/9']}>
      <Routes><Route path="/admin/exams/:id" element={<ExamDetail />} /></Routes></MemoryRouter></QueryClientProvider>)
    fireEvent.click(await screen.findByRole('tab', { name: 'Marks' }))
    const box = await screen.findByTestId('marks-no-subjects')
    expect(box).toHaveTextContent('Add a subject first')
    expect(api.get.mock.calls.map(c => c[0])).not.toContain('/results')
    fireEvent.click(box.querySelector('button'))
    expect(await screen.findByText(/has no subjects/)).toBeInTheDocument()
  })
})
