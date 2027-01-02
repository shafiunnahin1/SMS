import { describe, it, expect, vi, afterEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import '../i18n'
import api from '../api/axios'
import QbStudy from '../pages/student/QbStudy'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const type = (slug, structure = null) => ({ id: 1, slug, name_bn: slug, name_en: slug, structure })
const row = (id, over) => ({ id, qb_subject_id: 1, qb_question_type_id: 1, question_text: `Q${id}`, marks: '1.00', difficulty: 2, unlocked: false, options: [], creative_parts: [], items: [], stimuli: [], media: [], sources: [], class_level_ids: [9], price: '0.50', type: type('mcq'), ...over })
const opts = (right) => ['one', 'two', 'three', 'four'].map((content_text, k) => ({ label: 'ক', content_text, ...(right === undefined ? {} : { is_correct: k === right }) }))
const tree = { class_levels: [{ id: 9, name_bn: 'নবম', name_en: 'Nine' }], my_class_level_id: 9, subjects: [{ id: 1, code: 'BAN', name_bn: 'বাংলা', name_en: 'Bangla', class_level_ids: [9], chapters: [] }, { id: 2, code: 'ENG', name_bn: 'ইংরেজি', name_en: 'English First Paper', class_level_ids: [9], chapters: [] }] }
const show = async (rows, meta = {}) => {
  api.get.mockImplementation((url) => Promise.resolve({ data: url === '/student/qb/curriculum' ? { data: tree } : url === '/student/qb/questions' ? { data: rows, meta: { current_page: 1, last_page: 1, total: rows.length, per_page: 20, ...meta } } : { data: url.endsWith('validity') ? null : [] } }))
  const view = render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><QbStudy /></MemoryRouter></QueryClientProvider>)
  await screen.findByTestId('qb-study-list')
  return { ...view, card: (id) => view.container.querySelector(`[data-question="${id}"]`) }
}

// Owner 2026-12-29: the student's list looks as the teacher's, each question as in the board's paper; not bought = the question only
describe('the student reads questions as in a board paper', () => {
  afterEach(() => vi.clearAllMocks())

  it('shows a question not bought with its price and no answer button, and nothing to make a paper', async () => {
    const { card } = await show([row(1, { options: opts() })])
    expect(card(1)).toHaveTextContent('BAN-MCQ-000001')
    expect(within(card(1)).queryByText(/উত্তর/)).toBeNull()
    expect(card(1).querySelector('[data-action="toggle-answer"]')).toBeNull()
    expect(card(1).querySelector('input[type="checkbox"]')).toBeNull()
    expect(document.querySelector('[data-action="create-paper"]')).toBeNull()
    api.post.mockResolvedValue({ data: { data: {} } })
    fireEvent.click(card(1).querySelector('[data-action="buy"]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/student/qb/orders', { items: [{ item_type: 'question', item_id: 1 }] }))
  })

  it('opens the answer of a bought question at a press', async () => {
    const { card } = await show([row(1, { unlocked: true, price: null, options: opts(2), explanation_text: 'because' })])
    expect(card(1)).not.toHaveTextContent('because')
    expect(card(1).querySelector('[data-action="buy"]')).toBeNull()
    fireEvent.click(card(1).querySelector('[data-action="toggle-answer"]'))
    expect(within(card(1)).getByTestId('qb-answer')).toHaveTextContent('(গ) three')
    expect(within(card(1)).getByTestId('qb-answer')).toHaveTextContent('because')
  })

  it('draws a creative question with its marks at the end and an MCQ with (ক) or, in English, (a)', async () => {
    const parts = [['ক', 1], ['খ', 2], ['গ', 3], ['ঘ', 4]].map(([part_label, m]) => ({ part_label, marks: `${m}.00`, question_text: `part ${m}` }))
    const { card } = await show([row(1, { type: type('creative'), creative_parts: parts }), row(2, { options: opts() }), row(3, { qb_subject_id: 2, options: opts() })])
    expect([...within(card(1)).getByTestId('qb-board-parts').children].map(l => l.textContent)).toEqual(['ক.part 1১', 'খ.part 2২', 'গ.part 3৩', 'ঘ.part 4৪'])
    expect([...within(card(2)).getByTestId('qb-board-options').children].map(l => l.textContent)).toEqual(['(ক)one', '(খ)two', '(গ)three', '(ঘ)four'])
    expect([...within(card(3)).getByTestId('qb-board-options').children].map(l => l.textContent)).toEqual(['(a)one', '(b)two', '(c)three', '(d)four'])
  })

  it('draws an English passage, a gap filling and a matching; a question not bought never shows a made-up answer', async () => {
    const { card } = await show([
      row(1, { qb_subject_id: 2, type: type('seen_passage', 'passage'), question_text: 'Read the passage.', stimuli: [{ id: 5, label: 'passage', content_text: 'Once there was a king.' }],
        items: [{ item_type: 'sub_mcq', prompt_text: 'Who was he?', prompt_json: { options: ['a king', 'a boy'] } }, { item_type: 'sub_question', prompt_text: 'Where did he live?' }] }),
      row(2, { qb_subject_id: 2, type: type('gap_fill', 'gap'), question_text: 'He (a) ____ home.', items: [{ item_type: 'gap', prompt_json: { hint: 'go' } }] }),
      row(3, { qb_subject_id: 2, type: type('matching', 'match'), question_text: 'Match.', items: [{ item_type: 'match_pair', prompt_text: 'Sun' }, { item_type: 'match_pair', prompt_text: 'Moon' }], choices: ['day', 'night'] })])
    expect(card(1)).toHaveTextContent('Once there was a king.')
    expect(card(1)).toHaveTextContent('Where did he live?')
    expect([...card(1).querySelectorAll('[data-option-label]')].map(o => o.dataset.optionLabel)).toEqual(['a', 'b'])
    expect(card(2)).toHaveTextContent('(go)')
    expect([...within(card(3)).getByTestId('qb-match-table').querySelectorAll('tr')].map(r => r.textContent)).toEqual(['(a) Sun(i) day', '(b) Moon(ii) night'])
    expect(document.body).not.toHaveTextContent('সঠিক')
  })

  it('asks the server for a question type, a year, a class and the words typed, and clears them all', async () => {
    const { container } = await show([row(1)], { question_types: [type('mcq')], years: [2024], sources: [] })
    const set = (n, value) => fireEvent.change(container.querySelector(`[name="${n}"]`), { target: { value } })
    await waitFor(() => expect(container.querySelector('[name="year"]').options).toHaveLength(2))
    set('type', '1'); set('year', '2024'); set('q', 'force')
    await waitFor(() => expect(api.get).toHaveBeenLastCalledWith('/student/qb/questions', { params: { question_type_id: '1', year: '2024', q: 'force' } }))
    set('class', '9')
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/student/qb/questions', { params: { class_level_id: '9', q: 'force' } }))
    fireEvent.click(container.querySelector('[data-action="reset"]'))
    expect(container.querySelector('[name="q"]').value).toBe('')
    expect(container.querySelector('[name="class"]').value).toBe('')
  })
})
