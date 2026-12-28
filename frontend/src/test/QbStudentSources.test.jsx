import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import '../i18n'
import api from '../api/axios'
import QbStudentSources from '../pages/super/QbStudentSources'
import QbStudy from '../pages/student/QbStudy'
import { buildNav } from '../nav/menu'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))

const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const name = (n, label, questions, open, is_new = false) => ({ name: n, label, questions, open, is_new })
const page = (over = {}) => ({ published: 1319, open_to_students: 900, without_source: 7, updated_at: '2026-12-29T06:00:00Z', updated_by: 'Super', types: [
  { type: 'board', whole: true, questions: 800, names: [name('ssc', 'SSC', 800, true)] },
  { type: 'school', whole: false, questions: 185, names: [name('নির্বাচনী পরীক্ষা', 'নির্বাচনী পরীক্ষা', 133, true), name('স্কুল পরীক্ষা', 'স্কুল পরীক্ষা', 36, false), name('', '', 2, false)] },
  { type: 'admission', whole: true, questions: 0, names: [] },
], ...over })
const box = (type, n) => document.querySelector(`[data-source-type="${type}"] ${n === undefined ? '[data-action="whole"]' : `[data-name="${n}"]`}`)
const button = (a) => document.querySelector(`[data-action="${a}"]`)

// D382 / D384 QBSRC.2: the Super Admin's page of the sources open to students
describe('sources open to students', () => {
  afterEach(() => vi.clearAllMocks())

  it('is in the menu, shows counts and switches, and saves the whole page', async () => {
    expect(buildNav('super_admin', { release: 'R3' }).flatMap(i => i.children ?? [i]).map(i => i.path)).toContain('/super-admin/qb/student-sources')
    api.get.mockResolvedValue({ data: { data: page() } })
    api.put.mockResolvedValue({ data: { data: page({ open_to_students: 936 }) } })
    wrap(<QbStudentSources />)
    expect((await screen.findByTestId('qb-student-sources')).textContent).toMatch(/1319.*900.*7/)
    expect(box('board', 'ssc')).toBeChecked()
    expect(box('board', 'ssc')).toBeDisabled()
    expect(box('school', '')).not.toBeChecked()
    expect(button('save')).toBeDisabled()
    fireEvent.click(box('school', 'স্কুল পরীক্ষা'))
    expect(button('save')).toBeEnabled()
    fireEvent.click(button('save'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/super/qb/student-sources', { whole: ['board', 'admission'],
      open: [{ type: 'school', name: 'নির্বাচনী পরীক্ষা' }, { type: 'school', name: 'স্কুল পরীক্ষা' }] }))
    await waitFor(() => expect(screen.getByTestId('qb-student-sources').textContent).toContain('936'))
    expect(button('undo')).toBeNull()
  })

  it('keeps the names of a type open one by one when the whole type is switched off, and undo brings it back', async () => {
    api.get.mockResolvedValue({ data: { data: page() } })
    api.put.mockResolvedValue({ data: { data: page() } })
    wrap(<QbStudentSources />)
    await screen.findByTestId('qb-student-sources')
    fireEvent.click(box('board'))
    expect(box('board', 'ssc')).toBeChecked()
    expect(box('board', 'ssc')).toBeEnabled()
    fireEvent.click(button('undo'))
    expect(box('board')).toBeChecked()
    expect(button('save')).toBeDisabled()
    fireEvent.click(box('board'))
    fireEvent.click(button('save'))
    await waitFor(() => expect(api.put.mock.calls[0][1]).toEqual({ whole: ['admission'], open: [{ type: 'board', name: 'ssc' }, { type: 'school', name: 'নির্বাচনী পরীক্ষা' }] }))
  })

  it('marks a new name, which can be saved as seen, and keeps the edits when saving fails', async () => {
    const p = page(); p.types[1].names[1].is_new = true
    api.get.mockResolvedValue({ data: { data: p } })
    api.put.mockRejectedValue({ response: { data: { message: 'NOPE' } } })
    wrap(<QbStudentSources />)
    await screen.findByTestId('qb-student-sources')
    expect(screen.getAllByText('নতুন')).toHaveLength(1)
    expect(button('save')).toBeEnabled()
    fireEvent.click(box('school', 'স্কুল পরীক্ষা'))
    fireEvent.click(button('save'))
    await waitFor(() => expect(button('save')).toBeEnabled())
    expect(box('school', 'স্কুল পরীক্ষা')).toBeChecked()
    expect(button('undo')).not.toBeNull()
  })
})

