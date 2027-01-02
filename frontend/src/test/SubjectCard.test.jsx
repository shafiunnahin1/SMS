import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import Subjects from '../pages/admin/academic/Subjects'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)

// D309: every subject row/card shows all its details (groups, 4th subject, code, class, marks)
describe('subject card details (D309)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en'); useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} }) })

  it('names the groups, the class and the 4th-subject mark', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/programs' ? [{ id: 1, name: 'Class 9', has_groups: true }]
      : u === '/academic-groups' ? [{ id: 7, name: 'Science' }, { id: 8, name: 'Business' }]
      : u === '/subjects' ? [
        { id: 1, name: 'Higher Math', program: { id: 1, name: 'Class 9' }, code: '126', full_marks: 100, pass_marks: 33, group_ids: [7, 8], is_optional: true },
        { id: 2, name: 'Bangla', program: { id: 1, name: 'Class 9' }, code: null, full_marks: 100, pass_marks: 33, group_ids: [], is_optional: false },
      ] : [] } }))
    at(<Subjects />)
    expect((await screen.findAllByText('Group: Science, Business')).length).toBeGreaterThan(0)
    expect(screen.getAllByText('Group: Every group (common subject)').length).toBeGreaterThan(0)
    expect(screen.getAllByText('Code: 126').length).toBeGreaterThan(0)
    expect(screen.getAllByText('Optional (4th) subject').length).toBeGreaterThan(0)
    expect(screen.getAllByText('Science, Business').length).toBeGreaterThan(0)
  })
})
