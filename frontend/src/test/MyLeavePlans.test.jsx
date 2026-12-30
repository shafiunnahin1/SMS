import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import { MyLeave } from '../pages/r3/Hr'
import MyCovers from '../pages/substitution/MyCovers'

// D366 LCR.3: a teacher makes a draft, asks a free teacher for a period, sees the answers and hands the leave in
vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), request: vi.fn() }, bindAuthStore: () => {} }))
const slot = (o) => ({ leave_id: 4, version: '1', source: 'a'.repeat(64), status: 'unassigned', occurrence_date: '2090-01-06', source_start_time: '09:00', source_end_time: '09:45', subject: 'Bangla', batch: 'A', substitute: null, latest_event: 'slot_created', reason_code: null, ...o })
const slots = [slot({ id: 1 }), slot({ id: 2, source_start_time: '10:00', status: 'offered', substitute: { id: 8, name: 'Kadir' } }), slot({ id: 3, occurrence_date: '2090-01-07', status: 'confirmed', substitute: { id: 9, name: 'Asma' } })]
const leave = (status) => ({ id: 4, leave_type: 'Casual', from_date: '2090-01-06', to_date: '2090-01-07', total_days: 2, status })
let rows
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const confirm = async () => { await waitFor(() => expect(useUiStore.getState().confirmModal).toBeTruthy()); const c = useUiStore.getState().confirmModal; await c.onConfirm(); return c }

describe('my leave with its substitutes (D366 LCR.3)', () => {
  beforeEach(() => {
    i18n.changeLanguage('en'); rows = [leave('draft')]
    useInstitutionStore.setState({ modules: ['hr_payroll', 'substitution'] }); useUiStore.setState({ confirmModal: null, toasts: [] })
    for (const k of ['get', 'post', 'request']) api[k].mockReset()
    api.get.mockImplementation((url) => Promise.resolve({ data: url === '/teacher/leave' ? { data: rows, types: [{ id: 2, name: 'Casual', max_days_per_year: 10 }] }
      : { data: url.endsWith('/candidates') ? [{ id: 7, name: 'Bayezid' }] : url.endsWith('/substitution-slots') ? { slots } : [] } }))
    api.post.mockResolvedValue({ data: {} }); api.request.mockResolvedValue({ data: { data: {} } })
  })

  it('shows the periods day by day and asks a free teacher', async () => {
    at(<MyLeave />)
    const periods = await screen.findAllByTestId('plan-period')
    expect(periods).toHaveLength(3)
    expect(screen.getByText('Agreed 1 · no answer yet 1 · open 1')).toBeInTheDocument()
    expect(api.get.mock.calls.some(([u]) => u.endsWith('/candidates'))).toBe(false)          // read only when a period is opened
    fireEvent.click(periods[0].querySelector('button'))
    await screen.findByRole('option', { name: 'Bayezid' })
    fireEvent.change(screen.getByLabelText('Teachers free at that time'), { target: { value: '7' } })
    fireEvent.click(screen.getByRole('button', { name: 'Send request' }))
    await waitFor(() => expect(api.request).toHaveBeenCalledWith(expect.objectContaining({ method: 'put', url: '/hr/leaves/4/substitution-slots/1/nomination', data: { substitute_teacher_id: '7', expected_versions: { slot: '1', source: 'a'.repeat(64) } } })))
    // a refusal is told in the server's words
    api.request.mockRejectedValueOnce({ response: { status: 409, data: { message: 'Not free then' } } })
    fireEvent.click(periods[0].querySelector('button'))
    fireEvent.change(await screen.findByLabelText('Teachers free at that time'), { target: { value: '7' } })
    fireEvent.click(screen.getByRole('button', { name: 'Send request' }))
    await waitFor(() => expect(JSON.stringify(useUiStore.getState().toasts)).toContain('Not free then'))
    fireEvent.click(periods[0].querySelector('button'))
    fireEvent.click(periods[1].querySelector('button'))
    fireEvent.click(await screen.findByRole('button', { name: 'Take the request back' }))
    await confirm()
    expect(api.request).toHaveBeenLastCalledWith(expect.objectContaining({ method: 'delete', url: '/hr/leaves/4/substitution-slots/2/nomination' }))
  })

  it('hands the draft in after saying what is still open, or discards it', async () => {
    at(<MyLeave />)
    const hand = await screen.findByRole('button', { name: 'Hand in' })
    await waitFor(() => expect(hand).toBeEnabled())
    fireEvent.click(hand)
    expect((await confirm()).description).toContain('Open periods: 1, no answer yet: 1')
    expect(api.request).toHaveBeenLastCalledWith({ method: 'patch', url: '/teacher/leave/4/submit', data: {} })
    fireEvent.click(screen.getByRole('button', { name: 'Discard draft' }))
    await confirm()
    expect(api.request).toHaveBeenLastCalledWith({ method: 'patch', url: '/hr/leaves/4/cancel', data: {} })
  })

  it.each([[true, { draft: true }], [false, {}]])('a new request is a draft only with the substitution module (%s)', async (on, more) => {
    useInstitutionStore.setState({ modules: on ? ['substitution'] : [] }); rows = []
    at(<MyLeave />)
    fireEvent.click(await screen.findByRole('button', { name: 'Ask for leave' }))
    await screen.findByRole('option', { name: 'Casual (10 days a year)' })
    fireEvent.change(screen.getByLabelText('Type'), { target: { value: '2' } })
    fireEvent.change(screen.getByLabelText('From'), { target: { value: '2090-01-06' } })
    fireEvent.change(screen.getByLabelText('To'), { target: { value: '2090-01-07' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/teacher/leave', { leave_type_id: '2', from_date: '2090-01-06', to_date: '2090-01-07', ...more }))
    expect(screen.queryByTestId('leave-plan')).toBeNull()
  })

  it('a handed-in leave has no hand-in button; declining asks once', async () => {
    rows = [leave('pending')]
    const base = api.get.getMockImplementation()
    api.get.mockImplementation((url, c) => (url === '/teacher/substitution-offers' ? Promise.resolve({ data: { data: [slot({ id: 5, leave_id: 6, status: 'offered', applicant: 'Karim', substitute: { id: 1, name: 'Me' }, leave_approved: false })] } }) : base(url, c)))
    at(<MyCovers />)
    await screen.findByTestId('leave-plan')
    expect(screen.queryByRole('button', { name: 'Hand in' })).toBeNull()
    fireEvent.click(await screen.findByRole('button', { name: 'Decline' }))
    expect(api.request).not.toHaveBeenCalled()
    await confirm()
    expect(api.request).toHaveBeenCalledWith(expect.objectContaining({ method: 'patch', url: '/hr/leaves/6/substitution-slots/5/decline' }))
  })
})
