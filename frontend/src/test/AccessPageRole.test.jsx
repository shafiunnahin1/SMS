import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import ExamFolders from '../pages/admin/exams/ExamFolders'
import ExamGroupDetail from '../pages/admin/exams/ExamGroupDetail'
import ExamDetail from '../pages/admin/exams/ExamDetail'
import HomeworkTeacher from '../pages/homework/HomeworkTeacher'
import OnlineClasses from '../pages/online-class/OnlineClasses'
import Meetings from '../pages/meeting/Meetings'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (path, el, route = path, next = null) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter initialEntries={[path]}><Routes><Route path={route} element={el} />{next && <Route path={next} element={<p>arrived</p>} />}
    <Route path="*" element={<p>somewhere else</p>} /></Routes></MemoryRouter></QueryClientProvider>)
const serve = (map) => api.get.mockImplementation((u) => Promise.resolve({ data: map[u] ?? { data: [] } }))
const program = { id: 1, name: 'Class 10' }
const group = { id: 3, name: 'Term 1', academic_year: 2026, exams_count: 1, programs: [program], exams: [{ id: 9, name: 'Weekly 01', program, subjects_count: 1, status: 'upcoming' }] }

// D353 (3) ONEP.1: a ticked page is the admin's page. The server handles a ticked teacher's requests inside /admin as the admin's, so
// the page there keeps to the admin's addresses and gives the admin's form (it asks which teacher)
describe('a ticked teacher on an admin page (D353 ONEP.1)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put', 'patch', 'delete']) api[f].mockReset()
    api.post.mockResolvedValue({ data: { data: {} } })
    i18n.changeLanguage('en')
    useInstitutionStore.setState({ modules: [], roles: ['admin', 'teacher'], settings: {} })
    useUiStore.setState({ addToast: () => {}, openConfirm: (c) => c.onConfirm() })
    useAuthStore.setState({ user: { role: 'teacher', admin_pages: ['exams', 'homework', 'online-class', 'meetings'] }, role: 'teacher' })
  })

  it('opens an exam group from the exams page', async () => {
    serve({ '/exam-groups': { data: [group], old_exams: 0, suggestions: [] } })
    at('/admin/exams?year=2026', <ExamFolders />, '/admin/exams', '/admin/exams/groups/3')
    fireEvent.click((await screen.findByText('Term 1')).closest('button'))
    expect(await screen.findByText('arrived')).toBeInTheDocument()
  })

  it('goes from the group to the exam and to a mark sheet at the admin address', async () => {
    serve({ '/exam-groups/3': { data: group } })
    const first = at('/admin/exams/groups/3', <ExamGroupDetail />, '/admin/exams/groups/:id')
    expect((await screen.findByText('Weekly 01')).closest('a')).toHaveAttribute('href', '/admin/exams/9')
    first.unmount()

    serve({ '/exams/9': { data: { id: 9, name: 'Weekly 01', academic_year: 2026, status: 'upcoming', program, group: { id: 3, name: 'Term 1' } } },
      '/exams/9/subjects': { data: [{ subject_id: 11, name: 'Bangla', full_marks: 100, pass_marks: 33, departments: [], progress: { entered: 0, total: 2 } }] } })
    const { container } = at('/admin/exams/9', <ExamDetail />, '/admin/exams/:id', '/admin/exams/9/entry/11')
    const subject = await waitFor(() => { const b = container.querySelector('[data-action="open-subject"]'); expect(b).not.toBeNull(); return b })
    expect(screen.getByText('Term 1').closest('a')).toHaveAttribute('href', '/admin/exams/groups/3')
    fireEvent.click(subject)
    expect(await screen.findByText('arrived')).toBeInTheDocument()
  })

  it('gives homework with the teacher named', async () => {
    serve({ '/homework/options': { data: { subjects: [{ id: 3, name: 'Bangla', program, batch_ids: null }], batches: [], teachers: [{ id: 9, name: 'Rahim' }] } } })
    at('/admin/homework', <HomeworkTeacher />)
    fireEvent.click(await screen.findByText('New homework'))
    const form = screen.getByTestId('hw-form')
    await waitFor(() => expect(form.querySelector('[name=teacher_id] option[value="9"]')).not.toBeNull())
    fireEvent.change(form.querySelector('[name=subject_id]'), { target: { value: '3' } })
    fireEvent.change(form.querySelector('[name=title]'), { target: { value: 'Essay' } })
    expect(form.querySelector('[data-action=save]')).toBeDisabled()                          // not before the teacher is chosen
    fireEvent.change(form.querySelector('[name=teacher_id]'), { target: { value: '9' } })
    fireEvent.click(form.querySelector('[data-action=save]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/homework', expect.any(FormData)))
    expect(api.post.mock.calls[0][1].get('teacher_id')).toBe('9')
  })

  it('schedules an online class with the teacher named', async () => {
    serve({ '/online-classes/options': { data: { programs: [program], batches: [], subjects: [], teachers: [{ id: 9, name: 'Rahim' }] } } })
    at('/admin/online-class', <OnlineClasses />)
    const form = await screen.findByTestId('class-form')
    await waitFor(() => expect(form.querySelector('[name=teacher_id] option[value="9"]')).not.toBeNull())
    for (const [k, v] of Object.entries({ title: 'Geometry', program_id: '1', teacher_id: '9', date: '2099-01-10', time: '17:30', meeting_link: 'https://meet.google.com/xyz' })) {
      fireEvent.change(form.querySelector(`[name=${k}]`), { target: { value: v } })
    }
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/online-classes', expect.objectContaining({ title: 'Geometry', program_id: 1, teacher_id: 9 })))
  })

  it('asks for a meeting with the teacher named', async () => {
    serve({ '/teachers': { data: [{ id: 9, name: 'Rahim' }] } })
    at('/admin/meetings', <Meetings />)
    const form = await screen.findByTestId('meeting-form')
    await waitFor(() => expect(form.querySelector('[name=teacher_id] option[value="9"]')).not.toBeNull())
    for (const [k, v] of Object.entries({ student_code: '2501010001', teacher_id: '9', subject: 'Homework', proposed_date: '2099-02-01', proposed_time: '16:00' })) {
      fireEvent.change(form.querySelector(`[name=${k}]`), { target: { value: v } })
    }
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/meetings', expect.objectContaining({ student_code: '2501010001', teacher_id: 9 })))
  })
})
