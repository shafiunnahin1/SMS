import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import { Leave } from '../pages/r3/Hr'

// D366 (4), (6)-(8) LCR.4: the approver sees the whole plan, keeps or changes it, changes a substitute after the approval, and enters a leave asked for by phone
vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), request: vi.fn(), patch: vi.fn() }, bindAuthStore: () => {} }))
const slot = (o) => ({ leave_id: 4, version: '1', source: 'a'.repeat(64), status: 'unassigned', occurrence_date: '2090-01-06', source_start_time: '09:00', source_end_time: '09:45', subject: 'Bangla', batch: 'A', original_teacher: 'Karim', substitute: null, latest_event: 'slot_created', reason_code: null, ...o })
const kadir = { id: 8, name: 'Kadir' }, asma = { id: 9, name: 'Asma' }, free = { id: 7, name: 'Bayezid' }
const slots = [slot({ id: 1, routine_id: 11, status: 'confirmed', substitute: asma }), slot({ id: 2, routine_id: 12, status: 'offered', substitute: kadir, source_start_time: '10:00' }), slot({ id: 3, routine_id: 13, occurrence_date: '2090-01-07' }), slot({ id: 6, routine_id: 14, occurrence_date: '2020-01-06' })]
const leave = (o) => ({ id: 4, user_id: 30, name: 'Karim', leave_type: 'Casual', reason: 'Family', from_date: '2090-01-06', to_date: '2090-01-07', total_days: 2, status: 'pending', ...o })
let leaves
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><Leave /></MemoryRouter></QueryClientProvider>)

