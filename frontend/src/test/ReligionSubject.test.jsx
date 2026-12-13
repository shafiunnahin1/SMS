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

// D314 REL.1: a religion subject says whose it is on its card
describe('religion subject card (D314)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en'); useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} }) })

  it('names the religion of a religion subject only', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/programs' ? [{ id: 1, name: 'Class 8', has_groups: false }]
      : u === '/subjects' ? [
        { id: 1, name: 'Islam Education', program: { id: 1, name: 'Class 8' }, code: '111', full_marks: 100, pass_marks: 33, group_ids: [], is_optional: false, religion: 'islam' },
        { id: 2, name: 'Bangla', program: { id: 1, name: 'Class 8' }, code: null, full_marks: 100, pass_marks: 33, group_ids: [], is_optional: false, religion: null },
      ] : [] } }))
    at(<Subjects />)
    expect((await screen.findAllByText('For Islam students')).length).toBeGreaterThan(0)
    expect(screen.queryByText('For Hindu students')).toBeNull()
  })
})
