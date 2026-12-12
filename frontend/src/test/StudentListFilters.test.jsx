import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import StudentList from '../pages/admin/students/StudentList'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))

const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const PROGRAMS = [{ id: 3, name: 'Class Nine' }, { id: 4, name: 'Class Ten' }]
const BATCHES = [{ id: 7, name: 'Science', program: { id: 3, name: 'Class Nine' } }, { id: 8, name: 'A', program: { id: 4, name: 'Class Ten' } }]
const STUDENTS = [{ id: 1, name: 'Fixture One', student_id: 'S-1', program: { id: 3, name: 'Class Nine' }, batch: { id: 7, name: 'Science' }, roll_no: 1, admission_complete: true }]

// Owner (2026-12-10): the student list showed only the section ("Science", "A"); it now shows the class too and filters by both.
describe('student list: class and section', () => {
  beforeEach(() => {
    api.get.mockReset()
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: { role: 'admin' } })
    api.get.mockImplementation((u, cfg) => Promise.resolve({ data: u === '/programs' ? { data: PROGRAMS }
      : u === '/batches' ? { data: cfg?.params?.program_id ? BATCHES.filter(b => String(b.program.id) === String(cfg.params.program_id)) : BATCHES }
      : { data: STUDENTS, meta: { current_page: 1, last_page: 1 } } }))
  })

  it('shows the class beside the section', async () => {
    at(<StudentList />)
    const table = await screen.findByRole('table')
    const row = (await within(table).findByText('Fixture One')).closest('tr')
    expect(row.textContent).toContain('Class Nine')
    expect(row.textContent).toContain('Science')
  })

  it('filters by class, then by a section of that class', async () => {
    at(<StudentList />)
    await screen.findByRole('table')
    await waitFor(() => expect(screen.getByTestId('program-filter').querySelectorAll('option')).toHaveLength(3))
    fireEvent.change(screen.getByTestId('program-filter'), { target: { value: '3' } })
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/students', { params: expect.objectContaining({ program_id: '3', batch_id: undefined }) }))
    await waitFor(() => expect([...screen.getByTestId('batch-filter').querySelectorAll('option')].map(o => o.value)).toEqual(['', '7']))
    fireEvent.change(screen.getByTestId('batch-filter'), { target: { value: '7' } })
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/students', { params: expect.objectContaining({ program_id: '3', batch_id: '7', page: 1 }) }))
    // changing the class clears the section
    fireEvent.change(screen.getByTestId('program-filter'), { target: { value: '4' } })
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/batches', { params: { program_id: '4' } }))
    expect(screen.getByTestId('batch-filter').value).toBe('')
  })
})
