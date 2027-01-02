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
const rows = [{ id: 1, student: { id: 5, student_id: 'S-5', name: 'Rahim' }, program: { id: 2, name: 'Seven' }, group: null, source: 'promotion', roll_no: null, batch: null, status: 'waiting', now: { program: 'Six', batch: 'A', roll_no: 3 } }]

// D300 AY.2: next year's students - list, promotion by the principal from a current-year section
describe('next academic year (D300)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en'); useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} }); useAuthStore.setState({ user: { role: 'admin' } }) })

  it('lists the coming year and promotes picked students', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data:
      u === '/academic/years' ? years : u === '/programs' ? [{ id: 2, name: 'Seven', has_groups: false }] : u === '/academic/years/8/students' ? rows
        : u === '/batches' ? [{ id: 4, name: 'A', program: { name: 'Six' } }] : u === '/batches/4/students' ? [{ student_id: 5, name: 'Rahim', roll_no: 3 }, { student_id: 6, name: 'Karim', roll_no: 4 }] : [] } }))
    api.post.mockResolvedValue({ data: { data: { promoted: 1, skipped: [] } } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><NextYear /></MemoryRouter></QueryClientProvider>)
    expect(await screen.findByLabelText('Academic year')).toHaveValue('8')
    expect((await screen.findAllByText('Rahim')).length).toBeGreaterThan(0)
    fireEvent.change(screen.getAllByRole('combobox')[1], { target: { value: '2' } })
    fireEvent.click(await screen.findByRole('button', { name: /Promote$/ }))
    const from = await screen.findByLabelText(/Current year/)
    await waitFor(() => expect(from.querySelectorAll('option').length).toBeGreaterThan(1))
    fireEvent.change(from, { target: { value: '4' } })
    fireEvent.click(await screen.findByText('Karim'))
    fireEvent.click(screen.getByRole('button', { name: 'Promote 1' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/8/promote', { program_id: 2, group_id: null, student_ids: [6] }))
  })

  // D317 (C)(a): a paid place without promotion gets a special promotion with a reason
  it('gives a special promotion with a reason', async () => {
    const paid = [{ ...rows[0], source: 'admission', status: 'pending_paid', promoted_at: null, promotion_kind: null }]
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? years : u === '/programs' ? [{ id: 2, name: 'Seven' }] : u === '/academic/years/8/students' ? paid : [] } }))
    api.post.mockResolvedValue({ data: { data: {} } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><NextYear /></MemoryRouter></QueryClientProvider>)
    fireEvent.click((await screen.findAllByRole('button', { name: 'Special promotion' }))[0])
    const save = screen.getByRole('button', { name: 'Give special promotion' })
    expect(save).toBeDisabled()
    fireEvent.change(screen.getByLabelText('Reason'), { target: { value: 'Ill on exam day' } })
    fireEvent.click(save)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/8/students/5/special-promote', { reason: 'Ill on exam day' }))
  })

  // D399 YR.1: promotions into the year that has started take the students of the year before it
  it('opens the current year while its promotions are due and offers the sections of the year before', async () => {
    const ys = [{ id: 9, name: '2028', is_current: false, start_date: '2098-01-01', end_date: '2098-12-31' }, { id: 8, name: '2027', is_current: true, promotions_due: true, start_date: '2097-01-01', end_date: '2097-12-31' },
      { id: 7, name: '2026', is_current: false, start_date: '2026-01-01', end_date: '2026-12-31' }, { id: 6, name: '2025', is_current: false, start_date: '2025-01-01', end_date: '2025-12-31' }]
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? ys : u === '/programs' ? [{ id: 2, name: 'Seven' }] : [] } }))
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><NextYear /></MemoryRouter></QueryClientProvider>)
    expect(await screen.findByLabelText('Academic year')).toHaveValue('8')
    await screen.findByRole('option', { name: 'Seven' })
    fireEvent.change(screen.getAllByRole('combobox')[1], { target: { value: '2' } })
    fireEvent.click(await screen.findByRole('button', { name: /Promote$/ }))
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/batches', { params: { academic_year_id: 7 } }))
  })

  // D317 (E): each row's state and due, with filters
  it('shows states and dues and filters them', async () => {
    const list = [{ ...rows[0], status: 'confirmed', due: '900.00' }, { ...rows[0], id: 2, student: { id: 6, student_id: 'S-6', name: 'Karim' }, status: 'promoted_awaiting_admission', due: '0.00' },
      { ...rows[0], id: 3, student: { id: 7, student_id: 'S-7', name: 'Salma' }, status: 'pending_paid', due: '0.00' }]
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? years : u === '/programs' ? [{ id: 2, name: 'Seven' }] : u === '/academic/years/8/students' ? list : [] } }))
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><NextYear /></MemoryRouter></QueryClientProvider>)
    expect((await screen.findAllByText('Karim')).length).toBeGreaterThan(0)
    expect(screen.getAllByText('Promoted, admission due').length).toBeGreaterThan(1)
    expect(document.body.textContent).toContain('900.00')
    fireEvent.change(screen.getByLabelText('State'), { target: { value: 'pending_paid' } })
    expect(screen.queryAllByText('Karim')).toHaveLength(0)
    expect(screen.getAllByText('Salma').length).toBeGreaterThan(0)
    fireEvent.change(screen.getByLabelText('State'), { target: { value: '' } })
    fireEvent.click(screen.getByLabelText('Only those with a due'))
    expect(screen.queryAllByText('Salma')).toHaveLength(0)
    expect(screen.getAllByText('Rahim').length).toBeGreaterThan(0)
  })
  // YE.2 (D337 (5)): a teacher with the page ticked "edit" sees the admin actions; "view" does not
  it('shows special promotion and cancel to an edit grant, not to a view grant', async () => {
    const paid = [{ ...rows[0], source: 'admission', status: 'pending_paid', promoted_at: null, promotion_kind: null }]
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? years : u === '/programs' ? [{ id: 2, name: 'Seven' }] : u === '/academic/years/8/students' ? paid : [] } }))
    const view = (access) => {
      useAuthStore.setState({ user: { role: 'teacher', admin_pages: ['next-year'], admin_page_access: { 'next-year': access } } })
      return render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={['/admin/academic/next-year']}><NextYear /></MemoryRouter></QueryClientProvider>)
    }
    const a = view('edit')
    expect((await screen.findAllByRole('button', { name: 'Special promotion' })).length).toBeGreaterThan(0)
    a.unmount()
    view('view')
    expect((await screen.findAllByText('Rahim')).length).toBeGreaterThan(0)
    expect(screen.queryByRole('button', { name: 'Special promotion' })).toBeNull()
  })
  // YE.2 fix (owner 2026-12-15): a student already promoted into the year is shown as placed, not offered or picked by "all"
  it('does not offer an already promoted student again', async () => {
    const done = [{ ...rows[0], promoted_at: '2026-12-01T00:00:00Z' }]
    api.get.mockImplementation((u) => Promise.resolve({ data: { data:
      u === '/academic/years' ? years : u === '/programs' ? [{ id: 2, name: 'Seven', has_groups: false }] : u === '/academic/years/8/students' ? done
        : u === '/batches' ? [{ id: 4, name: 'A', program: { name: 'Six' } }] : u === '/batches/4/students' ? [{ student_id: 5, name: 'Rahim', roll_no: 3 }, { student_id: 6, name: 'Karim', roll_no: 4 }] : [] } }))
    api.post.mockResolvedValue({ data: { data: { promoted: 1, skipped: [] } } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><NextYear /></MemoryRouter></QueryClientProvider>)
    expect(await screen.findByLabelText('Academic year')).toHaveValue('8')
    fireEvent.change(screen.getAllByRole('combobox')[1], { target: { value: '2' } })
    fireEvent.click(await screen.findByRole('button', { name: /Promote$/ }))
    const from = await screen.findByLabelText(/Current year/)
    await waitFor(() => expect(from.querySelectorAll('option').length).toBeGreaterThan(1))
    fireEvent.change(from, { target: { value: '4' } })
    expect(await screen.findByText('Already placed: Seven')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'All' }))
    fireEvent.click(screen.getByRole('button', { name: 'Promote 1' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/8/promote', { program_id: 2, group_id: null, student_ids: [6] }))
  })
  // YE.2 fix (owner 2026-12-15): no special promotion for a confirmed place or a newcomer with no current class
  it('offers special promotion only where a promotion is still due', async () => {
    const list = [{ ...rows[0], source: 'admission', status: 'confirmed', promoted_at: null, now: null },
      { ...rows[0], id: 2, student: { id: 6, student_id: 'S-6', name: 'Karim' }, source: 'admission', status: 'waiting', promoted_at: null, now: null },
      { ...rows[0], id: 3, student: { id: 7, student_id: 'S-7', name: 'Salma' }, source: 'admission', status: 'pending_paid', promoted_at: null }]
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? years : u === '/programs' ? [{ id: 2, name: 'Seven' }] : u === '/academic/years/8/students' ? list : [] } }))
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><NextYear /></MemoryRouter></QueryClientProvider>)
    expect((await screen.findAllByText('Salma')).length).toBeGreaterThan(0)
    // the list is drawn once per layout (cards and table): one button per drawing, only on Salma's row
    expect(screen.getAllByRole('button', { name: 'Special promotion' })).toHaveLength(screen.getAllByText('Salma').length)
  })
})
