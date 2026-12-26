import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import ExamGroups from '../pages/admin/exams/ExamGroups'
import ExamGroupDetail from '../pages/admin/exams/ExamGroupDetail'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (path, el, route) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter initialEntries={[path]}><Routes><Route path={route} element={el} /></Routes></MemoryRouter></QueryClientProvider>)
const group = { id: 3, name: 'Class tests', academic_year: 2026, kind: 'continuous', note: null, exams_count: 1, programs: [{ id: 1, name: 'Ten' }, { id: 2, name: 'Nine' }],
  exams: [{ id: 9, name: 'Test 01', program: { id: 1, name: 'Ten' }, subjects_count: 2, status: 'upcoming' }] }

// D341 EXF.3: the group kind (main / continuous assessment) and removing a class from a group with its exams after a warning
describe('exam group kind (D341 EXF.3)', () => {
  let cfg
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en'); useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} })
    useAuthStore.setState({ user: { role: 'admin' } })
    useUiStore.setState({ openConfirm: (c) => { cfg = c } })
  })

  it('shows the kind and sends the chosen kind', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: u === '/exam-groups' ? { data: [group], old_exams: 0, suggestions: [] } : { data: [{ id: 1, name: 'Ten' }] } }))
    api.post.mockResolvedValue({ data: { data: { id: 4 } } })
    at('/admin/exams', <ExamGroups />, '/admin/exams')
    expect(await screen.findByText(/Continuous assessment/)).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: /New exam group/ }))
    fireEvent.change(await screen.findByLabelText('Group name'), { target: { value: 'Annual' } })
    expect(screen.getByLabelText('Kind')).toHaveValue('main')
    fireEvent.change(screen.getByLabelText('Kind'), { target: { value: 'continuous' } })
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/exam-groups', expect.objectContaining({ name: 'Annual', kind: 'continuous' })))
  })

  it('removes a class with its exams after a warning naming the marks', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/exam-groups/3' ? group : [{ subject_id: 1, progress: { entered: 7, total: 20 } }] } }))
    api.delete.mockResolvedValue({ data: {} }); api.put.mockResolvedValue({ data: { data: group } })
    const { container } = at('/admin/exams/groups/3', <ExamGroupDetail />, '/admin/exams/groups/:id')
    expect(await screen.findByTestId('group-kind-label')).toHaveTextContent('Continuous assessment')
    fireEvent.click(container.querySelector('[data-program="1"] [data-action="remove-class"]'))
    await waitFor(() => expect(cfg).toBeTruthy())
    expect(cfg.description).toContain('1 exams')
    expect(cfg.description).toContain('7 students have marks')
    await cfg.onConfirm()
    expect(api.delete).toHaveBeenCalledWith('/exams/9', { params: { confirm: 1 } })
    expect(api.put).toHaveBeenCalledWith('/exam-groups/3', expect.objectContaining({ kind: 'continuous', program_ids: [2] }))
  })
})
