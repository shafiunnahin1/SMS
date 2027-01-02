import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import FromPapers from '../features/exams/FromPapers'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const classSubjects = [{ id: 1, name: 'Bangla', full_marks: 100, pass_marks: 33 }, { id: 2, name: 'Physics', full_marks: 100, pass_marks: 33 }, { id: 3, name: 'Chemistry', full_marks: 100, pass_marks: 33 }]
const papers = [{ id: 10, title: 'Physics MCQ', status: 'final', total_marks: '30.00', qb_paper_folder_id: null }, { id: 11, title: 'Physics CQ', status: 'final', total_marks: '50.00', qb_paper_folder_id: null }, { id: 9, title: 'Science paper', status: 'final', total_marks: '150.00', qb_paper_folder_id: null }, { id: 7, title: 'Physics final', status: 'final', total_marks: '75.00', qb_paper_folder_id: null }, { id: 8, title: 'Bangla paper', status: 'final', total_marks: '100.00', qb_paper_folder_id: null }]

// D341 EXF.4: subjects from question papers - matched by name or chosen, an existing subject skipped, saving adds the subject then links the paper
describe('add subjects from question papers (D341 EXF.4)', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en')
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/question-bank/papers' ? papers : u === '/question-bank/paper-folders' ? []
      : ['/question-bank/papers/10', '/question-bank/papers/11'].includes(u) ? { subjects: [{ id: 40, name: 'Physics' }] } : u === '/question-bank/papers/9' ? { subjects: [{ id: 40, name: 'Physics' }, { id: 42, name: 'Chemistry' }] } : u === '/question-bank/papers/7' ? { subjects: [{ id: 40, name: 'Physics' }] } : { subjects: [{ id: 41, name: 'Bangla' }] } } }))
    api.put.mockResolvedValue({ data: { data: [] } })
  })

  const pickPaper = async (container, id) => {
    fireEvent.click(screen.getByText('Pick a question paper'))
    fireEvent.click(await waitFor(() => { const b = container.ownerDocument.querySelector(`[data-paper="${id}"]`); if (!b) throw new Error('no paper'); return b }))
  }

  it('matches by name, skips a subject already in the exam, and adds then links', async () => {
    const saved = vi.fn()
    const { container } = at(<FromPapers examId={3} classSubjects={classSubjects} existing={[{ subject_id: 1 }]} onSaved={saved} />)
    fireEvent.click(screen.getByText('Add subjects from question papers'))
    await pickPaper(container, 7)
    const dialog = await screen.findByTestId('from-papers')
    await waitFor(() => expect(within(dialog).getAllByRole('combobox')[0]).toHaveValue('2'))
    await pickPaper(container, 8)
    await waitFor(() => expect(within(dialog).getAllByRole('combobox')).toHaveLength(2))
    await waitFor(() => expect(within(dialog).getByTestId('fp-skip')).toHaveTextContent('already in the exam'))
    fireEvent.click(within(dialog).getByText('Add 1 subjects'))
    await waitFor(() => expect(saved).toHaveBeenCalled())
    expect(api.put).toHaveBeenNthCalledWith(1, '/exams/3/subjects', { subjects: [expect.objectContaining({ subject_id: 2, components: null })] })
    expect(api.put).toHaveBeenNthCalledWith(2, '/exams/3/subjects/2/paper', { qb_paper_id: 7, qb_subject_id: null })
    expect(api.put).toHaveBeenCalledTimes(2)
  })

  it('removes the just-added subject when the paper cannot be linked', async () => {
    api.put.mockImplementation((u) => (u.endsWith('/paper') ? Promise.reject({ response: { status: 422, data: { message: 'only a final paper' } } }) : Promise.resolve({ data: { data: [] } })))
    api.delete.mockResolvedValue({ data: {} })
    const { container } = at(<FromPapers examId={3} classSubjects={classSubjects} existing={[]} onSaved={() => {}} />)
    fireEvent.click(screen.getByText('Add subjects from question papers'))
    await pickPaper(container, 7)
    const dialog = await screen.findByTestId('from-papers')
    await waitFor(() => expect(within(dialog).getAllByRole('combobox')[0]).toHaveValue('2'))
    fireEvent.click(within(dialog).getByText('Add 1 subjects'))
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/exams/3/subjects/2'))
  })

  // the owner's case: one science paper holding several subjects sets up every one of them, each linked by its own block
  it('a paper of several subjects adds every subject (D341)', async () => {
    const { container } = at(<FromPapers examId={3} classSubjects={classSubjects} existing={[]} onSaved={() => {}} />)
    fireEvent.click(screen.getByText('Add subjects from question papers'))
    await pickPaper(container, 9)
    const dialog = await screen.findByTestId('from-papers')
    await waitFor(() => expect(within(dialog).getAllByRole('combobox').map(c => c.value)).toEqual(['2', '3']))
    fireEvent.click(within(dialog).getByText('Add 2 subjects'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/exams/3/subjects/3/paper', { qb_paper_id: 9, qb_subject_id: 42 }))
    expect(api.put).toHaveBeenCalledWith('/exams/3/subjects/2/paper', { qb_paper_id: 9, qb_subject_id: 40 })
  })

  // a separate paper per kind of question for one subject: the subject is added once and both papers linked (the kinds add up on the server)
  it('one subject takes several papers (D341)', async () => {
    const { container } = at(<FromPapers examId={3} classSubjects={classSubjects} existing={[]} onSaved={() => {}} />)
    fireEvent.click(screen.getByText('Add subjects from question papers'))
    await pickPaper(container, 10)
    const dialog = await screen.findByTestId('from-papers')
    await waitFor(() => expect(within(dialog).getAllByRole('combobox')).toHaveLength(1))
    await pickPaper(container, 11)
    await waitFor(() => expect(within(dialog).getAllByRole('combobox').map(c => c.value)).toEqual(['2', '2']))
    expect(within(dialog).queryByTestId('fp-skip')).toBeNull()
    fireEvent.click(within(dialog).getByText('Add 1 subjects'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/exams/3/subjects/2/paper', { qb_paper_id: 11, qb_subject_id: null }))
    expect(api.put).toHaveBeenCalledWith('/exams/3/subjects/2/paper', { qb_paper_id: 10, qb_subject_id: null })
    expect(api.put.mock.calls.filter(c => c[0] === '/exams/3/subjects')).toHaveLength(1)
  })
})
