import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter, createMemoryRouter, RouterProvider } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import OnlineExams from '../pages/online-quiz/OnlineExams'
import TakeOnlineExam from '../pages/online-quiz/TakeOnlineExam'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const client = () => new QueryClient({ defaultOptions: { queries: { retry: false } } })
const exam = { id: 8, title: 'Watched', program: 'Class 8', subject: 'Math', status: 'published', state: 'ended', start_time: '2026-12-10T10:00:00+06:00', end_time: '2026-12-10T11:00:00+06:00',
  proctor_mode: 'photo', questions_count: 1, attempts_count: 1, total_marks: 5, created_by: 'Rina', created_by_id: 5 }
const attempt = (o = {}) => ({ id: 41, name: 'Rafi', status: 'graded', score: 5, proctor_mode: 'photo', recordings_count: 2, proctor_events: [], cancel_reason: null, answers: [], ...o })
const data = (o) => (u) => u === '/online-exams' ? [exam] : u === '/online-exams/8/questions' ? []
  : u === '/online-exams/8/results' ? { total_marks: 5, sat: 1, students: [{ student_id: 1, name: 'Rafi', attempt_id: 41, status: 'graded', score: 5, rank: 1, exits: 0, to_mark: 0 }] }
  : u === '/exam-attempts/41' ? attempt(o) : u === '/exam-attempts/41/recordings' ? [{ id: 1, kind: 'photo', sequence: 1, url: 'https://x.test/1.jpg' }, { id: 2, kind: 'photo', sequence: 2, url: 'https://x.test/2.jpg' }] : []
const openAttempt = async () => {
  render(<QueryClientProvider client={client()}><MemoryRouter><OnlineExams /></MemoryRouter></QueryClientProvider>)
  fireEvent.click((await screen.findByTestId('exam')).querySelector('[data-action=results]'))
  fireEvent.click((await screen.findByTestId('results')).querySelector('[data-attempt="41"]'))
  return screen.findByTestId('attempt')
}

// D247 OQZ.4: the examiner sees the recordings (on request) and cancels with a reason; only the admin restores; a camera exam does not
// start without the camera
describe('online exam proctoring (D247)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put', 'patch', 'delete']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {}, openConfirm: (c) => c.onConfirm() })
    for (const f of ['post', 'patch']) api[f].mockResolvedValue({ data: { data: {}, message: 'ok' } })
  })

  it('the examiner views recordings and cancels with a reason', async () => {
    useAuthStore.setState({ user: { id: 5, role: 'teacher' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: data()(u) } }))
    const att = await openAttempt()
    await waitFor(() => expect(att.querySelector('[data-action=recordings]')).not.toBeNull())
    expect(api.get).not.toHaveBeenCalledWith('/exam-attempts/41/recordings')
    fireEvent.click(att.querySelector('[data-action=recordings]'))
    await waitFor(() => expect(att.querySelectorAll('img')).toHaveLength(2))
    const button = att.querySelector('[data-action=cancel-attempt]')
    expect(button).toBeDisabled()
    fireEvent.change(att.querySelector('[name=reason]'), { target: { value: 'Phone seen' } })
    fireEvent.click(button)
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/exam-attempts/41/cancel', { reason: 'Phone seen' }))
    expect(att.querySelector('[data-action=restore]')).toBeNull()
  })

  it('another teacher sees neither; the admin restores a cancelled attempt', async () => {
    useAuthStore.setState({ user: { id: 9, role: 'teacher' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: data()(u) } }))
    let att = await openAttempt()
    await waitFor(() => expect(att).toHaveTextContent('Rafi'))
    expect(att.querySelector('[data-testid=recordings]')).toBeNull()
    expect(att.querySelector('[data-testid=cancel-box]')).toBeNull()
    document.body.innerHTML = ''
    useAuthStore.setState({ user: { id: 1, role: 'admin' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: data({ status: 'cancelled', cancel_reason: 'Phone seen', score: 0 })(u) } }))
    att = await openAttempt()
    expect(await screen.findByTestId('cancelled-note')).toHaveTextContent('Phone seen')
    fireEvent.click(att.querySelector('[data-action=restore]'))
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/exam-attempts/41/restore'))
  })

  it('a camera exam does not start without the camera', async () => {
    useAuthStore.setState({ user: { id: 3, role: 'student' } })
    const toasts = []
    useUiStore.setState({ addToast: (m) => toasts.push(m) })
    Object.defineProperty(navigator, 'mediaDevices', { value: { getUserMedia: vi.fn(() => Promise.reject(new Error('denied'))) }, configurable: true })
    api.get.mockImplementation((u) => u === '/student/online-exams'
      ? Promise.resolve({ data: { data: [{ id: 5, title: 'Watched', start_time: '2026-12-10T10:00:00+06:00', end_time: '2026-12-10T11:00:00+06:00', duration_minutes: 30, state: 'live', camera: true, require_fullscreen: false }] } })
      : Promise.reject({ response: { status: 404 } }))
    const router = createMemoryRouter([{ path: '/student/quiz/:id', element: <TakeOnlineExam /> }], { initialEntries: ['/student/quiz/5'] })
    render(<QueryClientProvider client={client()}><RouterProvider router={router} /></QueryClientProvider>)
    fireEvent.click(await screen.findByRole('button', { name: 'Start the exam' }))
    await waitFor(() => expect(toasts).toContain('This exam needs the camera; allow the camera and start again.'))
    expect(api.post).not.toHaveBeenCalled()
  })
})
