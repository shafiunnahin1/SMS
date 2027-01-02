import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, act } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import InstitutionDetail from '../pages/super/InstitutionDetail'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn() }, bindAuthStore: () => {} }))

const base = { id: 5, name: 'Sample signup', slug: 'sample-signup', host: 'sample-signup.test', institution_type: 'school', status: 'inactive', sms_balance: '0.00',
  students: 0, teachers: 0, admins: [], modules: [], direct_activation: { eligible: false, reason: 'not_super_admin_created' },
  sms: { balance: '0.00', universal_enabled: false, own_enabled: false, transactions: [] } }

function page() {
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  render(<QueryClientProvider client={client}><MemoryRouter initialEntries={['/super-admin/institutions/5']}><Routes>
    <Route path="/super-admin/institutions/:id" element={<InstitutionDetail />} /></Routes></MemoryRouter></QueryClientProvider>)
}

// D266 follow-up: a public self-registration waiting for review shows approve / reject; an inactive institution has no "suspend"
describe('Super Admin registration review', () => {
  beforeEach(() => { vi.clearAllMocks(); useUiStore.setState({ confirmModal: null }); i18n.changeLanguage('en') })

  it('approves a verified registration after confirming and reloads the page', async () => {
    api.get.mockResolvedValue({ data: { data: { ...base, registration: { review_status: 'pending', contact_verified: true } } } })
    api.post.mockResolvedValue({ data: { data: { institution_id: 5, status: 'consumed' } } })
    page()
    expect(await screen.findByTestId('registration-review')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Suspend' })).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Approve registration' }))
    await act(async () => { await useUiStore.getState().confirmModal.onConfirm() })
    expect(api.post).toHaveBeenCalledWith('/super/institutions/5/approve-registration', { decision: 'approve' })
    await waitFor(() => expect(api.get).toHaveBeenCalledTimes(2))
  })

  it('cannot approve before the mobile is verified; rejecting needs a reason', async () => {
    api.get.mockResolvedValue({ data: { data: { ...base, registration: { review_status: 'pending', contact_verified: false } } } })
    api.post.mockResolvedValue({ data: { data: { institution_id: 5, status: 'cancelled' } } })
    page()
    expect(await screen.findByRole('button', { name: 'Approve registration' })).toBeDisabled()
    const reject = screen.getByRole('button', { name: 'Reject' })
    expect(reject).toBeDisabled()
    fireEvent.change(screen.getByLabelText('Reason for rejecting'), { target: { value: '  Not a real school  ' } })
    fireEvent.click(reject)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/institutions/5/approve-registration', { decision: 'reject', reason: 'Not a real school' }))
  })

  it('shows nothing to review for other institutions, and Bengali for a rejected one', async () => {
    api.get.mockResolvedValue({ data: { data: { ...base, status: 'active', registration: null } } })
    page()
    expect(await screen.findByTestId('institution-detail')).toBeInTheDocument()
    expect(screen.queryByTestId('registration-review')).toBeNull()
    expect(screen.getByRole('button', { name: 'Suspend' })).toBeInTheDocument()
  })

  it('says in Bengali that a registration was rejected', async () => {
    await i18n.changeLanguage('bn')
    api.get.mockResolvedValue({ data: { data: { ...base, registration: { review_status: 'rejected', contact_verified: false } } } })
    page()
    expect(await screen.findByTestId('registration-rejected')).toHaveTextContent('বাতিল করা হয়েছে')
    expect(screen.queryByTestId('registration-review')).toBeNull()
  })
})
