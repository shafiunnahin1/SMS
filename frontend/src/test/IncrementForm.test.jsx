import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import { Increments, Payroll, Staff } from '../pages/r3/Hr'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={['/admin/hr/increments']}>{el}</MemoryRouter></QueryClientProvider>)
const refused = (status, data) => Object.assign(new Error('refused'), { response: { status, data } })
const toast = vi.fn()

// docs/modules/staff-payroll.md section 3.2: the preview needs payee_types; the form did not ask for them, so the server refused every
// batch and the page said nothing (owner 2026-12-24, "fix the remaining pages")
describe('annual increments form', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en')
    useAuthStore.setState({ role: 'admin', user: { id: 1, role: 'admin' } })
    useUiStore.setState({ addToast: toast, openConfirm: ({ onConfirm }) => onConfirm() })
    api.get.mockResolvedValue({ data: { data: [] } })
  })
  const fill = async (who) => {
    wrap(<Increments />)
    fireEvent.click(await screen.findByRole('button', { name: /Batch increment/ }))
    const select = await screen.findByLabelText('Teacher / staff member')
    expect([...select.options].map(o => o.textContent)).toEqual(['Teachers and staff', 'Teacher', 'Staff'])
    if (who) fireEvent.change(select, { target: { value: who } })
    fireEvent.change(screen.getByLabelText('Percent'), { target: { value: '5' } })
    fireEvent.change(screen.getByLabelText('Effective from'), { target: { value: '2027-01-01' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
  }

  it.each([[null, ['teacher', 'staff']], ['teacher', ['teacher']], ['staff', ['staff']]])('asks for %s and applies the previewed batch', async (who, payees) => {
    api.post.mockResolvedValueOnce({ data: { data: { rows: [], preview_token: 'tok' } } }).mockResolvedValueOnce({ data: { data: [] } })
    await fill(who)
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(2))
    expect(api.post.mock.calls[0]).toEqual(['/hr/increment-batches/preview', { percent: '5', effective_from: '2027-01-01', arrears_policy: 'none', payee_types: payees }])
    expect(api.post.mock.calls[1]).toEqual(['/hr/increment-batches', { preview_token: 'tok' }])
    expect(toast).toHaveBeenCalledWith('Saved')
  })

  it('tells a person who works here by a tick that their own increment is not in the batch', async () => {
    const note = /Your own increment is left out/
    const { unmount } = wrap(<Increments />)
    await screen.findByRole('button', { name: /Batch increment/ })
    expect(screen.queryByText(note)).toBeNull()
    unmount()
    useAuthStore.setState({ role: 'teacher', user: { id: 5, role: 'teacher', admin_pages: ['hr-increments'], admin_page_access: { 'hr-increments': 'edit' } } })
    wrap(<Increments />)
    expect(await screen.findByText(note)).toBeInTheDocument()
  })

  it('a refused preview is shown at its field and nothing is applied', async () => {
    api.post.mockRejectedValueOnce(refused(422, { message: 'Invalid.', errors: { effective_from: ['Choose the first day of a month.'] } }))
    await fill()
    expect(await screen.findByText('Choose the first day of a month.')).toBeInTheDocument()
    expect(api.post).toHaveBeenCalledTimes(1)
    expect(toast).not.toHaveBeenCalled()
  })

  it('a refusal no field can show is told in the words of the server', async () => {
    api.post.mockResolvedValueOnce({ data: { data: { rows: [], preview_token: 'tok' } } })
      .mockRejectedValueOnce(refused(422, { message: 'Invalid.', errors: { preview_token: ['Nobody is due an increment.'] } }))
    await fill()
    await waitFor(() => expect(toast).toHaveBeenCalledWith('Nobody is due an increment.', 'error'))
  })

  it('a refused button of a row says why; what the interceptor already tells is not told twice', async () => {
    api.get.mockResolvedValue({ data: { data: [{ id: 4, month: '2026-12', status: 'draft' }] } })
    api.post.mockRejectedValueOnce(refused(409, { error: 'stale', message: 'The run changed meanwhile.' })).mockRejectedValueOnce(refused(403, { message: 'No.' }))
    wrap(<Payroll />)
    fireEvent.click((await screen.findAllByRole('button', { name: 'Recompute' }))[0])
    await waitFor(() => expect(toast).toHaveBeenCalledWith('The run changed meanwhile.', 'error'))
    fireEvent.click(screen.getAllByRole('button', { name: 'Recompute' })[0])
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(2))
    expect(toast).toHaveBeenCalledTimes(1)
  })

  // the server sends 1 January as "2026-12-31T18:00:00Z": the list said 31 December, and a staff member with a joining date could not be saved
  it('shows the day that was entered, in the list and in the edit form', async () => {
    api.get.mockResolvedValue({ data: { data: [{ id: 3, payee_type: 'staff', payee_id: 2, effective_from: '2026-12-31T18:00:00.000000Z', new_basic: '11000.00', status: 'proposed' }] } })
    const { unmount } = wrap(<Increments />)
    expect(await screen.findAllByText('2027-01-01')).not.toHaveLength(0)
    unmount()
    api.get.mockResolvedValue({ data: { data: [{ id: 2, employee_id: 'E-9', name: 'Karima', designation: 'Clerk', department: null, phone: null, joining_date: '2025-05-31T18:00:00.000000Z', leaving_date: null, status: 'active' }] } })
    api.put.mockResolvedValue({ data: { data: {} } })
    wrap(<Staff />)
    fireEvent.click((await screen.findAllByRole('button', { name: 'Edit' }))[0])
    expect(await screen.findByLabelText('Joining date')).toHaveValue('2025-06-01')
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/hr/staff/2', { name: 'Karima', designation: 'Clerk', department: null, phone: null, joining_date: '2025-06-01', leaving_date: null, status: 'active' }))
  })
})
