import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import AdminHandover from '../pages/admin/handover/AdminHandover'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))

const view = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter><AdminHandover /></MemoryRouter></QueryClientProvider>)
const me = { id: 1, name: 'Old Head', phone: '01711000001', email: null, is_me: true, first_login_pending: false }

// D287 (4) ADH.1: create the new admin (temporary password shown once), then step down; the last admin cannot
describe('admin handover (D287 ADH.1)', () => {
  beforeEach(() => { api.get.mockReset(); api.post.mockReset(); i18n.changeLanguage('en') })

  it('the only admin cannot step down; creating the new admin shows the temporary password once', async () => {
    api.get.mockResolvedValue({ data: { data: { admins: [me], can_step_down: false } } })
    api.post.mockResolvedValue({ data: { data: { admin: { id: 2, name: 'New Head' }, temporary_password: 'Abc123Xyz789Qwe4' } } })
    view()
    expect(await screen.findByTestId('last-admin')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Close my account' })).toBeNull()
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'New Head' } })
    fireEvent.change(screen.getByLabelText('Phone'), { target: { value: '01911000777' } })
    fireEvent.click(screen.getByRole('button', { name: 'Create the new admin' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/handover/new-admin', { name: 'New Head', phone: '01911000777', email: null }))
    expect(await screen.findByTestId('temp-password')).toHaveTextContent('Abc123Xyz789Qwe4')
    fireEvent.click(screen.getByRole('button', { name: 'Passed on' }))
    expect(screen.queryByText('Abc123Xyz789Qwe4')).toBeNull()
  })

  it('with two admins, stepping down needs the confirm tick and signs out', async () => {
    api.get.mockResolvedValue({ data: { data: { admins: [me, { ...me, id: 2, name: 'New Head', is_me: false, first_login_pending: true }], can_step_down: true } } })
    api.post.mockResolvedValue({ data: { data: { signed_out: true } } })
    useAuthStore.setState({ isAuthenticated: true, token: 'x' })
    view()
    const btn = await screen.findByRole('button', { name: 'Close my account' })
    expect(btn).toBeDisabled()
    fireEvent.click(screen.getByLabelText('I am sure, close my admin account'))
    fireEvent.click(btn)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/handover/step-down', { confirm: true }))
    await waitFor(() => expect(useAuthStore.getState().isAuthenticated).toBe(false))
  })
})
