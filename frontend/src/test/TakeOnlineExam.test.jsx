import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { render, screen, fireEvent, act } from '@testing-library/react'
import { MemoryRouter, createMemoryRouter, RouterProvider } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import TakeOnlineExam from '../pages/online-quiz/TakeOnlineExam'
import MyOnlineExams from '../pages/online-quiz/MyOnlineExams'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const client = () => new QueryClient({ defaultOptions: { queries: { retry: false } } })
const flush = async (ms = 0) => { await act(async () => { await vi.advanceTimersByTimeAsync(ms) }) }
const iso = (s) => new Date(Date.now() + s * 1000).toISOString()
const info = (o = {}) => ({ id: 5, title: 'Speed quiz', subject: 'Math', start_time: iso(-600), end_time: iso(3600), duration_minutes: 30, state: 'live', attempt: null, camera: false, require_fullscreen: true, score: null, total_marks: 14, ...o })
const page = (n, o = {}) => ({ number: n, of: 2, served_at: iso(0), ends_at: null, locked: false, can_back: false,
  questions: [{ id: 10 + n, question: `Q${n}`, type: n === 1 ? 'mcq' : 'true_false', options: n === 1 ? ['3', '4'] : null, marks: 10, min_marks: 2, time_limit_seconds: 60, answer: null }], ...o })
const started = (o = {}) => ({ attempt_id: 41, pages: 2, questions: 2, deadline: iso(1800), server_time: iso(0), settings: { require_fullscreen: true, no_back: true, auto_advance: false }, page: page(1), ...o })
const open = () => {
  const router = createMemoryRouter([{ path: '/student/quiz/:id', element: <TakeOnlineExam /> }, { path: '/student/quiz', element: <p>list</p> }], { initialEntries: ['/student/quiz/5'] })
  render(<QueryClientProvider client={client()}><RouterProvider router={router} /></QueryClientProvider>)
  return router
}
const post = (map) => api.post.mockImplementation((u, body) => Promise.resolve({ data: { data: typeof map[u.split('/').pop()] === 'function' ? map[u.split('/').pop()](body) : map[u.split('/').pop()] ?? {} } }))

