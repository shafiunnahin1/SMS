import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import ExamFolders from '../pages/admin/exams/ExamFolders'
import ExamGroupDetail from '../pages/admin/exams/ExamGroupDetail'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (path, route, el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter initialEntries={[path]}><Routes><Route path={route} element={el} /><Route path="*" element={<p>moved</p>} /></Routes></MemoryRouter></QueryClientProvider>)
const now = { id: 27, year: '2027', current: true, exam: null }
const ssc = { id: 26, year: '2026', current: false, exam: 'ssc' }
const group = { id: 3, name: 'Weekly', academic_year: 2027, note: null, exams_count: 2, programs: [{ id: 1, name: 'Class 10' }], exams: [
  { id: 8, name: 'W1', program: { id: 1, name: 'Class 10' }, subjects_count: 1, status: 'upcoming', students_year: ssc },
  { id: 9, name: 'W2', program: { id: 1, name: 'Class 10' }, subjects_count: 1, status: 'upcoming', students_year: { id: null } }] }
const row = (id, name, g) => ({ id, name, program: 'Class 10', section: null, group: g, start_date: '2027-01-20', end_date: null, marks: 4, academic_year_id: null, options: [now, ssc] })
const unset = [row(8, 'W1', { id: 3, name: 'Weekly' }), row(9, 'W2', { id: 3, name: 'Weekly' }), row(5, 'Old test', null)]
let first
const serve = (u) => Promise.resolve({ data: u === '/exam-groups' ? { data: [group], old_exams: 0, unset_batches: 3, suggestions: [] }
  : { data: u === '/exam-groups/3' ? group : u === '/exams/batches' ? unset : u === '/exams/batch-options' ? { options: [now, ssc], first } : [{ id: 12, name: 'Math' }] } })

// D397 (2), D398 BRD.2: whose students sit an exam
describe('the batch of an exam', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en'); first = 27
    useAuthStore.setState({ user: { role: 'admin' } }); useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} })
    api.get.mockImplementation(serve)
  })

  it('lists the exams without a batch and sets one exam or a whole group', async () => {
    api.put.mockResolvedValue({ data: {} })
    at('/admin/exams', '/admin/exams', <ExamFolders />)
    fireEvent.click(within(await screen.findByTestId('unset-batches')).getByRole('button'))
    fireEvent.change(await screen.findByLabelText('Whose exam: Old test'), { target: { value: '27' } })
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/exams/batches', { exam_ids: [5], academic_year_id: 27 }))
    const all = screen.getByLabelText('All 2 of this group')
    await waitFor(() => expect(all).toBeEnabled())
    expect(within(all).getByText('SSC examinees (2026)')).toBeInTheDocument()
    fireEvent.change(all, { target: { value: '26' } })
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/exams/batches', { exam_ids: [8, 9], academic_year_id: 26 }))
  })

  it('says why a choice was refused', async () => {
    api.put.mockRejectedValue({ response: { status: 422, data: { message: 'marks would be left out' } } })
    at('/admin/exams', '/admin/exams', <ExamFolders />)
    fireEvent.click(within(await screen.findByTestId('unset-batches')).getByRole('button'))
    fireEvent.change(await screen.findByLabelText('Whose exam: W1'), { target: { value: '27' } })
    expect(await screen.findByRole('alert')).toHaveTextContent('marks would be left out')
  })

  it('a teacher sees the batch of each exam but not the list to change it', async () => {
    useAuthStore.setState({ user: { role: 'teacher' } })
    at('/teacher/exams/groups/3', '/teacher/exams/groups/:id', <ExamGroupDetail />)
    expect(await screen.findByText('SSC examinees (2026)')).toBeInTheDocument()
    expect(screen.getByText('Batch not set')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /Set the batch/ })).toBeNull()
  })

  it('a new exam starts with the group\'s last choice and sends what is chosen', async () => {
    first = 26
    api.post.mockResolvedValue({ data: { data: { id: 10 } } })
    at('/admin/exams/groups/3', '/admin/exams/groups/:id', <ExamGroupDetail />)
    fireEvent.click(await screen.findByRole('button', { name: /New exam/ }))
    const who = await screen.findByLabelText('Whose exam')
    expect(who).toHaveValue('26')
    fireEvent.change(who, { target: { value: '27' } })
    fireEvent.change(screen.getByLabelText('Exam name'), { target: { value: 'W3' } })
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/exams', expect.objectContaining({ name: 'W3', academic_year_id: 27 })))
  })
})
