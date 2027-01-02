import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import { useAuthStore } from '../store/authStore'
import ExamGroups from '../pages/admin/exams/ExamGroups'
import ExamGroupDetail from '../pages/admin/exams/ExamGroupDetail'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (path, el, route) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter initialEntries={[path]}><Routes><Route path={route} element={el} /><Route path="*" element={<p>moved</p>} /></Routes></MemoryRouter></QueryClientProvider>)
const group = { id: 3, name: 'সাপ্তাহিক পরীক্ষা', academic_year: 2026, note: null, exams_count: 1, programs: [{ id: 1, name: '১০ম' }],
  exams: [{ id: 9, name: 'Weekly 01', program: { id: 1, name: '১০ম' }, start_date: '2026-11-26', start_time: '10:00', end_time: '11:00', subjects_count: 2, status: 'upcoming' }] }

// D297 EXG.3: exam group -> classes -> each class's exam routine
describe('exam groups (D297)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en'); useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} }) })

  it('lists groups with old exams and creates a group with its classes', async () => {
    useAuthStore.setState({ user: { role: 'admin' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: u === '/exam-groups' ? { data: [group], old_exams: 4, suggestions: ['বার্ষিক পরীক্ষা'] } : { data: [{ id: 1, name: '১০ম' }, { id: 2, name: '৯ম' }] } }))
    api.post.mockResolvedValue({ data: { data: { id: 4 } } })
    at('/admin/exams', <ExamGroups />, '/admin/exams')
    expect(await screen.findByText('সাপ্তাহিক পরীক্ষা')).toBeInTheDocument()
    expect(screen.getByText('Old exams')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: /New exam group/ }))
    fireEvent.change(await screen.findByLabelText('Group name'), { target: { value: 'বার্ষিক পরীক্ষা' } })
    fireEvent.click(await screen.findByLabelText('৯ম'))
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/exam-groups', expect.objectContaining({ name: 'বার্ষিক পরীক্ষা', program_ids: [2] })))
  })

  it('shows a class routine and makes an exam with name, date, time and chosen subjects', async () => {
    useAuthStore.setState({ user: { role: 'admin' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/exam-groups/3' ? group : [{ id: 11, name: 'বাংলা' }, { id: 12, name: 'গণিত' }] } }))
    api.post.mockResolvedValue({ data: { data: { id: 10 } } })
    at('/admin/exams/groups/3', <ExamGroupDetail />, '/admin/exams/groups/:id')
    expect(await screen.findByText('Weekly 01')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: /New exam/ }))
    fireEvent.change(await screen.findByLabelText('Exam name'), { target: { value: 'Weekly 02' } })
    fireEvent.change(screen.getByLabelText('Start'), { target: { value: '10:00' } })
    fireEvent.click(await screen.findByLabelText('গণিত'))
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/exams', expect.objectContaining({ name: 'Weekly 02', program_id: 1, exam_group_id: 3, start_time: '10:00', subject_ids: [12] })))
  })

  it('a teacher edits the group too (D299); the server adds every subject', async () => {
    useAuthStore.setState({ user: { role: 'teacher' } })
    api.get.mockResolvedValue({ data: { data: group } })
    at('/teacher/exams/groups/3', <ExamGroupDetail />, '/teacher/exams/groups/:id')
    expect(await screen.findByText('Weekly 01')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: /Edit group/ })).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: /New exam/ }))
    expect(await screen.findByText(/Every subject of the class is added/)).toBeInTheDocument()
    expect(api.get).not.toHaveBeenCalledWith('/subjects', expect.anything())
  })
})
