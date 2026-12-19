import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import { useStaffDepartmentStore } from '../store/staffDepartmentStore'
import OnlineExams from '../pages/online-quiz/OnlineExams'
import OnlineQuizFees from '../pages/super/OnlineQuizFees'
import { StaffOnlineExams } from '../pages/staff/StaffCampus'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (path, el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[path]}>{el}</MemoryRouter></QueryClientProvider>)
const draft = { id: 7, title: 'Speed quiz', program: 'Class 8', batch: 'A', subject: 'Math', status: 'draft', state: 'draft', start_time: '2026-12-10T10:00:00+06:00', end_time: '2026-12-10T12:00:00+06:00',
  timed_scoring: true, auto_advance: false, proctor_mode: 'video', questions_count: 1, attempts_count: 0, total_marks: 0, charged_amount: null }
const live = { ...draft, id: 8, title: 'Essay', status: 'published', state: 'ended', timed_scoring: false, proctor_mode: 'none', attempts_count: 2, total_marks: 10 }
const plain = { ...draft, id: 9, title: 'Plain', timed_scoring: false, proctor_mode: 'none', questions_count: 0 }
const q1 = { id: 31, question: '2+2', type: 'mcq', options: ['3', '4'], correct_answer: 'B', marks: 10, min_marks: 2, time_limit_seconds: 60, explanation: null }
const data = (u) => u === '/online-exams' ? [draft, live, plain] : u === '/online-exams/options' ? { programs: [{ id: 1, name: 'Class 8' }], batches: [{ id: 2, name: 'A', program_id: 1 }], subjects: [{ id: 3, name: 'Math', program_id: 1 }] }
  : u === '/online-exams/7/questions' ? [q1] : u === '/online-exams/8/questions' || u === '/online-exams/9/questions' ? []
  : u === '/online-exams/8/results' ? { total_marks: 10, sat: 2, students: [{ student_id: 1, name: 'Rafi', attempt_id: 41, status: 'submitted', score: 2, percentage: '20.00', rank: 2, exits: 3, to_mark: 1 }, { student_id: 2, name: 'Mitu', attempt_id: 42, status: 'graded', score: 8, rank: 1, exits: 0, to_mark: 0 }] }
  : u === '/exam-attempts/41' ? { id: 41, name: 'Rafi', status: 'submitted', score: 2, proctor_events: [{ type: 'fullscreen_exit', at: '2026-12-10T10:05:00+06:00' }], answers: [{ id: 51, question: 'Write about rain', type: 'short_answer', correct_answer: 'free', marks: 8, answer: 'Rain is water.', got: 0, marked: false }] }
  : u === '/super/online-quiz-fees' ? { photo: '50.00', video: '100.00' } : []

