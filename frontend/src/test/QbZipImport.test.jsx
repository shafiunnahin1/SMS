import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import '../i18n'
import api from '../api/axios'
import QbImports from '../pages/writer/QbImports'
import QbImportReview from '../pages/writer/QbImportReview'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), patch: vi.fn() }, bindAuthStore: () => {} }))

// D373 (QBZ.1): one ZIP goes up alone and without the 30-second limit; the review draws its pictures and lists what is missing or left over
const id = 'z1'
const pictures = { total: 3, used: 1, missing: [{ name: 'lost.png', questions: [{ record: 2 }] }], refused: [{ name: 'fake.jpg', reason: 'type' }], unused: ['spare.png'], ignored: [] }
const batch = { id, files: [{ name: 'paper.zip/q.json' }], format: 'zip', status: 'ready', counts: { total: 2, parsed: 2, valid: 1, invalid: 1, duplicate: 0, imported: 0 }, pdf: null, pictures }
const row = { type: 'short', warnings: [], has_math: false, duplicate_status: 'none', duplicate_question_id: null, selected: false, qb_question_id: null }
const records = [
  { ...row, id: 1, record: 1, errors: [], payload: { question_text: 'দেখো [[image:Fig.PNG]] কী?', options: [{ label: 'ক', content_text: '[[image:fig.png]]', is_correct: false }] }, pictures: [{ id: 7, key: 'fig.png', name: 'fig.png', url: '/signed/7.png' }] },
  { ...row, id: 2, record: 2, errors: [{ path: 'question_text', message: 'the import has no picture', code: 'picture_missing', name: 'lost.png' }], payload: { question_text: 'নেই [[image:lost.png]]' }, pictures: [] },
]
const open = (path) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[path]}><Routes>
  <Route path="/writer/imports" element={<QbImports />} /><Route path="/writer/imports/:id" element={<QbImportReview />} />
</Routes></MemoryRouter></QueryClientProvider>)
const answers = () => api.get.mockImplementation(url => Promise.resolve({ data:
  url === `/writer/imports/${id}` ? { data: batch } : url.startsWith(`/writer/imports/${id}/records`) ? { data: records, meta: { last_page: 1 } }
    : url === '/writer/curriculum' ? { data: { subjects: [], class_levels: [], curriculum_versions: [] } } : { data: [] } }))

describe('a ZIP of questions and pictures (D373)', () => {
  afterEach(() => vi.clearAllMocks())

  it('shows the pictures at their places and says what is missing, refused and left over', async () => {
    answers()
    const { container } = open(`/writer/imports/${id}`)
    await waitFor(() => expect(container.querySelectorAll('li[data-record="1"] img[src="/signed/7.png"]')).toHaveLength(2))
    const second = container.querySelector('li[data-record="2"]')
    expect(within(second).getByTestId('qbi-errors')).toHaveTextContent('"lost.png" ছবিটি ZIP-এ নেই')
    expect(second).toHaveTextContent('ছবি নেই: lost.png')
    expect(second.querySelector('input[type="checkbox"]')).toBeDisabled()
    const lists = screen.getByTestId('qbi-pictures')
    expect(lists.querySelector('[data-list="missing"]')).toHaveTextContent(/lost\.png \(#[2২]\)/)
    expect(lists.querySelector('[data-list="refused"]')).toHaveTextContent('fake.jpg: jpg, png, webp বা gif ছবি নয়')
    expect(lists.querySelector('[data-list="unused"]')).toHaveTextContent('spare.png')
    expect(lists.querySelector('[data-list="ignored"]')).toBeNull()
  })

  it('sends a ZIP as `zip` with no time limit; not with other files and not above 90 MB', async () => {
    answers()
    api.post.mockResolvedValue({ data: { data: { id } } })
    const { container } = open('/writer/imports')
    const input = container.querySelector('input[name="files"]')
    const zip = new File(['PK'], 'paper.zip', { type: 'application/zip' })
    fireEvent.change(input, { target: { files: [zip, new File(['{}'], 'q.json')] } })
    expect(screen.getByRole('alert')).toHaveTextContent('ZIP একা দিন')
    expect(screen.getByTestId('qbi-upload')).toBeDisabled()
    const big = new File(['PK'], 'big.zip')
    Object.defineProperty(big, 'size', { value: 91 * 1048576 })
    fireEvent.change(input, { target: { files: [big] } })
    expect(screen.getByRole('alert')).toHaveTextContent(/(90|৯০) MB/)
    fireEvent.change(input, { target: { files: [zip] } })
    expect(screen.queryByRole('alert')).toBeNull()
    fireEvent.click(screen.getByTestId('qbi-upload'))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1))
    const [url, body, config] = api.post.mock.calls[0]
    expect([url, body.get('zip').name, body.get('files[]'), config.timeout]).toEqual(['/writer/imports', 'paper.zip', null, 0])
  })
})
