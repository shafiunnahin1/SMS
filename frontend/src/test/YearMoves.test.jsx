import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import YearMoves from '../features/academic/YearMoves'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const mount = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><YearMoves year={{ id: 3 }} /></MemoryRouter></QueryClientProvider>)
const D = { academic_year: { id: 3, name: '2027' }, started: true, needs_confirm: true, moved: 0, ready: 75, stuck: 1, not_promoted_count: 1,
  classes: [{ program: { id: 2, name: 'Two' }, group: null, moved: 0, ready: 75, stuck: [{ id: 5, student_id: 'S-5', name: 'Rahim', roll: 4, reason: 'section_full' }] }],
  not_promoted: [{ program: { id: 5, name: 'Five' }, students: [{ id: 6, student_id: 'S-6', name: 'Karim', roll: 2 }] }] }

// D399 YR.1: who moved into the started year, who did not and why; the first time the admin confirms the numbers
describe('year moves (D399)', () => {
  beforeEach(() => { api.get.mockReset(); api.post.mockReset(); i18n.changeLanguage('en') })

  it('shows numbers, reasons and who is not promoted, and applies with the number seen', async () => {
    let data = D
    api.get.mockImplementation(() => Promise.resolve({ data: { data } }))
    api.post.mockImplementation(() => { data = { ...D, needs_confirm: false, moved: 75, ready: 0 }; return Promise.resolve({ data: {} }) })
    let asked
    useUiStore.setState({ openConfirm: (c) => { asked = c; c.onConfirm() } })
    mount()
    expect(await screen.findByText(/ready to move 75 · stuck 1 · not promoted 1/)).toBeInTheDocument()
    expect(screen.getByText('The section is full')).toBeInTheDocument()
    expect(screen.getByText('Karim')).toBeInTheDocument()
    expect(screen.getByRole('link', { name: 'Promote' })).toHaveAttribute('href', '/admin/academic/next-year')
    fireEvent.click(screen.getByRole('button', { name: 'Apply now' }))
    expect(asked.description).toContain('75 students')
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/3/moves', { ready: 75 }))
    expect(await screen.findByText(/Moved 75/)).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Apply now' })).toBeNull()
  })

  it('is not shown when there is nothing to tell', async () => {
    api.get.mockResolvedValue({ data: { data: { ...D, ready: 0, stuck: 0, not_promoted_count: 0, classes: [], not_promoted: [] } } })
    mount()
    await waitFor(() => expect(api.get).toHaveBeenCalled())
    await waitFor(() => expect(screen.queryByTestId('year-moves')).toBeNull())
  })
})
