import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import GeneralSettings from '../pages/admin/settings/GeneralSettings'
import Subjects from '../pages/admin/academic/Subjects'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const general = { fee_proration: 'none', use_gpa: true, student_portal: true, use_programs: true, roll_scope: 'section', fees: { block_admit_card: false, block_result: false, block_threshold: { mode: 'amount', value: '1000' }, block_message: null } }

// D296 GRP.3 / GRP.5: a group subject is picked only for a class with groups; the roll numbering can run across a group
describe('group subjects and roll numbering (D296)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en'); useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} }) })

  it('saves one roll sequence across the group', async () => {
    api.get.mockResolvedValue({ data: { data: general } })
    api.put.mockResolvedValue({ data: { data: general } })
    at(<GeneralSettings />)
    await waitFor(() => expect(screen.getByLabelText('Amount (Tk)')).toHaveValue('1000'))
    fireEvent.change(screen.getByLabelText('Roll numbering'), { target: { value: 'group' } })
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/admin/settings/general', expect.objectContaining({ roll_scope: 'group' })))
  })

  it('offers a group for a subject only in a class with groups', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/programs' ? [{ id: 1, name: '১০ম', has_groups: true }, { id: 2, name: '৮ম', has_groups: false }]
      : u === '/academic-groups' ? [{ id: 7, name: 'বিজ্ঞান' }] : [] } }))
    api.post.mockResolvedValue({ data: { data: { id: 5 } } })
    at(<Subjects />)
    fireEvent.click(await screen.findByRole('button', { name: /Add/ }))
    const program = document.querySelector('form [name=program_id]')
    await screen.findAllByRole('option', { name: '৮ম' })
    fireEvent.change(program, { target: { value: '2' } })
    expect(screen.queryByText('Group')).toBeNull()
    fireEvent.change(program, { target: { value: '1' } })
    expect(await screen.findByText('Group')).toBeInTheDocument()
    const group = await screen.findByRole('checkbox', { name: 'বিজ্ঞান' })   // D308: groups are ticked (one or more)
    fireEvent.click(group)
    fireEvent.change(document.querySelector('form [name=name]'), { target: { value: 'Physics' } })
    fireEvent.submit(group.closest('form'))
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    expect(api.post.mock.calls[0][1]).toMatchObject({ program_id: '1', name: 'Physics', group_id: 7, group_ids: [7] })
  })
})
