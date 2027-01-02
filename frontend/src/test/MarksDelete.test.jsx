import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import MarksEntry from '../pages/exams/MarksEntry'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const sheet = (status) => ({ exam: { name: 'Half yearly', status }, subject: { name: 'Bangla', full_marks: 100, pass_marks: 33, components: null }, submission: { status: 'draft' },
  rows: [{ student_id: 1, name: 'Student A', code: 'S-1', result: { id: 11, marks_obtained: '50', grade: 'B' } }, { student_id: 2, name: 'Student B', code: 'S-2', result: null }] })
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter initialEntries={['/admin/exams/3/entry/7']}><Routes><Route path="/admin/exams/:examId/entry/:subjectId" element={<MarksEntry />} /></Routes></MemoryRouter></QueryClientProvider>)

// D340 DEL.1: the mark sheet deletes one mark and all marks of the subject after a confirmation
describe('marks delete (D340 DEL.1)', () => {
  let cfg
  beforeEach(() => {
    i18n.changeLanguage('en'); api.get.mockReset(); api.delete.mockReset(); api.delete.mockResolvedValue({ data: { data: { deleted: 1 } } })
    useUiStore.setState({ openConfirm: (c) => { cfg = c } })
    useAuthStore.setState({ role: 'teacher' })
  })

  it('deletes one saved mark and all marks with confirm', async () => {
    api.get.mockResolvedValue({ data: { data: sheet('draft') } })
    const { container } = at()
    await screen.findByText('Student A')
    expect(container.querySelectorAll('[data-action="delete-mark"]')).toHaveLength(1)
    fireEvent.click(container.querySelector('[data-action="delete-mark"]'))
    await cfg.onConfirm()
    expect(api.delete).toHaveBeenCalledWith('/results/11')
    fireEvent.click(container.querySelector('[data-action="delete-all-marks"]'))
    expect(cfg.title).toContain('1 students')
    await cfg.onConfirm()
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/exams/3/subjects/7/marks', { params: { confirm: 1 } }))
  })

  it('a published exam: a teacher sees no delete buttons', async () => {
    api.get.mockResolvedValue({ data: { data: sheet('published') } })
    const { container } = at()
    await screen.findByText('Student A')
    expect(container.querySelector('[data-action="delete-mark"]')).toBeNull()
    expect(container.querySelector('[data-action="delete-all-marks"]')).toBeNull()
  })
})
