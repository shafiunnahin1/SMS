import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import PortalSettings from '../pages/admin/settings/PortalSettings'
import { MENU } from '../nav/menu'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))

// D322 (6) ACC.7: off / view / view and respond for every student-portal page; only changed pages are sent
describe('portal settings (D322 ACC.7)', () => {
  beforeEach(() => {
    i18n.changeLanguage('en'); api.get.mockReset(); api.put.mockReset()
    api.get.mockResolvedValue({ data: { data: { portal: 'student', pages: [{ key: 'attendance', mode: 'respond' }, { key: 'fees', mode: 'off' }] } } })
    api.put.mockResolvedValue({ data: { data: {} } })
  })

  it('shows each page with its mode and saves the changed ones', async () => {
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><PortalSettings portal="student" /></QueryClientProvider>)
    const fees = within(await screen.findByTestId('portal-page-fees')).getByRole('combobox')
    expect(fees).toHaveValue('off')
    expect(screen.getByRole('heading', { name: 'Student portal' })).toBeInTheDocument()
    fireEvent.change(within(screen.getByTestId('portal-page-attendance')).getByRole('combobox'), { target: { value: 'view' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/admin/portal-pages/student', { modes: { attendance: 'view' } }))
  })

  it('both portal pages are in the admin settings menu', () => {
    const keys = MENU.admin.find(g => g.key === 'settings').children.map(i => i.key)
    expect(keys).toEqual(expect.arrayContaining(['student-portal', 'parent-portal']))
  })
})