describe('the source on the student page', () => {
  afterEach(() => vi.clearAllMocks())

  it('shows the source of each question and asks the server for one source', async () => {
    const rows = [{ id: 1, question_text: 'Q one', unlocked: false, sources: [{ type: 'board', name: 'SSC', board: 'ঢাকা', institution_name: null, year: 2024 }] }]
    const sources = [{ type: 'board', name: 'ssc', label: 'SSC', questions: 5 }, { type: 'other', name: null, label: null, questions: 1 }]
    api.get.mockImplementation((url, o) => Promise.resolve({ data: url === '/student/qb/curriculum' ? { data: { subjects: [], my_class_level_id: 9 } } : url === '/student/qb/validity' ? { data: null }
      : url === '/student/qb/questions' && o.params.facets ? { data: rows, meta: { sources } } : url === '/student/qb/questions' ? { data: o.params.source_name ? [] : rows, meta: {} } : { data: [] } }))
    const { container } = wrap(<QbStudy />)
    expect((await screen.findByTestId('qb-sources')).textContent).toBe('বোর্ড · ঢাকা · SSC · 2024')
    const select = await waitFor(() => { const s = container.querySelector('[name="source"]'); expect(s).not.toBeNull(); return s })
    expect([...select.options].map(o => o.textContent)).toEqual(['সব উৎস', 'সব বোর্ড', 'বোর্ড: SSC (5)', 'সব অন্যান্য'])
    fireEvent.change(select, { target: { value: select.options[2].value } })
    await screen.findByText('এই উৎসের কোনো প্রশ্ন এখানে নেই।')
    expect(api.get).toHaveBeenCalledWith('/student/qb/questions', { params: { source_type: 'board', source_name: 'ssc' } })
    fireEvent.change(select, { target: { value: select.options[1].value } })
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/student/qb/questions', { params: { source_type: 'board', source_name: undefined } }))
  })

  // QB.9 follow-up: only the first 20 questions could be reached
  it('turns the pages of the list and starts again at the first one for another source', async () => {
    const sources = [{ type: 'board', name: 'ssc', label: 'SSC', questions: 45 }]
    api.get.mockImplementation((url, o) => Promise.resolve({ data: url === '/student/qb/curriculum' ? { data: { subjects: [], my_class_level_id: 9 } } : url === '/student/qb/validity' ? { data: null }
      : url === '/student/qb/questions' && o.params.facets ? { data: [], meta: { sources, last_page: 45 } }
      : url === '/student/qb/questions' ? { data: [{ id: o.params.page ?? 1, question_text: `Q on page ${o.params.page ?? 1}`, unlocked: false, sources: [] }], meta: { current_page: o.params.page ?? 1, last_page: 3, total: 45 } } : { data: [] } }))
    const { container } = wrap(<QbStudy />)
    await screen.findByText('Q on page 1')
    const button = (i) => screen.getByTestId('qb-study-pages').querySelectorAll('button')[i]
    expect(screen.getByTestId('qb-study-pages')).toHaveTextContent('পাতা 1 / 3, মোট 45টি প্রশ্ন')
    expect(button(0)).toBeDisabled()
    fireEvent.click(button(1))
    await screen.findByText('Q on page 2')
    fireEvent.click(button(1))
    await screen.findByText('Q on page 3')
    expect(button(1)).toBeDisabled()
    fireEvent.click(button(0))
    await screen.findByText('Q on page 2')
    const select = container.querySelector('[name="source"]')
    fireEvent.change(select, { target: { value: select.options[1].value } })
    await screen.findByText('Q on page 1')
    expect(api.get).toHaveBeenLastCalledWith('/student/qb/questions', { params: { source_type: 'board', source_name: undefined } })
  })
})
