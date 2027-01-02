import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import Branches from '../pages/branches/Branches'
import { entryUrl } from '../features/branches/entryUrl'
import BranchEntry from '../pages/branches/BranchEntry'
import BranchSessionBanner from '../features/branches/BranchSessionBanner'
import SuperBranches from '../pages/super/Branches'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el, path = '/') => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[path]}>{el}</MemoryRouter></QueryClientProvider>)
const branch = { id: 7, name: 'Rose Mirpur', branch_name: 'Mirpur', slug: 'rose-mirpur', host: 'rose-mirpur.example.test', institution_type: 'school', status: 'active', pending_activation: false, head_office_id: 1 }
const pending = { ...branch, id: 8, branch_name: 'Uttara', host: 'rose-uttara.example.test', status: 'inactive', pending_activation: true }
const report = { date: '2026-12-08', month: '2026-12', rows: [
  { id: 1, name: 'Rose', branch_name: null, is_head_office: true, students: 120, attendance_today: { present: 90, marked: 100, rate: 90 }, collected_this_month: '15000.00', dues: '2500.00' },
  { id: 7, name: 'Rose Mirpur', branch_name: 'Mirpur', is_head_office: false, students: 40, attendance_today: { present: 0, marked: 0, rate: null }, collected_this_month: '0.00', dues: '0.00' }] }

