import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import BatchForm from '../features/academic/BatchForm'
import GroupsCard from '../features/academic/GroupsCard'
import { batchLabel } from '../lib/batchLabel'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const PROGRAMS = [{ id: 1, name: '১০ম', has_groups: true }, { id: 2, name: '৮ম', has_groups: false }]
const GROUPS = [{ id: 7, name: 'বিজ্ঞান', is_active: true }, { id: 8, name: 'মানবিক', is_active: true }]

// D296: class -> group -> section
describe('class, group and section (D296)', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en')
    useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/programs' ? PROGRAMS : u === '/academic-groups' ? GROUPS : [] } }))
    api.post.mockResolvedValue({ data: { data: { id: 3 } } })
  })

  it('names a section the same way everywhere, leaving out what is missing', () => {
    expect(batchLabel({ name: 'A', program: { name: '১০ম' }, group: { name: 'বিজ্ঞান' } })).toBe('১০ম — বিজ্ঞান — A')
    expect(batchLabel({ name: '', program: { name: '১০ম' }, group: { name: 'বিজ্ঞান' } })).toBe('১০ম — বিজ্ঞান')
    expect(batchLabel({ name: 'ক', program: { name: '৮ম' } })).toBe('৮ম — ক')
    expect(batchLabel({ name: 'ক', program: { name: '৮ম' } }, { withProgram: false })).toBe('ক')
    expect(batchLabel({ label: 'server label', name: 'x' })).toBe('server label')
  })

  it('asks for a group only in a class with groups, and the name may then be empty', async () => {
    wrap(<BatchForm onDone={() => {}} onCancel={() => {}} />)
    await screen.findByRole('option', { name: '৮ম' })
    const program = document.querySelector('[name=program_id]')
    fireEvent.change(program, { target: { value: '2' } })
    expect(screen.queryByLabelText('Group')).toBeNull()
    fireEvent.change(program, { target: { value: '1' } })
    const group = await screen.findByLabelText('Group')
    await screen.findByRole('option', { name: 'বিজ্ঞান' })
    fireEvent.change(group, { target: { value: '7' } })
    fireEvent.submit(group.closest('form'))
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    expect(api.post.mock.calls[0][1]).toMatchObject({ program_id: '1', group_id: '7', name: null })
  })

  it('lists groups, adds the institutions own and switches one off', async () => {
    api.put.mockResolvedValue({ data: {} })
    wrap(<GroupsCard />)
    await screen.findAllByText('বিজ্ঞান')
    fireEvent.change(screen.getByLabelText('New group name'), { target: { value: 'সাধারণ' } })
    fireEvent.click(screen.getByRole('button', { name: 'Add' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic-groups', { name: 'সাধারণ' }))
    fireEvent.click(screen.getAllByRole('button', { name: 'Switch off' })[0])
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/academic-groups/7', { is_active: false }))
  })
})
