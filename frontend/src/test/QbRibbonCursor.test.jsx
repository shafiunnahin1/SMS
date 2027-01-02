import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { act, fireEvent, render, screen } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import '../i18n'

vi.mock('../api/axios', () => ({ bindAuthStore: vi.fn(), default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() } }))
const { default: api } = await import('../api/axios')
const { useAuthStore } = await import('../store/authStore')
const { default: QbQuestionEdit } = await import('../pages/writer/QbQuestionEdit')

const curriculum = {
  class_levels: [{ id: 11, name_bn: '১১শ শ্রেণি', name_en: 'Class 11' }],
  subjects: [{ id: 5, name_bn: 'ইংরেজি ১ম পত্র', name_en: 'English 1st Paper', class_level_ids: [11], chapters: [] }],
  curriculum_versions: [],
}
const question = {
  id: 42, qb_question_type_id: 3, qb_subject_id: 5, qb_chapter_id: null, qb_topic_id: null, difficulty: 3, marks: '1',
  class_level_ids: [11], curriculum_node_ids: [], question_text: 'H2O and salt', answer_text: '', explanation_text: '',
  options: [], creative_parts: [], occurrences: [], media: [], items: [], stimuli: [], status: 'draft',
}

const renderEditor = () => {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  return render(<QueryClientProvider client={client}><MemoryRouter initialEntries={['/writer/questions/42']}><Routes>
    <Route path="/writer/questions/:id" element={<QbQuestionEdit />} />
  </Routes></MemoryRouter></QueryClientProvider>)
}

// The ribbon puts the cursor back one frame later. A word the writer selected in that frame used to lose its selection, and the next
// ribbon button changed the old place instead (seen as an unsteady QB.12 browser test).
describe('writer question editor: the cursor after a ribbon step', () => {
  let frames
  beforeEach(() => {
    useAuthStore.setState({ user: { id: 9, name: 'Writer', role: 'content_writer' }, role: 'content_writer', isAuthenticated: true, checked: true })
    api.get.mockImplementation(url => Promise.resolve({ data: { data: url === '/writer/curriculum' ? curriculum : url === '/writer/question-types'
      ? [{ id: 3, name_bn: 'সংক্ষিপ্ত', name_en: 'Short', family: 'short', structure: null }] : url === '/writer/questions/42' ? question : [] } }))
    frames = []
    vi.stubGlobal('requestAnimationFrame', fn => frames.push(fn))
  })
  afterEach(() => vi.unstubAllGlobals())
  const nextFrame = () => act(async () => { frames.splice(0).forEach(fn => fn(0)) })

  const open = async () => {
    const { container } = renderEditor()
    await screen.findByDisplayValue('H2O and salt')
    const text = container.querySelector('textarea[name="question_text"]')
    const select = (start, end) => { text.setSelectionRange(start, end); fireEvent.select(text) }
    const press = action => fireEvent.click(container.querySelector(action))
    return { text, select, press }
  }

  it('keeps what the writer selected before the frame came, after undo and redo', async () => {
    const { text, select, press } = await open()
    select(1, 2)
    press('[data-format="subscript"]')
    await nextFrame()
    press('[data-action="undo"]')
    await nextFrame()
    press('[data-action="redo"]')
    expect(text).toHaveValue('H<sub>2</sub>O and salt')
    const at = text.value.indexOf('salt')
    select(at, at + 4)
    await nextFrame()
    fireEvent.select(text)
    press('[data-format="bold"]')
    expect(text).toHaveValue('H<sub>2</sub>O and <strong>salt</strong>')
  })

  it('gives the field its focus and selection back when the writer did nothing', async () => {
    const { text, select, press } = await open()
    select(1, 2)
    press('[data-format="subscript"]')
    await nextFrame()
    expect(text).toHaveFocus()
    expect(text.value.slice(text.selectionStart, text.selectionEnd)).toBe('<sub>2</sub>')
    press('[data-action="undo"]')
    await nextFrame()
    expect(text).toHaveFocus()
    expect([text.selectionStart, text.selectionEnd]).toEqual([1, 2])
  })
})
