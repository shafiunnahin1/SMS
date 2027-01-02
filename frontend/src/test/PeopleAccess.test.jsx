import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import PeopleAccess from '../pages/admin/access/PeopleAccess'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn() }, bindAuthStore: () => {} }))
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PeopleAccess /></MemoryRouter></QueryClientProvider>)
const grants = { groups: { registration: ['students', 'teachers'], exams: ['exams', 'results'], reports: ['reports'] },
  people: [{ user_id: 11, name: 'Karim', role: 'teacher', pages: ['teachers', 'exams', 'results'], access: { teachers: 'view', exams: 'edit', results: 'edit' } },
    { user_id: 31, name: 'Rina', role: 'accountant', pages: [], access: {} }] }
const routes = (url) => Promise.resolve({ data: url === '/admin/page-grants' ? { data: grants }
  : url === '/teachers' ? { data: [{ id: 1, user_id: 11, name: 'Karim' }] } : url === '/admin/staff' ? { data: [{ id: 21, name: 'Office', is_active: true }] } : { data: [] } })
const level = (id) => within(screen.getByTestId(id)).getByRole('combobox')

// D322 ACC.2: the person page is only the person picker and the admin menu with none / view / edit per page
describe('access per person (D322 ACC.2)', () => {
  beforeEach(() => { for (const f of ['get', 'post', 'put', 'patch']) api[f].mockReset(); i18n.changeLanguage('en'); api.get.mockImplementation(routes); api.put.mockResolvedValue({ data: { data: {} } }) })

  it('shows only the picker and the page levels - no teacher switches or departments', async () => {
    at()
    const who = await screen.findByLabelText('Teacher or staff member')
    await waitFor(() => expect(who.querySelectorAll('option')).toHaveLength(4))   // placeholder, Karim, Office, Rina
    expect(screen.queryByTestId('access-all-teachers')).toBeNull()
    fireEvent.change(who, { target: { value: '11' } })
    await screen.findByTestId('page-grants')
    expect(screen.queryByTestId('access-teacher')).toBeNull()
    expect(screen.queryByTestId('access-staff')).toBeNull()
    expect(api.get).not.toHaveBeenCalledWith('/admin/teacher-features')
    expect(level('grant-page-teachers')).toHaveValue('view')
    expect(level('grant-page-students')).toHaveValue('')
    expect(within(screen.getByTestId('grant-group-registration')).getAllByRole('combobox')[0]).toHaveValue('mixed')
    expect(screen.queryByTestId('grant-page-results')).toBeNull()   // rides with exams
  })

  it('sets a group, one page and all pages, and saves pages with their access', async () => {
    at()
    const who = await screen.findByLabelText('Teacher or staff member')
    await waitFor(() => expect(who.querySelectorAll('option')).toHaveLength(4))
    fireEvent.change(who, { target: { value: '31' } })
    await screen.findByTestId('page-grants')
    fireEvent.change(within(screen.getByTestId('grant-group-registration')).getAllByRole('combobox')[0], { target: { value: 'view' } })
    fireEvent.change(level('grant-page-students'), { target: { value: 'edit' } })
    fireEvent.change(within(screen.getByTestId('grant-group-exams')).getByRole('combobox'), { target: { value: 'view' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save pages' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/admin/users/31/page-grants',
      { pages: ['students', 'teachers', 'exams', 'results'], access: { students: 'edit', teachers: 'view', exams: 'view', results: 'view' } }))
    fireEvent.change(who, { target: { value: '11' } })
    await screen.findByTestId('grant-page-teachers')
    fireEvent.change(screen.getByRole('combobox', { name: 'All pages' }), { target: { value: '' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save pages' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/admin/users/11/page-grants', { pages: [], access: {} }))
  })
})
