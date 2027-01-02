import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import { useStaffDepartmentStore } from '../store/staffDepartmentStore'
import Training from '../pages/cpd/Training'
import MyTraining from '../pages/cpd/MyTraining'
import { StaffTraining } from '../pages/staff/StaffCampus'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (path, el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[path]}>{el}</MemoryRouter></QueryClientProvider>)
const prog = { id: 5, title: 'ICT in Classroom', provider: 'NAEM', type: 'workshop', start_date: '2026-11-10', end_date: '2026-11-12', duration_hours: 18, venue: 'Dhaka', cost: '1500.50', funded_by: 'institution', planned_count: 1, completed_count: 0 }
const rinaRow = { id: 11, teacher_id: 1, teacher_name: 'Rina', status: 'planned', completed_date: null, duration_hours: null, self_reported: false, certificate_url: null, title: 'ICT in Classroom' }
const selfRow = { id: 12, teacher_id: 1, teacher_name: 'Rina', status: 'completed', completed_date: '2026-11-20', duration_hours: 4, self_reported: true, certificate_url: null, title: 'Online Bangla course' }
const data = (u) => u === '/training-programs' ? [prog] : u === '/training-programs/5' ? { ...prog, trainings: [rinaRow] }
  : u === '/hr/cpd-report' ? { teachers: [{ teacher_id: 1, name: 'Rina', trainings: 1, hours: 4 }, { teacher_id: 2, name: 'Kamal', trainings: 0, hours: 0 }], total_hours: 4, total_trainings: 1 }
  : u === '/teachers/1/trainings' ? { teacher: { id: 1, name: 'Rina' }, total_hours: 4, completed_count: 1, trainings: [selfRow] }
  : u === '/teacher/trainings' ? { teacher: { id: 1, name: 'Rina' }, total_hours: 22, completed_count: 2, trainings: [selfRow] } : []

// D244 CPD.2: programmes, enrolling, completing with a certificate, cancelling; the printable report and correcting a self-reported
// entry; read-only staff; the teacher's own page with total hours and an outside training
describe('teacher training screens (D244)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put', 'patch', 'delete']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {}, openConfirm: (c) => c.onConfirm() })
    useStaffDepartmentStore.getState().clear()
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: data(u) } }))
    for (const f of ['post', 'put', 'patch', 'delete']) api[f].mockResolvedValue({ data: { data: { enrolled: 1 } } })
    useAuthStore.setState({ user: { id: 1, role: 'admin' } })
  })

  it('adds a programme, enrols, completes and cancels', async () => {
    at('/admin/hr/training', <Training />)
    expect(await screen.findByTestId('program')).toHaveTextContent('1500.50')
    fireEvent.click(screen.getByRole('tab', { name: 'Add' }))
    const form = screen.getByTestId('program-form')
    fireEvent.change(form.querySelector('[name=title]'), { target: { value: 'Seminar X' } })
    fireEvent.change(form.querySelector('[name=start_date]'), { target: { value: '2026-12-10' } })
    fireEvent.change(form.querySelector('[name=end_date]'), { target: { value: '2026-12-10' } })
    fireEvent.change(form.querySelector('[name=cost]'), { target: { value: '200.25' } })
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/training-programs', expect.objectContaining({ title: 'Seminar X', cost: '200.25', provider: null })))
    fireEvent.click((await screen.findByTestId('program')).querySelector('[data-action=open]'))
    const trainee = await screen.findByTestId('trainee')
    const list = await screen.findByTestId('enroll-list')
    expect(list).not.toHaveTextContent('Rina')
    fireEvent.click(list.querySelector('[data-teacher="2"]'))
    fireEvent.click(document.querySelector('[data-action=enroll]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/training-programs/5/enroll', { teacher_ids: [2] }))
    fireEvent.click(trainee.querySelector('[data-action=complete]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/training-programs/5/complete', expect.any(FormData), undefined))
    const fd = api.post.mock.calls.find(c => c[0] === '/training-programs/5/complete')[1]
    expect([fd.get('_method'), fd.get('teacher_id')]).toEqual(['PATCH', '1'])
    fireEvent.click(trainee.querySelector('[data-action=cancel]'))
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/teacher-trainings/11/cancel'))
  })

  it('shows the report and corrects a self-reported entry', async () => {
    at('/admin/hr/training', <Training />)
    await screen.findByTestId('program')
    fireEvent.click(screen.getByRole('tab', { name: 'Report' }))
    expect(await screen.findByTestId('cpd-total')).toHaveTextContent('4 hours in 1 trainings')
    expect(document.querySelector('[data-action=print]')).not.toBeNull()
    fireEvent.click(document.querySelector('[data-history="1"]'))
    const row = await screen.findByTestId('history-row')
    expect(row).toHaveTextContent('self-reported')
    fireEvent.change(row.querySelector('[name=fix-12]'), { target: { value: '6' } })
    fireEvent.click(row.querySelector('[data-action=correct]'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/teacher-trainings/12', { duration_hours: '6' }))
  })

  it('read-only staff change nothing', async () => {
    useAuthStore.setState({ user: { id: 60, role: 'institution_staff' } })
    useStaffDepartmentStore.getState().select({ id: 2, name: 'Office' }, ['staff.cpd.read'])
    at('/staff/training', <StaffTraining />)
    await screen.findByTestId('program')
    expect(screen.queryByRole('tab', { name: 'Add' })).toBeNull()
    expect(document.querySelector('[data-action=edit]')).toBeNull()
  })

  it('the teacher sees total hours and adds an outside training', async () => {
    useAuthStore.setState({ user: { id: 3, role: 'teacher' } })
    at('/teacher/training', <MyTraining />)
    expect(await screen.findByTestId('my-hours')).toHaveTextContent('22 hours in 2 completed trainings')
    const form = screen.getByTestId('self-form')
    fireEvent.change(form.querySelector('[name=title]'), { target: { value: 'Online course' } })
    fireEvent.change(form.querySelector('[name=completed_date]'), { target: { value: '2026-11-20' } })
    fireEvent.change(form.querySelector('[name=duration_hours]'), { target: { value: '4' } })
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/teacher/trainings', expect.any(FormData), undefined))
    expect(api.post.mock.calls[0][1].get('title')).toBe('Online course')
  })

  it('a certificate goes only with the teacher it was given to (D394 UPL.2)', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/training-programs/5' ? { ...prog, trainings: [rinaRow, { ...rinaRow, id: 13, teacher_id: 2, teacher_name: 'Kamal' }] } : data(u) } }))
    api.post.mockResolvedValue({ data: { data: {} } })
    at('/admin/hr/training', <Training />)
    fireEvent.click((await screen.findByTestId('program')).querySelector('[data-action=open]'))
    const [rina, kamal] = await screen.findAllByTestId('trainee')
    fireEvent.change(rina.querySelector('[name=certificate]'), { target: { files: [new File(['x'], 'rina.pdf', { type: 'application/pdf' })] } })
    expect(rina).toHaveTextContent('rina.pdf'); expect(kamal).not.toHaveTextContent('rina.pdf')
    fireEvent.click(kamal.querySelector('[data-action=complete]'))
    fireEvent.click(rina.querySelector('[data-action=complete]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(2))
    expect(api.post.mock.calls.map(([, fd]) => [fd.get('teacher_id'), fd.get('certificate')?.name ?? null])).toEqual([['2', null], ['1', 'rina.pdf']])
  })
})
