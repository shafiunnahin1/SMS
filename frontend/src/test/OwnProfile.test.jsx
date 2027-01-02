import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import OwnProfile from '../features/profile/OwnProfile'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))

const teacher = { name: 'Karim', role: 'teacher', phone: '01711000111', email: 'k@example.test', avatar_url: null, address: 'Dhaka', bio: '',
  qualification: 'MSc', employee_id: 'T-K', designation: 'Senior teacher', joining_date: '2020-01-01', public: { listed: true, fields: ['bio'] } }

const view = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter><OwnProfile /></MemoryRouter></QueryClientProvider>)

// D287 (3) / D292 PRF.1: own fields save at once; admin-only fields are read only; a new phone needs the code; public choices
describe('own profile (D292 PRF.1)', () => {
  beforeEach(() => { api.get.mockReset(); api.put.mockReset(); api.post.mockReset(); i18n.changeLanguage('en'); api.get.mockResolvedValue({ data: { data: teacher } }) })

  it('shows admin-only fields read only, a blank avatar, and saves the own fields', async () => {
    api.put.mockResolvedValue({ data: { data: { ...teacher, address: 'Khulna' } } })
    view()
    const page = await screen.findByTestId('own-profile')
    expect(page).toHaveTextContent('Senior teacher')
    expect(screen.getByTestId('blank-avatar')).toBeInTheDocument()
    expect(screen.queryByLabelText('Designation')).toBeNull()   // not an input
    fireEvent.change(screen.getByLabelText('Address'), { target: { value: 'Khulna' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/profile', { address: 'Khulna', qualification: 'MSc', bio: null }))
  })

  it('shows the blank avatar when the photo link cannot load (D293)', async () => {
    api.get.mockResolvedValue({ data: { data: { ...teacher, avatar_url: '/storage/x.jpg?signature=a' } } })
    view()
    const img = await screen.findByRole('img', { name: 'Karim' })
    expect(screen.queryByTestId('blank-avatar')).toBeNull()
    fireEvent.error(img)
    expect(await screen.findByTestId('blank-avatar')).toBeInTheDocument()
    expect(screen.queryByRole('img', { name: 'Karim' })).toBeNull()
  })

  it('changes the phone only through the code and signs out afterwards', async () => {
    api.post.mockImplementation((url) => Promise.resolve({ data: { data: url === '/profile/contact' ? { kind: 'phone', sent_to: '018******22' } : { signed_out: true } } }))
    useAuthStore.setState({ isAuthenticated: true, token: 'x' })
    view()
    fireEvent.change(await screen.findByLabelText('New phone number'), { target: { value: '01811000222' } })
    fireEvent.click(screen.getByRole('button', { name: 'Send code' }))
    expect(await screen.findByText('A code was sent to 018******22.')).toBeInTheDocument()
    expect(api.post).toHaveBeenCalledWith('/profile/contact', { kind: 'phone', value: '01811000222' })
    fireEvent.change(screen.getByLabelText('Code'), { target: { value: '123456' } })
    fireEvent.click(screen.getByRole('button', { name: 'Confirm' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/profile/contact/verify', { otp: '123456' }))
    await waitFor(() => expect(useAuthStore.getState().isAuthenticated).toBe(false))
  })

  it('a teacher turns public fields on and off; the admin sees no public card', async () => {
    api.put.mockResolvedValue({ data: { data: { ...teacher, public: { listed: true, fields: ['bio', 'phone'] } } } })
    const { unmount } = view()
    fireEvent.click(await screen.findByText('Show phone number'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/profile', { public_fields: ['bio', 'phone'] }))
    unmount()
    api.get.mockResolvedValue({ data: { data: { ...teacher, role: 'admin', public: null, employee_id: null, designation: null, joining_date: null } } })
    view()
    await screen.findByTestId('own-profile')
    expect(screen.queryByTestId('public-fields')).toBeNull()
  })
})