describe('the approver and the substitutes (D366 LCR.4)', () => {
  beforeEach(() => {
    i18n.changeLanguage('en'); leaves = [leave()]
    useAuthStore.setState({ role: 'admin', user: { id: 1, role: 'admin' } }); useInstitutionStore.setState({ modules: ['hr_payroll', 'substitution'] }); useUiStore.setState({ toasts: [], confirmModal: null })
    for (const k of ['get', 'post', 'request']) api[k].mockReset()
    api.get.mockImplementation((url, c) => Promise.resolve({ data: { data: url === '/hr/leaves' ? leaves.filter(l => !c?.params?.status || l.status === c.params.status)
      : url === '/hr/leave-types' ? [{ id: 2, name: 'Casual' }] : url === '/teachers' ? [{ id: 3, user_id: 30, name: 'Karim' }, { id: 5, user_id: 1, name: 'Myself' }] : url === '/hr/staff' ? [{ id: 7, name: 'Office' }]
        : url.endsWith('/substitution-slots') ? { leave: leaves[0], occurrence_scope: 'b'.repeat(64), slots }
          : url === '/hr/leaves/cover-plan' ? { periods: [slot({ routine_id: 11 }), slot({ routine_id: 13, occurrence_date: '2090-01-07' })] }
            : url.endsWith('/candidates') ? [free, asma] : [] } }))
    api.post.mockResolvedValue({ data: { data: {} } }); api.request.mockResolvedValue({ data: { data: {} } })
  })

  it('shows who agreed, who has not answered and what is open, and approves with one change', async () => {
    at()
    const card = await screen.findByTestId('leave-cover-approval')
    expect(card).toHaveTextContent('Agreed 1 · no answer yet 1 · open 2'); expect(card).toHaveTextContent('Casual · Family')
    const rows = within(card).getAllByTestId('period-choice')
    expect(rows.map(r => r.querySelector('select')?.value)).toEqual([undefined, '9', '8', ''])           // a period that has begun is not chosen any more
    expect(rows[1]).toHaveTextContent('Agreed; stays.'); expect(rows[2]).toHaveTextContent('the request stays open')
    await waitFor(() => expect(rows[3].querySelectorAll('option')).toHaveLength(3))
    fireEvent.change(rows[3].querySelector('select'), { target: { value: '7' } })
    expect(rows[3]).toHaveTextContent('Gets the class at once and is told.')
    api.request.mockImplementation(() => { leaves = [leave({ status: 'approved' })]; return Promise.resolve({ data: { data: {}, cover_gaps: [{ routine_id: 13, occurrence_date: '2090-01-07', reason: 'target_busy' }] } }) })
    fireEvent.click(within(card).getByRole('button', { name: 'Approve with these choices' }))
    await waitFor(() => expect(api.request).toHaveBeenCalledWith(expect.objectContaining({ url: '/hr/leaves/4/approve', data: { expected_versions: { occurrence_scope: 'b'.repeat(64) },
      cover_choices: [{ routine_id: 11, occurrence_date: '2090-01-06', substitute_teacher_id: 9 }, { routine_id: 12, occurrence_date: '2090-01-06', substitute_teacher_id: 8 }, { routine_id: 13, occurrence_date: '2090-01-07', substitute_teacher_id: 7 }] } })))
    // the approved leave is gone from the panel, what stayed open is still told
    await waitFor(() => expect(screen.queryByTestId('leave-cover-approval')).toBeNull())
    expect(screen.getByTestId('cover-gaps')).toHaveTextContent('Karim: 1')
  })

  it('changes a substitute of an approved leave on the same page, with a reason', async () => {
    leaves = [leave({ status: 'approved' })]
    at()
    fireEvent.click((await screen.findAllByRole('button', { name: 'Class cover' }))[0])
    const card = (await screen.findAllByTestId('cover-slot'))[0]
    await within(card).findByRole('option', { name: 'Bayezid' })
    fireEvent.change(card.querySelector('select'), { target: { value: '7' } })
    fireEvent.change(within(card).getByLabelText('Reason'), { target: { value: 'Asma is needed elsewhere' } })
    fireEvent.click(within(card).getByRole('button', { name: 'Give the class' }))
    await waitFor(() => expect(api.request).toHaveBeenCalledWith(expect.objectContaining({ method: 'put', url: '/hr/leaves/4/substitution-slots/1/offer', data: expect.objectContaining({ substitute_teacher_id: '7', reason: 'Asma is needed elsewhere' }) })))
    expect(within(screen.getAllByTestId('cover-slot')[3]).queryByRole('button')).toBeNull()                 // it has begun
  })

  it('enters a leave asked for by phone with its substitutes in one step', async () => {
    leaves = []
    at()
    fireEvent.click(await screen.findByRole('button', { name: 'New leave' }))
    const box = await screen.findByRole('dialog')
    await within(box).findByRole('option', { name: 'Karim' }); await within(box).findByRole('option', { name: 'Casual' })
    expect(within(box).queryByRole('option', { name: 'Myself' })).toBeNull()                               // nobody enters their own
    const set = (label, value) => fireEvent.change(within(box).getByLabelText(label), { target: { value } })
    set('Teacher / staff member', 'teacher:30'); set('Type', '2'); set('From', '2090-01-06'); set('To', '2090-01-07'); set('Where will you stay during the leave (optional)', ' Village road 5 ')
    expect(within(box).queryByTestId('entry-periods')).toBeNull()
    fireEvent.click(within(box).getByRole('checkbox'))
    await waitFor(() => expect(within(box).getAllByRole('option', { name: 'Bayezid' })).toHaveLength(2))
    fireEvent.change(within(box).getAllByLabelText('Substitute teacher')[0], { target: { value: '7' } })
    fireEvent.click(within(box).getByRole('button', { name: 'Save as approved' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/hr/leaves', { user_id: 30, leave_type_id: '2', from_date: '2090-01-06', to_date: '2090-01-07', leave_address: 'Village road 5', approve: true,
      cover_choices: [{ routine_id: 11, occurrence_date: '2090-01-06', substitute_teacher_id: 7 }, { routine_id: 13, occurrence_date: '2090-01-07', substitute_teacher_id: null }] }, { headers: { 'Idempotency-Key': expect.any(String) } }))
    await waitFor(() => expect(screen.queryByRole('dialog')).toBeNull())
  })

  it('shows the days the person has, has used and has left, in this year and in the year of the leave (D393 LVF.1)', async () => {
    const base = api.get.getMockImplementation()
    api.get.mockImplementation((url, c) => (url === '/hr/leaves/balance' ? Promise.resolve({ data: { data: [{ leave_type_id: 2, name: 'Casual', year: c.params.year, allowed: 10, used: 3, remaining: 7, pending: 2 }, { leave_type_id: 3, name: 'Sick', year: c.params.year, allowed: 14, used: 1, remaining: 13, pending: 0 }] } }) : base(url, c)))
    leaves = [leave(), leave({ id: 5, user_id: null, staff_id: 7, name: 'Office' })]
    at()
    const card = await screen.findByTestId('leave-cover-approval')
    const tables = await within(card).findAllByTestId('leave-balance')
    expect(tables).toHaveLength(2); expect(tables[1]).toHaveTextContent('2090')
    expect(within(tables[1]).getAllByRole('row').map(r => r.textContent)).toEqual(['TypeAllowedUsedLeftWaiting', 'Casual10372', 'Sick141130', 'Total used4'])
    const buttons = await screen.findAllByRole('button', { name: 'Leave days' })
    fireEvent.click(buttons[1])                                                                           // a staff member has it in the list
    const box = await screen.findByRole('dialog')
    await within(box).findAllByTestId('leave-balance')
    expect(api.get).toHaveBeenCalledWith('/hr/leaves/balance', { params: { type: 'staff', id: 7, year: 2090 } })
  })

  it('shows where the person stays, in the plan and by a button of the list (D393 LVF.2)', async () => {
    leaves = [leave({ leave_address: 'Village road 5' }), leave({ id: 5, user_id: null, staff_id: 7, name: 'Office' })]
    at()
    const card = await screen.findByTestId('leave-cover-approval')
    expect(await within(card).findByText('Village road 5')).toBeInTheDocument()
    const buttons = await screen.findAllByRole('button', { name: 'Address during leave' })
    expect(new Set(buttons.map(b => b.closest('tr, li').textContent.includes('Office')))).toEqual(new Set([false]))   // none where no address was given
    fireEvent.click(buttons[0])
    expect(within(await screen.findByRole('dialog')).getByText('Village road 5')).toBeInTheDocument()
  })

  it('leaves out the own leave, and everything about substitutes without the module', async () => {
    useAuthStore.setState({ user: { id: 30, role: 'admin' } })
    const { unmount } = at()
    await screen.findAllByText('Karim')
    expect(screen.queryByTestId('leave-cover-approval')).toBeNull()
    unmount(); api.get.mockClear(); useAuthStore.setState({ user: { id: 1, role: 'admin' } }); useInstitutionStore.setState({ modules: ['hr_payroll'] })
    at()
    await screen.findAllByText('Karim')
    expect(api.get.mock.calls.some(([u]) => u.includes('substitution'))).toBe(false)
  })
})
