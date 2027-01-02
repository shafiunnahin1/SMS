import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import ExamFolders from '../pages/admin/exams/ExamFolders'
import { buildNav } from '../nav/menu'
import { grantedPaths } from '../features/admin-panel/adminPanel'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (path) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter initialEntries={[path]}><Routes><Route path="/admin/exams" element={<ExamFolders />} />
    <Route path="/admin/exams/groups/:id" element={<p>group page</p>} /><Route path="/admin/exams/:id" element={<p>exam page</p>} /></Routes></MemoryRouter></QueryClientProvider>)
const groups = { data: [{ id: 3, name: 'Term 1', academic_year: 2026, exams_count: 7, programs: [{ id: 1, name: 'Class 5' }] },
  { id: 4, name: 'Annual', academic_year: 2025, exams_count: 2, programs: [] }], old_exams: 1, suggestions: [] }
const old = [{ id: 9, name: 'Old weekly', academic_year: 2026, exam_type: 'class_test', status: 'completed', program_id: 1, program: { id: 1, name: 'Class 5' }, exam_group_id: null }]

// D323 EXM.1: one exams page as folders - year > exam group > class > exam; the old group-less exams keep a folder in their year
describe('exam folders (D323)', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en'); useAuthStore.setState({ user: { role: 'admin' } })
    useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} })
    api.get.mockImplementation((u) => Promise.resolve({ data: u === '/exam-groups' ? groups : { data: old } }))
  })

  it('walks year > group and year > old exams > class > exam', async () => {
    at('/admin/exams')
    const years = await screen.findAllByTestId('exam-folder')
    expect(years.map(y => y.textContent)).toEqual([expect.stringContaining('2026'), expect.stringContaining('2025')])
    expect(api.get).toHaveBeenCalledWith('/exams', { params: { exam_group_id: 'none' } })
    fireEvent.click(years[0].querySelector('button'))
    expect(await screen.findByText('Term 1')).toBeInTheDocument()
    expect(screen.queryByText('Annual')).toBeNull()                    // another year's group stays in its year
    fireEvent.click(document.querySelector('[data-folder="old"]'))
    fireEvent.click((await screen.findAllByTestId('exam-folder'))[0].querySelector('button'))
    fireEvent.click((await screen.findByTestId('exam-file')).querySelector('button'))
    expect(await screen.findByText('exam page')).toBeInTheDocument()
  })

  it('opens a group page from its folder', async () => {
    at('/admin/exams?year=2026')
    fireEvent.click((await screen.findByText('Term 1')).closest('button'))
    expect(await screen.findByText('group page')).toBeInTheDocument()
  })

  it('has one exams item in the menu and an older results grant still opens it', () => {
    const nav = buildNav('admin', { modules: ['exams'], release: 'R7', roles: ['admin'] })
    const items = nav.flatMap(i => i.children ?? [i]).map(i => i.path)
    expect(items.filter(p => p?.startsWith('/admin/exams'))).toEqual(['/admin/exams'])
    expect(grantedPaths(['results'])).toEqual(['/admin/exams'])
  })
})
