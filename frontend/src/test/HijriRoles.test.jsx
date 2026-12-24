import { describe, it, expect, vi, afterEach } from 'vitest'
import { render, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import HijriToday from '../features/hijri/HijriToday'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const show = (path = '/') => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[path]}><HijriToday /></MemoryRouter></QueryClientProvider>)

// GET /settings/calendar serves admin, teacher, accountant, student and parent only: the central-host roles and institution staff
// never ask (each ask was a 404 on their dashboard - the browser smoke's error check caught it)
describe('hijri setting asked only by the roles it serves', () => {
  afterEach(() => { api.get.mockReset(); useAuthStore.setState({ role: null, user: null }) })

  it.each(['super_admin', 'content_writer', 'content_moderator', 'institution_staff'])('%s never asks', async (role) => {
    useAuthStore.setState({ role })
    show()
    await new Promise(r => setTimeout(r, 20))
    expect(api.get).not.toHaveBeenCalled()
  })

  it.each(['admin', 'teacher', 'accountant', 'student', 'parent'])('%s asks', async (role) => {
    api.get.mockResolvedValue({ data: { data: { secondary: 'none', hijri_offset: 0 } } })
    useAuthStore.setState({ role })
    show()
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/settings/calendar'))
  })

  // D353 (3): on an admin page ticked for them the server handles a staff member as the admin, so the dates there follow the setting
  it('a staff member asks on a ticked admin page only', async () => {
    api.get.mockResolvedValue({ data: { data: { secondary: 'none', hijri_offset: 0 } } })
    useAuthStore.setState({ role: 'institution_staff', user: { role: 'institution_staff', admin_pages: ['students'], admin_page_access: { students: 'view' } } })
    const { unmount } = show('/profile')
    await new Promise(r => setTimeout(r, 20))
    expect(api.get).not.toHaveBeenCalled()
    unmount()
    show('/admin/students')
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/settings/calendar'))
  })
})
