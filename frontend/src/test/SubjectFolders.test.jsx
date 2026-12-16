import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import SubjectFolders from '../features/exams/SubjectFolders'
import { useUiStore } from '../store/uiStore'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter initialEntries={['/admin/exams/3']}><Routes><Route path="/admin/exams/3" element={el} /><Route path="/admin/exams/3/entry/:sid" element={<p>entry sheet</p>} /></Routes></MemoryRouter>
</QueryClientProvider>)

const subjects = [
  { subject_id: 1, name: 'Bangla', full_marks: '100.00', pass_marks: '33.00', sort_order: 0, progress: { entered: 45, total: 75 },
    components: [{ key: 'cq', label: 'Creative', full: 70, pass: 23 }, { key: 'part2', label: 'Oral', full: 30, pass: 10 }] },
  { subject_id: 2, name: 'Physics', full_marks: '100.00', pass_marks: '33.00', sort_order: 1, progress: { entered: 0, total: 75 }, components: null },
]
const props = { examId: 3, subjects, locked: false, onSaved: () => {}, entryLink: sid => `/admin/exams/3/entry/${sid}`, onPapers: () => {}, canTeacher: true }

// D338 EXF.1: subject folder cards with progress and a ⋮ menu; the question kinds dialog offers 8 kinds and the institution's own ones
describe('exam subject folders (D338 EXF.1)', () => {
  beforeEach(() => {
    i18n.changeLanguage('en')
    api.get.mockReset(); api.put.mockReset(); api.delete.mockReset(); api.delete.mockResolvedValue({ data: { data: { kinds: ['Oral'] } } })
    api.get.mockImplementation((url) => Promise.resolve({ data: { data: url === '/exams/part-kinds' ? { kinds: ['Oral', 'Project'] } : [] } }))
  })

  it('shows each subject with its kinds and progress, and a click opens the mark sheet', async () => {
    at(<SubjectFolders {...props} />)
    const cards = screen.getAllByTestId('subject-folder')
    expect(cards).toHaveLength(2)
    expect(within(cards[0]).getByText('45/75 marked')).toBeInTheDocument()
    expect(within(cards[0]).getByText('Creative')).toBeInTheDocument()
    expect(within(cards[1]).getByText('No parts')).toBeInTheDocument()
    fireEvent.click(within(cards[0]).getByText('Bangla'))
    expect(await screen.findByText('entry sheet')).toBeInTheDocument()
  })

  it('the ⋮ menu: remove (D340: with marks too), the teacher link, and the kinds dialog with many parts', async () => {
    api.put.mockResolvedValue({ data: { data: [] } })
    at(<SubjectFolders {...props} />)
    fireEvent.click(screen.getByLabelText('Physics: more'))
    expect(screen.getByText('Remove the subject')).toBeInTheDocument()
    fireEvent.click(screen.getByLabelText('Physics: more'))
    fireEvent.click(screen.getByLabelText('Bangla: more'))
    const menu = screen.getByTestId('subject-menu')
    expect(within(menu).getByText('Remove the subject')).toBeInTheDocument()   // D340 DEL.1: with marks too, after a warning
    expect(within(menu).getByText('Teacher').closest('a')).toHaveAttribute('href', '/admin/academic/subjects')
    fireEvent.click(within(menu).getByText('Question kinds'))

    const dialog = await screen.findByRole('dialog')
    expect(within(dialog).queryByLabelText('Marks due by')).toBeNull()
    const kinds = within(dialog).getAllByLabelText('Part kind')
    const options = [...kinds[0].querySelectorAll('option')].map(o => o.textContent)
    expect(options).toEqual(expect.arrayContaining(['MCQ', 'Short / written', 'Knowledge', 'Comprehension', 'Application', 'Higher ability', 'Creative', 'Practical']))
    await waitFor(() => expect([...kinds[1].querySelectorAll('option')].map(o => o.textContent)).toContain('Project'))
    expect(kinds[1]).toHaveValue('own:Oral')
    fireEvent.click(within(dialog).getByLabelText('Take "Project" off the list'))
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/exams/part-kinds', { data: { name: 'Project' } }))
    for (let n = 0; n < 10; n++) fireEvent.click(within(dialog).getByText('Add a part'))
    expect(within(dialog).getAllByLabelText('Part kind')).toHaveLength(12)
    fireEvent.click(within(dialog).getByText('Save'))
    await waitFor(() => expect(api.put).toHaveBeenCalled())
    const sent = api.put.mock.calls[0][1].subjects[0]
    expect(sent.components).toHaveLength(12)
    expect(new Set(sent.components.map(c => c.key)).size).toBe(12)
    expect(sent.sort_order).toBe(0)

  })

  it('a published exam shows the cards without the menu', () => {
    at(<SubjectFolders {...props} locked />)
    expect(screen.getAllByTestId('subject-folder')).toHaveLength(2)
    expect(screen.queryByLabelText('Bangla: more')).toBeNull()
  })

  // D340 DEL.1: removing a subject with marks warns with the count and sends confirm; a published exam: only the admin sees the menu, with only remove
  it('removes a subject with marks after a warning naming the count (D340)', async () => {
    let cfg
    useUiStore.setState({ openConfirm: (c) => { cfg = c } })
    at(<SubjectFolders {...props} />)
    fireEvent.click(screen.getByLabelText('Bangla: more'))
    fireEvent.click(screen.getByText('Remove the subject'))
    expect(cfg.description).toContain('45 students have marks')
    await cfg.onConfirm()
    expect(api.delete).toHaveBeenCalledWith('/exams/3/subjects/1', { params: { confirm: 1 } })
  })

  it('a published exam: the admin gets only remove, others no menu (D340)', () => {
    const { unmount } = at(<SubjectFolders {...props} locked />)
    expect(screen.queryByLabelText('Bangla: more')).toBeNull()
    unmount()
    at(<SubjectFolders {...props} locked isAdmin />)
    fireEvent.click(screen.getByLabelText('Physics: more'))
    const menu = screen.getByTestId('subject-menu')
    expect(within(menu).getByText('Remove the subject')).toBeInTheDocument()
    expect(within(menu).queryByText('Question kinds')).toBeNull()
  })

  // D341 EXF.2: department folders - common subjects in every one, a department subject only in its own; "All subjects" shows everything
  it('shows department folders (D341)', () => {
    const sci = { id: 5, name: 'Science', sort_order: 1 }, hum = { id: 6, name: 'Humanities', sort_order: 2 }
    const withDepts = [{ ...subjects[0], groups: [] }, { ...subjects[1], groups: [sci] }, { subject_id: 3, name: 'Civics', full_marks: '100.00', pass_marks: '33.00', progress: { entered: 0, total: 10 }, components: null, groups: [hum] }]
    const { container } = at(<SubjectFolders {...props} subjects={withDepts} />)
    const names = () => screen.getAllByTestId('subject-folder').map(c => c.querySelector('[data-action="open-subject"]').textContent)
    expect(names()).toHaveLength(3)
    fireEvent.click(container.querySelector('[data-dept="6"]'))
    expect(names().join(' ')).toContain('Civics')
    expect(names().join(' ')).toContain('Bangla')
    expect(names().join(' ')).not.toContain('Physics')
    expect(container.querySelector('[data-dept="6"]')).toHaveAttribute('aria-pressed', 'true')
    fireEvent.click(container.querySelector('[data-dept="all"]'))
    expect(names()).toHaveLength(3)
  })

  it('a class without departments shows no folders (D341)', () => {
    at(<SubjectFolders {...props} />)
    expect(screen.queryByTestId('dept-folders')).toBeNull()
  })
})