// D247 OQZ.3: start in full screen, pages from the server, answers saved (D237), refused answers locked, leaving full screen blurs the
// page and is reported, automatic page change, the confirm step, the result with the own rank; the student / parent list
describe('sitting an online exam (D247)', () => {
  let confirm
  beforeEach(() => {
    vi.useFakeTimers({ shouldAdvanceTime: true })
    api.get.mockReset(); api.post.mockReset()
    i18n.changeLanguage('en')
    confirm = null
    useUiStore.setState({ addToast: () => {}, openConfirm: (c) => { confirm = c } })
    document.documentElement.requestFullscreen = vi.fn(() => { Object.defineProperty(document, 'fullscreenElement', { value: document.documentElement, configurable: true }); return Promise.resolve() })
    document.exitFullscreen = vi.fn(() => { Object.defineProperty(document, 'fullscreenElement', { value: null, configurable: true }); return Promise.resolve() })
    api.get.mockImplementation((u) => u === '/student/online-exams' ? Promise.resolve({ data: { data: [info()] } }) : Promise.reject({ response: { status: 404 } }))
  })
  afterEach(() => { vi.useRealTimers() })

  it('starts in full screen, saves answers, reports leaving and submits after the confirm step', async () => {
    post({ start: started(), answers: { saved: 1, refused: [] }, events: {}, page: page(2), submit: { visible: true, title: 'Speed quiz', status: 'graded', score: 6, total_marks: 14, percentage: '42.86', rank: 2, of: 40, answers: [] } })
    open()
    fireEvent.click(await screen.findByRole('button', { name: 'Start the exam' }))
    await flush()
    expect(document.documentElement.requestFullscreen).toHaveBeenCalled()
    expect(await screen.findByTestId('exam-question')).toHaveTextContent('Q1')
    expect(document.querySelector('[data-action=prev]')).toBeNull()
    fireEvent.click(document.querySelector('[data-question="11"] input[value="B"]'))
    expect(screen.getByTestId('exam-save')).toHaveAttribute('data-state', 'saving')
    await flush(700)
    expect(api.post).toHaveBeenCalledWith('/online-exams/5/answers', { answers: { 11: 'B' } })
    expect(screen.getByTestId('exam-save')).toHaveAttribute('data-state', 'saved')

    // leaving full screen: blurred and reported
    await act(async () => { await document.exitFullscreen(); document.dispatchEvent(new Event('fullscreenchange')) })
    expect(screen.getByTestId('exam-away')).toBeInTheDocument()
    expect(api.post).toHaveBeenCalledWith('/online-exams/5/events', { type: 'fullscreen_exit' })
    fireEvent.click(screen.getByRole('button', { name: 'Back to the exam' }))
    await act(async () => { document.dispatchEvent(new Event('fullscreenchange')) })
    expect(screen.queryByTestId('exam-away')).toBeNull()

    fireEvent.click(document.querySelector('[data-action=next]'))
    await flush()
    expect(api.post).toHaveBeenCalledWith('/online-exams/5/page', { page: 2 })
    expect(await screen.findByTestId('exam-question')).toHaveTextContent('Q2')
    fireEvent.click(document.querySelector('[data-action=submit]'))
    expect(confirm.description).toMatch(/Unanswered on this page: 1/)
    await act(async () => { await confirm.onConfirm() })
    expect(api.post).toHaveBeenCalledWith('/online-exams/5/submit')
    expect(await screen.findByTestId('result-rank')).toHaveTextContent('Rank: 2 of 40')
    expect(screen.getByTestId('result-score')).toHaveTextContent('6 / 14')
  })

  it('locks refused answers and keeps a failed save to retry', async () => {
    let n = 0
    api.post.mockImplementation((u, body) => {
      if (u.endsWith('/answers')) { n += 1; return n === 1 ? Promise.reject({ response: { status: 500 } }) : Promise.resolve({ data: { data: { saved: 0, refused: [11] } } }) }
      return Promise.resolve({ data: { data: u.endsWith('/start') ? started() : {} } })
    })
    open()
    fireEvent.click(await screen.findByRole('button', { name: 'Start the exam' }))
    fireEvent.click((await screen.findByTestId('exam-question')).querySelector('input[value="A"]'))
    await flush(700)
    expect(screen.getByTestId('exam-save')).toHaveAttribute('data-state', 'failed')
    await flush(5100)
    expect(screen.getByTestId('exam-question')).toHaveTextContent('This question can no longer change.')
    expect(screen.getByTestId('exam-question')).toBeDisabled()
  })

  it('moves on when the page time runs out', async () => {
    api.post.mockImplementation((u) => Promise.resolve({ data: { data: u.endsWith('/start') ? started({ settings: { require_fullscreen: false }, page: page(1, { ends_at: iso(5) }) }) : u.endsWith('/page') ? page(2) : { refused: [] } } }))
    api.get.mockImplementation((u) => u === '/student/online-exams' ? Promise.resolve({ data: { data: [info({ require_fullscreen: false })] } }) : Promise.reject({ response: { status: 404 } }))
    open()
    fireEvent.click(await screen.findByRole('button', { name: 'Start the exam' }))
    expect(await screen.findByTestId('page-timer')).toBeInTheDocument()
    await flush(6000)
    expect(api.post).toHaveBeenCalledWith('/online-exams/5/page', { page: 2 })
  })

  it('a finished attempt shows when the result comes', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/student/online-exams' ? [info({ attempt: 'submitted' })] : { title: 'Speed quiz', status: 'submitted', visible: false, result_at: '2026-12-10T12:00:00+06:00' } } }))
    open()
    expect(await screen.findByTestId('result-later')).toHaveTextContent('2026-12-10 12:00')
  })

  it('lists the exams for the student and a parent', async () => {
    vi.useRealTimers()
    useAuthStore.setState({ user: { id: 3, role: 'parent' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/parent/children' ? [{ id: 9, name: 'Rafi' }] : [info({ camera: true, attempt: 'graded', score: 6, state: 'ended' })] } }))
    render(<QueryClientProvider client={client()}><MemoryRouter><MyOnlineExams /></MemoryRouter></QueryClientProvider>)
    const row = await screen.findByTestId('my-exam')
    expect(row).toHaveTextContent('uses the camera')
    expect(row).toHaveTextContent('6 / 14')
    expect(api.get).toHaveBeenCalledWith('/parent/children/9/online-exams')
    expect(row.querySelector('[data-action=open]')).toBeNull()
  })
})