// D247 OQZ.2: the examiner's list, add form with toggles, timed questions (lowest marks and time), publishing with the camera fee
// warning, bulk preview, results with ranks / exits and marking a short answer; read-only staff; the Super Admin fees
describe('online exam screens (D247)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put', 'patch', 'delete']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {}, openConfirm: (c) => c.onConfirm() })
    useStaffDepartmentStore.getState().clear()
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: data(u) } }))
    for (const f of ['post', 'put', 'patch', 'delete']) api[f].mockResolvedValue({ data: { data: { id: 9, questions: [{ question: 'Capital?', type: 'mcq', correct_answer: 'A' }, { question: 'Why?', type: null, correct_answer: null }], ready: 1 }, message: 'ok' } })
    useAuthStore.setState({ user: { id: 1, role: 'admin' } })
  })

  it('creates an exam, adds a timed question and publishes with the fee warning', async () => {
    let confirm
    useUiStore.setState({ openConfirm: (c) => { confirm = c; c.onConfirm() } })
    at('/admin/quiz', <OnlineExams />)
    const rows = await screen.findAllByTestId('exam')
    expect(rows[0]).toHaveTextContent('Camera: video')
    fireEvent.click(rows[0].querySelector('[data-action=publish]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/online-exams/7/publish'))
    expect(confirm.description).toMatch(/wallet/)
    expect(rows[1].querySelector('[data-action=publish]')).toBeNull()

    fireEvent.click(screen.getByRole('tab', { name: 'New / edit' }))
    const form = await screen.findByTestId('exam-form')
    await waitFor(() => expect(form.querySelector('[name=program_id] option[value="1"]')).not.toBeNull())
    fireEvent.change(form.querySelector('[name=title]'), { target: { value: 'Quiz 2' } })
    fireEvent.change(form.querySelector('[name=program_id]'), { target: { value: '1' } })
    fireEvent.change(form.querySelector('[name=subject_id]'), { target: { value: '3' } })
    fireEvent.click(form.querySelector('[name=timed_scoring]'))
    fireEvent.change(form.querySelector('[name=questions_per_page]'), { target: { value: '1' } })
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/online-exams', expect.objectContaining({ title: 'Quiz 2', program_id: '1', subject_id: '3', timed_scoring: true, questions_per_page: '1', batch_id: null })))
  })

  it('timed questions ask for lowest marks and a time; no bulk paste', async () => {
    at('/admin/quiz', <OnlineExams />)
    fireEvent.click((await screen.findAllByTestId('exam'))[0].querySelector('[data-action=questions]'))
    expect(await screen.findByTestId('question')).toHaveTextContent('2–10 marks')
    const form = screen.getByTestId('question-form')
    expect(form.querySelector('[name=type] option[value=short_answer]')).toBeNull()
    expect(screen.queryByTestId('bulk')).toBeNull()
    fireEvent.change(form.querySelector('[name=question]'), { target: { value: 'Sky?' } })
    fireEvent.change(form.querySelector('[name=type]'), { target: { value: 'true_false' } })
    fireEvent.change(form.querySelector('[name=marks]'), { target: { value: '4' } })
    fireEvent.change(form.querySelector('[name=min_marks]'), { target: { value: '1' } })
    fireEvent.change(form.querySelector('[name=time_limit_seconds]'), { target: { value: '30' } })
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/online-exams/7/questions', expect.objectContaining({ type: 'true_false', correct_answer: 'true', marks: '4', min_marks: '1', time_limit_seconds: '30', options: null })))
  })

  it('results with ranks, exits and marking a short answer', async () => {
    at('/admin/quiz', <OnlineExams />)
    fireEvent.click((await screen.findAllByTestId('exam'))[1].querySelector('[data-action=results]'))
    const table = await screen.findByTestId('results')
    expect(table).toHaveTextContent('1 to mark')
    fireEvent.click(table.querySelector('[data-attempt="41"]'))
    const att = await screen.findByTestId('attempt')
    await waitFor(() => expect(att).toHaveTextContent('left the screen/page 1 times'))
    fireEvent.change(att.querySelector('[name=mark_51]'), { target: { value: '6' } })
    fireEvent.click(att.querySelector('[data-action=grade]'))
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/exam-attempts/41/grade', { marks: { 51: '6' } }))
  })

  it('bulk paste: preview, then add the complete ones', async () => {
    at('/admin/quiz', <OnlineExams />)
    fireEvent.click((await screen.findAllByTestId('exam'))[2].querySelector('[data-action=questions]'))
    const bulk = await screen.findByTestId('bulk')
    fireEvent.change(bulk.querySelector('[name=bulk]'), { target: { value: '1. Capital?\nA. Dhaka\nAnswer: A\n2. Why?' } })
    fireEvent.click(bulk.querySelector('[data-action=preview]'))
    expect(await screen.findByTestId('bulk-preview')).toHaveTextContent('incomplete')
    fireEvent.click(bulk.querySelector('[data-action=add-bulk]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/online-exams/9/questions/bulk', expect.objectContaining({ save: true, marks: '1' })))
  })

  it('read-only staff change nothing', async () => {
    useAuthStore.setState({ user: { id: 60, role: 'institution_staff' } })
    useStaffDepartmentStore.getState().select({ id: 2, name: 'Office' }, ['staff.online_quiz.read'])
    at('/staff/quiz', <StaffOnlineExams />)
    const rows = await screen.findAllByTestId('exam')
    expect(rows[0].querySelector('[data-action=publish]')).toBeNull()
    expect(screen.queryByRole('tab', { name: 'New / edit' })).toBeNull()
  })

  it('the Super Admin sets the camera fees', async () => {
    useAuthStore.setState({ user: { id: 2, role: 'super_admin' } })
    at('/super-admin/online-quiz-fees', <OnlineQuizFees />)
    const photo = await screen.findByLabelText('Photos (Tk)')
    expect(photo).toHaveValue('50.00')
    fireEvent.change(photo, { target: { value: '40' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/super/online-quiz-fees', { photo: '40', video: '100.00' }))
  })
})
