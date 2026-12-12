import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import Dashboard from '../pages/common/Dashboard'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const show = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter><Dashboard /></MemoryRouter></QueryClientProvider>)
const base = { students: 30, teachers: 4, programs: 10, batches: 34, sms_balance: '10.00', exams_open: 0,
  attendance_today: { present: 1, absent: 0, leave: 0, batches_taken: 1, batches_total: 34 }, collection: { today: '0.00', month: '0.00', receipts_today: 0 } }

// D253 DSH.1: classes, sections, groups and institution branches are separate cards; groups and branches only when they apply
describe('dashboard structure cards (D253 DSH.1)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en'); useAuthStore.setState({ role: 'admin', user: { name: 'Admin' } }) })
  afterEach(() => useAuthStore.setState({ role: null, user: null }))

  it('shows the group and branch cards when the server sends them', async () => {
    api.get.mockResolvedValue({ data: { data: { ...base, groups: { science: 12, humanities: 7, business: 5 }, branches: 3 } } })
    show()
    expect(await screen.findByText('Group: Science')).toBeInTheDocument()
    expect(screen.getByText('Group: Humanities')).toBeInTheDocument()
    expect(screen.getByText('Group: Business')).toBeInTheDocument()
    expect(screen.getByText('Institution branches')).toBeInTheDocument()
    expect(screen.getByText('34')).toBeInTheDocument()
    expect(screen.getByText('10')).toBeInTheDocument()
  })

  it('no group or branch card when they are null', async () => {
    api.get.mockResolvedValue({ data: { data: { ...base, groups: null, branches: null } } })
    show()
    expect(await screen.findByText('34')).toBeInTheDocument()
    expect(screen.queryByText(/^Group:/)).toBeNull()
    expect(screen.queryByText('Institution branches')).toBeNull()
  })
})
