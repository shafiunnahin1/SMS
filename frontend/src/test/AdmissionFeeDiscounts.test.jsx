import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useStaffDepartmentStore } from '../store/staffDepartmentStore'
import FeeCategories from '../pages/admin/fees/FeeCategories'
import FeeCollect from '../pages/admin/fees/FeeCollect'
import FeeWaivers from '../pages/admin/fees/FeeWaivers'
import StudentAdd from '../pages/admin/students/StudentAdd'
import StudentList from '../pages/admin/students/StudentList'
import AdmissionCycles from '../pages/admission/AdmissionCycles'
import { buildNav } from '../nav/menu'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn() }, bindAuthStore: () => {} }))

const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const asRole = (role) => useAuthStore.setState({ user: { role } })
const sent = (body) => (body instanceof FormData ? Object.fromEntries(body.entries()) : body)
const CATS = [
  { id: 1, name: 'Admission fee', amount: '2000.00', frequency: 'once', applicable_to: 'all', completes_admission: true },
  { id: 2, name: 'Tuition', amount: '1000.00', frequency: 'monthly', applicable_to: 'all', completes_admission: false },
  { id: 3, name: 'Exam fee', amount: '300.00', frequency: 'yearly', applicable_to: 'all', completes_admission: false },
]
const DUES = { total: '3000.00', batches: { 4: 'Six A' }, lines: [
  { key: '9:1:once', fee_category_id: 1, category: 'Admission fee', batch_id: 4, period: 'once', gross: '2000.00', discount: '0.00', amount: '2000.00' },
  { key: '9:2:2026-12', fee_category_id: 2, category: 'Tuition', batch_id: 4, period: '2026-12', gross: '1000.00', discount: '200.00', amount: '800.00' }] }
const STUDENT = { id: 5, name: 'Rahim', student_id: 'C-1', batch: { name: 'Six A' } }

