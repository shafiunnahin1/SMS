import { describe, it, expect, vi, afterEach, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { targetOf } from '../features/notifications/target'
import QbStudy from '../pages/student/QbStudy'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const row = (id, over) => ({ id, qb_subject_id: 1, qb_question_type_id: 1, question_text: `Q${id}`, marks: '1.00', difficulty: 2, unlocked: false, options: [], creative_parts: [], items: [], stimuli: [], media: [], sources: [], class_level_ids: [], price: '0.50', read: false, list_ids: [], ...over })
const tree = { class_levels: [], my_class_level_id: null, subjects: [{ id: 1, code: 'M', name_bn: 'গণিত', name_en: 'Maths', class_level_ids: [], chapters: [] }] }
const lists = [{ id: 7, name: null, is_favourite: true, total: 3, read: 1 }, { id: 8, name: 'পরীক্ষা', is_favourite: false, total: 0, read: 0 }]
let rows
const show = async (address = '/student/question-bank') => {
  api.get.mockImplementation((url) => Promise.resolve({ data: url === '/student/qb/curriculum' ? { data: tree } : url === '/student/qb/lists' ? { data: lists }
    : url === '/student/qb/questions' ? { data: rows, meta: { current_page: 1, last_page: 1, total: rows.length, per_page: 20 } } : { data: url.endsWith('validity') ? null : [] } }))
  const { container } = render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[address]}><QbStudy /></MemoryRouter></QueryClientProvider>)
  await screen.findByTestId('qb-lists')
  return (s) => container.querySelector(s) ?? document.querySelector(s)
}