// D250 MB.3: the head office's branches (open, enter, comparison), the one-time entry page, the banner, the Super Admin's panel
describe('multi-branch screens (D250 MB.3)', () => {
  const assign = vi.fn()
  const original = window.location
  beforeEach(() => {
    api.get.mockReset(); api.post.mockReset(); assign.mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {}, openConfirm: (c) => c.onConfirm() })
    Object.defineProperty(window, 'location', { configurable: true, value: { ...original, assign, protocol: 'https:', hash: '', pathname: '/branch-entry' } })
  })
  afterEach(() => { Object.defineProperty(window, 'location', { configurable: true, value: original }) })

  it('lists branches, opens a new one and enters an active one with a one-time code', async () => {
    useAuthStore.setState({ role: 'admin', user: { role: 'admin' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/branches/report' ? report : { is_head_office: true, is_branch: false, branches: [branch, pending] } } }))
    api.post.mockImplementation((u) => Promise.resolve({ data: { data: u === '/branches/7/enter' ? { code: 'C'.repeat(48), host: branch.host } : pending } }))
    wrap(<Branches />)
    const list = await screen.findByTestId('branch-list')
    expect(list.querySelector('[data-state=pending]')).toHaveTextContent('Waiting for activation')
    expect(list.querySelector('[data-state=pending] [data-action=enter]')).toBeNull()   // only an active branch can be entered
    const form = screen.getByTestId('branch-form')
    fireEvent.change(within(form).getByLabelText('Institution name'), { target: { value: 'Rose Uttara' } })
    fireEvent.change(within(form).getByLabelText('Branch name'), { target: { value: 'Uttara' } })
    fireEvent.change(within(form).getByLabelText('Web address (letters, digits, -)'), { target: { value: 'rose-uttara' } })
    fireEvent.change(within(form).getByLabelText("Branch admin's name"), { target: { value: 'Head' } })
    fireEvent.change(within(form).getByLabelText("Branch admin's mobile"), { target: { value: '01811000001' } })
    fireEvent.click(within(form).getByRole('button', { name: 'Open a new branch' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/branches', { name: 'Rose Uttara', branch_name: 'Uttara', slug: 'rose-uttara', institution_type: 'school',
      admin: { name: 'Head', contact: { channel: 'phone', value: '01811000001' } } }))
    fireEvent.click(list.querySelector('[data-state=active] [data-action=enter]'))
    await waitFor(() => expect(assign).toHaveBeenCalledWith(`https://${branch.host}/branch-entry#${'C'.repeat(48)}`))
    expect(entryUrl('x.test', 'abc')).toBe('https://x.test/branch-entry#abc')

    fireEvent.click(screen.getByRole('tab', { name: 'Comparison' }))
    const table = await screen.findByTestId('branch-report')
    expect(table).toHaveTextContent('Head office'); expect(table).toHaveTextContent('90%'); expect(table).toHaveTextContent('2500.00'); expect(table).toHaveTextContent('—')
  })

  // D353 (3), D359: the page ticked is the admin's page, but a branch session is the head's own; "view" only reads
  it.each([['edit', 1], ['view', 0]])('a teacher with the page ticked "%s" never enters a branch', async (level, forms) => {
    useAuthStore.setState({ role: 'teacher', user: { role: 'teacher', admin_pages: ['branches'], admin_page_access: { branches: level } } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/branches/report' ? report : { is_head_office: true, is_branch: false, branches: [branch, pending] } } }))
    wrap(<Branches />, '/admin/settings/branches')
    const list = await screen.findByTestId('branch-list')
    expect(list.querySelector('[data-state=active]')).toHaveTextContent('Mirpur')
    expect(list.querySelector('[data-action=enter]')).toBeNull()
    expect(screen.queryAllByTestId('branch-form')).toHaveLength(forms)
    expect(screen.getByRole('tab', { name: 'Comparison' })).toBeInTheDocument()
  })

  it('a branch sees no branch controls', async () => {
    api.get.mockResolvedValue({ data: { data: { is_head_office: false, is_branch: true, branches: [] } } })
    wrap(<Branches />)
    expect(await screen.findByTestId('is-branch')).toBeInTheDocument()
    expect(screen.queryByTestId('branch-form')).toBeNull()
  })

  it('the entry page exchanges the code once, clears it from the address and opens the dashboard; a bad code says so', async () => {
    const replace = vi.spyOn(window.history, 'replaceState')
    window.location.hash = '#' + 'C'.repeat(48)
    api.get.mockResolvedValue({ data: { data: { user: { id: 3, role: 'admin', name: 'HQ admin' } } } })
    api.post.mockResolvedValue({ data: { data: { token: null, token_type: 'session' } } })
    wrap(<Routes><Route path="/branch-entry" element={<BranchEntry />} /><Route path="/admin/dashboard" element={<p>dashboard</p>} /></Routes>, '/branch-entry')
    expect(await screen.findByText('dashboard')).toBeInTheDocument()
    expect(api.post).toHaveBeenCalledWith('/branch-session/start', { code: 'C'.repeat(48) }, { skipAuthRedirect: true })
    expect(api.post).toHaveBeenCalledTimes(1)
    expect(replace).toHaveBeenCalled()
    expect(useAuthStore.getState().user.name).toBe('HQ admin')

    api.post.mockReset(); api.post.mockRejectedValue({ response: { status: 422 } })
    window.location.hash = '#bad'
    wrap(<Routes><Route path="/branch-entry" element={<BranchEntry />} /></Routes>, '/branch-entry')
    expect(await screen.findByTestId('branch-entry-failed')).toBeInTheDocument()
  })

  it('the banner shows while in a branch and leaving goes back to the head office', async () => {
    api.get.mockResolvedValue({ data: { data: { active: true, branch: { id: 7, name: 'Rose Mirpur', branch_name: 'Mirpur' }, head_office: { id: 1, name: 'Rose', host: 'rose.example.test' } } } })
    api.post.mockResolvedValue({ data: { success: true } })
    wrap(<BranchSessionBanner />)
    const banner = await screen.findByTestId('branch-banner')
    expect(banner).toHaveTextContent('"Mirpur"'); expect(banner).toHaveTextContent('"Rose"')
    fireEvent.click(within(banner).getByRole('button', { name: 'Leave the branch' }))
    await waitFor(() => expect(assign).toHaveBeenCalledWith('https://rose.example.test/admin/settings/branches'))
    expect(api.post).toHaveBeenCalledWith('/branch-session/leave')
    expect(useAuthStore.getState().isAuthenticated).toBe(false)
  })

  it('no banner for an ordinary admin', async () => {
    api.get.mockResolvedValue({ data: { data: { active: false } } })
    wrap(<BranchSessionBanner />)
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/branch-session'))
    expect(screen.queryByTestId('branch-banner')).toBeNull()
  })

  it('the Super Admin activates a waiting branch with chosen modules and sees the password once; links and unlinks', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/super/branches'
      ? [{ id: 1, name: 'Rose', slug: 'rose', status: 'active', branches: [branch, pending] }]
      : { id: 8, modules: [{ key: 'students', in_type: true }, { key: 'fees', in_type: true }, { key: 'hostel', in_type: false }] } } }))
    api.post.mockImplementation((u) => Promise.resolve({ data: { data: u.endsWith('/activate') ? { ...pending, status: 'active', credentials: { temporary_password: 'Tmp12345abcd' } } : branch } }))
    wrap(<SuperBranches />)
    const heads = await screen.findByTestId('head-list')
    fireEvent.click(heads.querySelector('[data-state=pending] [data-action=activate]'))
    const form = await screen.findByTestId('activate-form')
    fireEvent.click(await within(form).findByLabelText('fees'))
    fireEvent.click(within(form).getByLabelText('hostel'))
    fireEvent.click(within(form).getByRole('button', { name: 'Activate' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/branches/8/activate', { modules: ['students', 'hostel'] }))
    expect(await screen.findByTestId('branch-password')).toHaveTextContent('Tmp12345abcd')
    fireEvent.click(screen.getByRole('button', { name: 'I have copied it' }))
    expect(screen.queryByTestId('branch-password')).toBeNull()

    fireEvent.click(heads.querySelector('[data-state=active] [data-action=unlink]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/branches/7/unlink'))
    const link = screen.getByTestId('link-form')
    fireEvent.change(within(link).getByLabelText('Head office ID'), { target: { value: '1' } })
    fireEvent.change(within(link).getByLabelText('Branch institution ID'), { target: { value: '9' } })
    fireEvent.click(within(link).getByRole('button', { name: 'Link as branch' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/super/branches/link', { head_office_id: 1, branch_id: 9, branch_name: null }))
  })
})