// D275 ADF.4: the admission-fee and discount screens - a fee head may complete an admission (one-time / yearly only); the
// principal gives discounts with an admission and at the counter, others request one; the principal approves / rejects / ends;
// the student list shows and filters incomplete admissions; the admission cycle has no application fee field.
describe('admission fee and discounts (D275 ADF.4)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put', 'patch']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ openConfirm: (c) => c.onConfirm() })
    useInstitutionStore.setState({ modules: ['fees', 'students'] })
    useStaffDepartmentStore.getState().clear()
    asRole('admin')
  })

  it('a fee head completes an admission only when one-time or yearly', async () => {
    api.get.mockResolvedValue({ data: { data: CATS } })
    api.post.mockResolvedValue({ data: { data: CATS[0] } })
    at(<FeeCategories />)
    const table = await screen.findByRole('table')
    expect(await within(table).findByTestId('completes-admission')).toHaveTextContent('Completes admission')   // the marked head's badge
    fireEvent.click(screen.getAllByText('New fee head')[0])
    expect(screen.queryByLabelText('Completes admission')).toBeNull()   // monthly by default
    fireEvent.change(screen.getByLabelText('How often'), { target: { value: 'once' } })
    fireEvent.click(screen.getByLabelText('Completes admission'))
    fireEvent.change(screen.getByLabelText('Category'), { target: { value: 'Session fee' } })
    fireEvent.change(screen.getByLabelText('Amount'), { target: { value: '500' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/categories', expect.objectContaining({ name: 'Session fee', frequency: 'once', completes_admission: true })))
  })

  it('the principal gives discounts with an admission; an incomplete admission says so', async () => {
    const toast = vi.fn()
    useUiStore.setState({ addToast: toast })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/fees/categories' ? CATS : [] } }))
    api.post.mockResolvedValue({ data: { data: { id: 5, student_id: '2026000005', admission_complete: false } } })
    at(<StudentAdd />)
    const box = await screen.findByTestId('admission-discounts')
    expect(within(box).queryByText('Discount on Exam fee')).toBeNull()   // neither completing nor monthly
    fireEvent.click(within(box).getByLabelText('Discount on Admission fee'))
    fireEvent.change(box.querySelector('[name="value-1"]'), { target: { value: '100' } })
    fireEvent.click(within(box).getByLabelText('Discount on Tuition'))
    fireEvent.change(box.querySelector('[name="basis-2"]'), { target: { value: 'amount' } })
    fireEvent.change(box.querySelector('[name="value-2"]'), { target: { value: '300' } })
    fireEvent.change(box.querySelector('[name="validity-2"]'), { target: { value: 'until' } })
    fireEvent.change(box.querySelector('[name="until-2"]'), { target: { value: '2027-06-30' } })
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Karim' } })
    fireEvent.change(screen.getByLabelText('Gender'), { target: { value: 'male' } })   // D315 (2): required
    fireEvent.change(screen.getByLabelText('Religion'), { target: { value: 'islam' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    const body = sent(api.post.mock.calls[0][1])
    expect(body).toMatchObject({ 'waivers[0][fee_category_id]': '1', 'waivers[0][basis]': 'percent', 'waivers[0][value]': '100',
      'waivers[1][fee_category_id]': '2', 'waivers[1][basis]': 'amount', 'waivers[1][value]': '300', 'waivers[1][validity]': 'until', 'waivers[1][valid_until]': '2027-06-30' })
    expect(body['waivers[0][validity]']).toBeUndefined()   // a one-time fee leaves its period to the server
    await waitFor(() => expect(toast).toHaveBeenCalledWith(expect.stringContaining('admission is incomplete'), 'warning'))
  })

  it('the accountant admits without the discount section', async () => {
    asRole('accountant')
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/fees/categories' ? CATS : [] } }))
    at(<StudentAdd />)
    await screen.findByLabelText('Name')
    expect(screen.queryByTestId('admission-discounts')).toBeNull()
    expect(api.get).not.toHaveBeenCalledWith('/fees/categories')
  })

  it('the principal and the accountant discount a line at the counter (D317 H)', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/students' ? [STUDENT] : DUES } }))
    api.post.mockResolvedValue({ data: { data: { id: 9, receipt_no: 'R-1', total: '1500.00', lines: [] } } })
    const view = at(<FeeCollect />)
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'C-1' } })
    fireEvent.click(await screen.findByRole('button', { name: /Rahim/ }))
    expect(await screen.findByTestId('line-discount')).toHaveTextContent('200')   // a discounted line shows fee and discount
    fireEvent.click(screen.getByLabelText('Admission fee once'))
    fireEvent.change(screen.getByTestId('discount-input'), { target: { value: '500' } })
    fireEvent.click(screen.getByTestId('collect'))
    // D324 FEE.2: one discount and one paid amount over the ticked dues (paid starts as the total after the discount)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/collect', { student_id: 5, payment_method: 'cash', keys: ['9:1:once'], paid: '1500.00', discount: '500' }))
    view.unmount()

    asRole('accountant')
    at(<FeeCollect />)
    fireEvent.change(screen.getByRole('searchbox'), { target: { value: 'C-1' } })
    fireEvent.click(await screen.findByRole('button', { name: /Rahim/ }))
    fireEvent.click(await screen.findByLabelText('Admission fee once'))
    fireEvent.change(screen.getByTestId('discount-input'), { target: { value: '300' } })
    fireEvent.click(screen.getByTestId('collect'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/collect', { student_id: 5, payment_method: 'cash', keys: ['9:1:once'], paid: '1700.00', discount: '300' }))
  })

  it('the principal approves a request with a lower value, rejects with a reason and ends a running discount', async () => {
    const rows = [
      { id: 1, status: 'pending', basis: 'percent', value: '50.00', period: '2026-12', running: false, student: { id: 5, name: 'Rahim', student_id: 'C-1' }, fee_category: { id: 2, name: 'Tuition' } },
      { id: 2, status: 'pending', basis: 'amount', value: '300.00', period: 'once', running: false, student: { id: 5, name: 'Rahim', student_id: 'C-1' }, fee_category: { id: 1, name: 'Admission fee' } },
      { id: 3, status: 'approved', basis: 'percent', value: '100.00', period: null, valid_from: '2026-12-01', valid_until: null, running: true, student: { id: 6, name: 'Mim', student_id: 'C-2' }, fee_category: { id: 2, name: 'Tuition' } }]
    api.get.mockResolvedValue({ data: { data: rows, meta: { current_page: 1, last_page: 1 } } })
    api.patch.mockResolvedValue({ data: { data: {} } })
    at(<FeeWaivers />)
    const table = await screen.findByRole('table')
    const row = (name) => within(table).getAllByRole('row').find(r => r.textContent.includes(name))
    fireEvent.click(within(await waitFor(() => row('2026-12'))).getByText('Approve'))
    fireEvent.change(within(screen.getByTestId('decide-form')).getByLabelText(/Approved value/), { target: { value: '25' } })
    fireEvent.click(within(screen.getByTestId('decide-form')).getByRole('button', { name: 'Approve' }))
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/fees/waivers/1/approve', { value: '25' }))

    fireEvent.click(within(row('Admission fee')).getByText('Reject'))
    fireEvent.click(within(screen.getByTestId('decide-form')).getByRole('button', { name: 'Reject' }))
    expect(api.patch).toHaveBeenCalledTimes(1)   // a reason is required
    fireEvent.change(within(screen.getByTestId('decide-form')).getByLabelText('Reason for rejecting'), { target: { value: 'Not eligible' } })
    fireEvent.click(within(screen.getByTestId('decide-form')).getByRole('button', { name: 'Reject' }))
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/fees/waivers/2/reject', { rejection_reason: 'Not eligible' }))

    fireEvent.click(within(row('Mim')).getByText('End'))
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/fees/waivers/3/end', {}))
    fireEvent.change(screen.getByTestId('status-filter').querySelector('select') ?? screen.getByTestId('status-filter'), { target: { value: 'pending' } })
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/fees/waivers', { params: { status: 'pending', page: 1 } }))
  })

  it('the accountant gives a discount on a due, for every month of a validity; no decision buttons (D317 H)', async () => {
    asRole('accountant')
    api.get.mockImplementation((u) => Promise.resolve({ data: u === '/fees/waivers' ? { data: [], meta: { current_page: 1, last_page: 1 } } : { data: u === '/students' ? [STUDENT] : DUES } }))
    api.post.mockResolvedValue({ data: { data: {} } })
    at(<FeeWaivers />)
    expect(await screen.findByText('No discounts or requests')).toBeInTheDocument()
    fireEvent.click(screen.getByText('New discount'))
    const form = screen.getByTestId('waiver-form')
    fireEvent.change(within(form).getByRole('searchbox'), { target: { value: 'C-1' } })
    fireEvent.click(await within(form).findByRole('button', { name: /Rahim/ }))
    await waitFor(() => expect(form.querySelector('[name="key"] option[value="9:2:2026-12"]')).not.toBeNull())
    fireEvent.change(form.querySelector('[name="key"]'), { target: { value: '9:2:2026-12' } })
    fireEvent.change(form.querySelector('[name="value"]'), { target: { value: '50' } })
    fireEvent.click(within(form).getByLabelText(/Every month/))
    fireEvent.change(form.querySelector('[name="validity"]'), { target: { value: 'always' } })
    fireEvent.change(form.querySelector('[name="reason"]'), { target: { value: 'Sibling' } })
    fireEvent.click(within(form).getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/waivers', { student_id: 5, fee_category_id: 2, basis: 'percent', value: '50', reason: 'Sibling', validity: 'always', valid_until: undefined }))
    expect(screen.queryByText('Approve')).toBeNull()
  })

  it('staff see the discounts menu only with staff.fee_waiver.index; accountant and admin have it', () => {
    const paths = (role, keys) => buildNav(role, { modules: ['fees', 'students'], release: 'R3', staffKeys: keys }).flatMap(i => [i.path, ...(i.children ?? []).map(c => c.path)])
    expect(paths('institution_staff', ['staff.fee.collect'])).not.toContain('/staff/fees/waivers')
    expect(paths('institution_staff', ['staff.fee_waiver.index'])).toContain('/staff/fees/waivers')
    expect(paths('accountant', [])).toContain('/accountant/fees/waivers')
    expect(paths('admin', [])).toContain('/admin/fees/waivers')
  })

  it('the student list marks and filters incomplete admissions', async () => {
    api.get.mockResolvedValue({ data: { data: [{ id: 5, name: 'Rahim', student_id: 'C-1', admission_complete: false }, { id: 6, name: 'Mim', student_id: 'C-2', admission_complete: true }], meta: { current_page: 1, last_page: 1 } } })
    at(<StudentList />)
    expect(await screen.findAllByText('Admission incomplete')).not.toHaveLength(0)
    const table = screen.getByRole('table')
    expect(within(table).getAllByRole('row').filter(r => r.querySelector('[data-status="admission_incomplete"]')).map(r => r.textContent.includes('Rahim'))).toEqual([true])
    fireEvent.change(screen.getByTestId('admission-filter'), { target: { value: 'incomplete' } })
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/students', { params: { q: undefined, page: 1, admission: 'incomplete' } }))
  })

  it('the admission cycle form has no application fee and sends none', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/programs' ? [{ id: 3, name: 'Six' }] : u === '/admission/fee-methods' ? { methods: ['cash'], online_available: false } : [] } }))
    api.post.mockResolvedValue({ data: { data: {} } })
    at(<AdmissionCycles />)
    fireEvent.click(await screen.findByText('New admission cycle'))
    const form = screen.getByTestId('cycle-form')
    expect(form.querySelector('[name="application_fee"]')).toBeNull()
    fireEvent.change(form.querySelector('[name="name"]'), { target: { value: 'Class 6 2031' } })
    fireEvent.click(form.querySelector('[data-action="save"]'))
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    expect(api.post.mock.calls[0][1]).not.toHaveProperty('application_fee')
  })

  // D317 (H) WVR.1: the list shows who gave each discount and filters by giver
  it('shows the giver and filters the list by giver', async () => {
    const row = { id: 1, student: { id: 5, student_id: 'C-1', name: 'Rahim' }, fee_category: { id: 2, name: 'Tuition', frequency: 'monthly' }, basis: 'amount', value: '100.00',
      period: '2026-12', status: 'approved', running: true, reason: 'Head teacher said yes', given_by: { id: 44, name: 'Karim Accounts' } }
    api.get.mockImplementation(() => Promise.resolve({ data: { data: [row], meta: { current_page: 1, last_page: 1 } } }))
    at(<FeeWaivers />)
    expect((await screen.findAllByText('Karim Accounts')).length).toBeGreaterThan(0)
    await screen.findByRole('option', { name: 'Karim Accounts' })
    fireEvent.change(screen.getByTestId('giver-filter'), { target: { value: '44' } })
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/fees/waivers', { params: { status: undefined, given_by: '44', page: 1 } }))
  })
})
