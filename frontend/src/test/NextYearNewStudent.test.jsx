import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import { useAuthStore } from '../store/authStore'
import NextYear from '../pages/admin/academic/NextYear'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const years = [{ id: 8, name: '2099', is_current: false, end_date: '2099-12-31' }, { id: 7, name: '2026', is_current: true, end_date: '2098-12-31' }]

// D332 NYA.4: the Admit dialog has a new-student form with an optional roll and referrer
describe('next year new admission form (D332)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en'); useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} }); useAuthStore.setState({ user: { role: 'admin' } }) })

  it('admits a new student directly with a roll and a referrer', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? years : u === '/programs' ? [{ id: 2, name: 'Play', has_groups: false }]
      : u === '/academic/referrers' ? [{ id: 31, name: 'Teacher One', role: 'teacher' }] : [] } }))
    api.post.mockResolvedValue({ data: { data: {} } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><NextYear /></MemoryRouter></QueryClientProvider>)
    expect(await screen.findByLabelText('Academic year')).toHaveValue('8')
    await waitFor(() => expect(screen.getAllByRole('combobox')[1].querySelectorAll('option').length).toBeGreaterThan(1))
    fireEvent.change(screen.getAllByRole('combobox')[1], { target: { value: '2' } })
    fireEvent.click(await screen.findByRole('button', { name: /^Admit$/ }))
    fireEvent.click(await screen.findByRole('button', { name: 'New admission form' }))
    // D335 FAF.1: the full admission form (sent as a form with the photo), with this year's roll and referrer
    expect(document.querySelector('[data-section=parents]')).not.toBeNull()   // the full form's parents section
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'New Child' } })
    fireEvent.change(screen.getByLabelText('Gender'), { target: { value: 'female' } })
    fireEvent.change(screen.getByLabelText('Religion'), { target: { value: 'islam' } })
    fireEvent.change(screen.getByLabelText('Roll'), { target: { value: '4' } })
    fireEvent.click(screen.getByLabelText('Referred by someone'))
    const who = await screen.findByLabelText('Referred by')
    await waitFor(() => expect(who.querySelectorAll('option').length).toBeGreaterThan(1))
    fireEvent.change(who, { target: { value: '31' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    const [url, form] = api.post.mock.calls[0]
    expect(url).toBe('/academic/years/8/new-student')
    expect([form.get('name'), form.get('gender'), form.get('religion'), form.get('program_id'), form.get('roll_no'), form.get('referred_by')])
      .toEqual(['New Child', 'female', 'islam', '2', '4', '31'])
  })
})
