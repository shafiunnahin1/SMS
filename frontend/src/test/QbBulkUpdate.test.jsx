import { describe, it, expect, vi, beforeEach } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { buildNav } from '../nav/menu'
import QbBulkUpdate from '../pages/super/QbBulkUpdate'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const at = (url) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[url]}><QbBulkUpdate /></MemoryRouter></QueryClientProvider>)
const row = (n, more) => ({ row: n, id: 100 + n, type: 'mcq', status: 'review', text: `Q${n}`, state: 'change', errors: [], fields: ['correct'], filled: false, other_text: false, seen: String(n).repeat(40), ...more })
const ROWS = [row(0), row(1, { filled: true }), row(2, { status: 'published' }), row(3, { state: 'error', errors: [{ code: 'unknown_option', name: 'ঙ' }] }), row(4, { state: 'same' })]
const text = (n) => ({ row: n, question_text: `Q${n}`, pictures: [], media: [], changes: [{ field: 'explanation', label: null, old: n === 1 ? 'old words' : null, new: 'new words', filled: n === 1 }] })

describe('QBUP: questions updated from a file (D391)', () => {
  beforeEach(() => {
    i18n.changeLanguage('en')
    api.get.mockReset(); api.post.mockReset()
    api.get.mockImplementation((url, { params } = {}) => Promise.resolve({ data: { data: url === '/writer/imports' ? [{ id: 'b1', files: [{ name: 'chem.json' }], counts: { imported: 3 } }, { id: 'b2', files: [{ name: 'none.json' }], counts: { imported: 0 } }]
      : url.endsWith('/questions') ? params.rows.map(text) : { id: 'u1', name: 'answers.json', questions: ROWS } } }))
  })

  it('is in the menu, offers sent imports for download and uploads a file', async () => {
    expect(buildNav('super_admin', { release: 'R3' }).flatMap(i => i.children ?? [i]).map(i => i.path)).toContain('/super-admin/qb/updates')
    api.post.mockResolvedValue({ data: { data: { id: 'u1' } } })
    at('/super-admin/qb/updates')
    expect(await screen.findByText('chem.json')).toBeInTheDocument()
    expect(screen.queryByText('none.json')).toBeNull()
    fireEvent.change(document.querySelector('input[type=file]'), { target: { files: [new File(['{}'], 'answers.json')] } })
    fireEvent.click(screen.getByRole('button', { name: 'Compare the file' }))
    expect(await screen.findByTestId('qb-update-review')).toBeInTheDocument()
    expect(api.post.mock.calls[0][0]).toBe('/super/qb/updates')
  })

  it('shows old beside new and writes only what is chosen: filled and published ones need a hand', async () => {
    api.post.mockResolvedValue({ data: { data: [{ row: 0, result: 'done' }, { row: 1, result: 'changed' }] } })
    at('/super-admin/qb/updates?file=u1')
    await screen.findByText('old words')
    expect(screen.getAllByText('new words')).toHaveLength(3)
    const box = (n) => within(document.querySelector(`[data-row="${n}"]`)).getByRole('checkbox')
    expect([box(0).checked, box(1).checked, box(2).checked, box(2).disabled]).toEqual([true, false, false, true])
    fireEvent.click(box(1))
    fireEvent.click(screen.getByTestId('qbup-write'))
    expect(useUiStore.getState().confirmModal.description).toContain('2 questions')
    useUiStore.getState().confirmModal.onConfirm()
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/qb/updates/u1/apply', { published: false, rows: [{ row: 0, seen: ROWS[0].seen }, { row: 1, seen: ROWS[1].seen }] }, expect.anything()))
    expect((await screen.findByTestId('qbup-result')).textContent).toMatch(/1 questions updated.*1 were changed/)
    fireEvent.click(screen.getByLabelText('Published questions may change too'))
    expect(box(2).checked).toBe(true)
    fireEvent.click(document.querySelector('[data-filter="error"]'))
    expect(await screen.findByText('There is no option "ঙ"')).toBeInTheDocument()
  })
})