// D387 QBL.1: own lists and read marks in the student's question bank
describe('the student keeps questions in lists and marks them read', () => {
  beforeEach(() => { rows = [row(1), row(2, { read: true, list_ids: [7] })]; for (const m of ['post', 'put', 'delete']) api[m].mockResolvedValue({ data: { data: null } }) })
  afterEach(() => vi.clearAllMocks())

  it('shows each list with what is read of it, and the questions of the chosen one', async () => {
    const at = await show()
    expect(at('[data-list="7"]')).toHaveTextContent('পছন্দের তালিকা1/3')
    fireEvent.click(at('[data-list="7"]'))
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/student/qb/questions', { params: { list_id: 7 } }))
    expect(screen.getByTestId('qb-list-progress')).toHaveTextContent('3টির মধ্যে 1টি পড়া')
    expect(at('[data-action="delete-list"]')).toBeNull()
    fireEvent.click(at('[data-list="8"]'))
    expect(at('[data-action="read-all"]')).toBeNull()
    expect(at('[data-action="rename-list"]')).toBeTruthy()
  })

  it('marks a question read and takes the mark back; a question not bought can be marked too', async () => {
    const at = await show()
    await waitFor(() => expect(at('[data-question="1"]')).toBeTruthy())
    fireEvent.click(at('[data-question="1"] [data-action="read"]'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/student/qb/reads/1'))
    expect(at('[data-question="2"] [data-action="read"]')).toHaveAttribute('aria-pressed', 'true')
    fireEvent.click(at('[data-question="2"] [data-action="read"]'))
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/student/qb/reads/2'))
  })

  it('marks a whole list and undoes just that press', async () => {
    const at = await show()
    fireEvent.click(at('[data-list="7"]'))
    api.post.mockResolvedValueOnce({ data: { data: { marked: [1, 5] } } })
    fireEvent.click(at('[data-action="read-all"]'))
    await waitFor(() => expect(at('[data-action="undo-read"]')).toBeTruthy())
    expect(api.post).toHaveBeenCalledWith('/student/qb/lists/7/read')
    fireEvent.click(at('[data-action="undo-read"]'))
    await waitFor(() => expect(api.post).toHaveBeenLastCalledWith('/student/qb/reads/undo', { question_ids: [1, 5] }))
    await waitFor(() => expect(at('[data-action="undo-read"]')).toBeNull())
  })

  it('keeps a question in lists, one of them made there', async () => {
    const at = await show()
    await waitFor(() => expect(at('[data-question="2"]')).toBeTruthy())
    fireEvent.click(at('[data-question="2"] [data-action="keep"]'))
    const box = within(await screen.findByTestId('qb-keep'))
    expect(at('[data-keep="7"]').checked).toBe(true)
    fireEvent.click(at('[data-keep="7"]'))
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/student/qb/lists/7/questions/2'))
    await waitFor(() => expect(at('[data-keep="8"]').disabled).toBe(false))
    api.post.mockResolvedValueOnce({ data: { data: { id: 9 } } })
    fireEvent.change(box.getByRole('textbox'), { target: { value: 'রিভিশন' } })
    fireEvent.click(at('[data-action="add-list"]'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/student/qb/lists/9/questions/2'))
    expect(api.post).toHaveBeenCalledWith('/student/qb/lists', { name: 'রিভিশন' })
  })

  it('says why a list was not saved, and asks before a list is deleted', async () => {
    const at = await show()
    const toast = vi.spyOn(useUiStore.getState(), 'addToast')
    fireEvent.click(at('[data-action="new-list"]'))
    fireEvent.change(await waitFor(() => at('[name="list_name"]')), { target: { value: 'পরীক্ষা' } })
    api.post.mockRejectedValueOnce({ response: { data: { errors: { name: ['আগেই আছে'] } } } })
    fireEvent.click(at('[data-action="save-list"]'))
    await waitFor(() => expect(toast).toHaveBeenCalledWith('আগেই আছে', 'error'))
    fireEvent.click(at('[data-list="8"]'))
    fireEvent.click(at('[data-action="delete-list"]'))
    expect(api.delete).not.toHaveBeenCalled()
    await useUiStore.getState().confirmModal.onConfirm()
    expect(api.delete).toHaveBeenCalledWith('/student/qb/lists/8')
  })

  // D387 QBL.2
  it('sets a reading time once or on weekdays, shows it, and takes it off', async () => {
    const at = await show()
    fireEvent.click(at('[data-list="8"]'))
    fireEvent.click(at('[data-action="reading-time"]'))
    const box = within(await screen.findByTestId('qb-reading-time'))
    expect(at('[data-action="drop-time"]')).toBeNull()
    fireEvent.change(at('[name="day"]'), { target: { value: '2030-01-05' } })
    fireEvent.change(at('[name="time"]'), { target: { value: '19:30' } })
    fireEvent.click(at('[data-action="save-time"]'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/student/qb/lists/8/reminder', { at: '2030-01-05T19:30' }))
    await waitFor(() => expect(screen.queryByTestId('qb-reading-time')).toBeNull())
    expect(box).toBeTruthy()

    fireEvent.click(at('[data-action="reading-time"]'))
    fireEvent.click(await waitFor(() => at('[data-weekly="1"]')))
    expect(at('[data-action="save-time"]').disabled).toBe(true)
    fireEvent.click(screen.getByLabelText('শনিবার')); fireEvent.click(screen.getByLabelText('সোমবার'))
    fireEvent.click(at('[data-action="save-time"]'))
    await waitFor(() => expect(api.put).toHaveBeenLastCalledWith('/student/qb/lists/8/reminder', { days: [1, 6], time: '20:00' }))
  })

  it('tells the set time in Bangladesh time and opens the list a message names', async () => {
    lists[0].reminder = { at: '2030-01-05T13:30:00+00:00', days: [1, 6] }
    const at = await show('/student/question-bank?list=7')
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/student/qb/questions', { params: { list_id: 7 } }))
    expect(screen.getByTestId('qb-list-time')).toHaveTextContent(/শনিবার, সোমবার, .*7:30/)
    fireEvent.click(at('[data-action="reading-time"]'))
    expect((await waitFor(() => at('[name="time"]'))).value).toBe('19:30')
    fireEvent.click(at('[data-action="drop-time"]'))
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/student/qb/lists/7/reminder'))
    delete lists[0].reminder
    expect(targetOf({ type: 'qb_list_due', data: { list_id: 7 } }, 'student', [{ key: 'question-bank', path: '/student/question-bank' }])).toBe('/student/question-bank?list=7')
  })
})
