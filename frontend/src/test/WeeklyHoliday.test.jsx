import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import CalendarAdmin from '../pages/calendar/CalendarAdmin'
import MonthCalendar from '../pages/calendar/MonthCalendar'
import PresenceSettings from '../pages/admin/settings/PresenceSettings'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const answer = (map) => api.get.mockImplementation((u) => Promise.resolve({ data: { data: map[u] ?? [] } }))

// D386 (1) HRS.1: the weekly holiday of everybody is entered on the holidays tab; the router page only shows it
describe('the weekly holiday', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {} })
    useAuthStore.setState({ role: 'admin', user: { id: 1, role: 'admin' } })
    useInstitutionStore.setState({ modules: ['academic_calendar', 'teacher_attendance'] })
  })

  it('is ticked and saved in the academic calendar, with the reason when refused', async () => {
    answer({ '/holidays/weekly': { days: [] } })
    api.put.mockRejectedValueOnce({ response: { status: 422, data: { errors: { days: ['Needed by the router.'] } } } }).mockResolvedValueOnce({ data: { data: { days: [5] } } })
    wrap(<CalendarAdmin />)
    const form = await screen.findByTestId('weekly-form')
    expect(form).toHaveTextContent('not set yet')
    fireEvent.click(within(form).getAllByRole('checkbox')[6])   // the week starts on Saturday, so Friday is the last
    fireEvent.submit(form)
    await screen.findByText('Needed by the router.')
    fireEvent.submit(form)
    await waitFor(() => expect(screen.getByTestId('weekly-form')).not.toHaveTextContent('not set yet'))
    expect(api.put).toHaveBeenLastCalledWith('/holidays/weekly', { days: [5] })
  })

  it('the month says so to the admin only when it is not set', async () => {
    const month = { holidays: [], exams: [], events: [], weekly_holidays: [] }
    answer({ '/calendar': month })
    const a = wrap(<MonthCalendar admin />)
    await screen.findByTestId('weekly-unset'); a.unmount()
    const b = wrap(<MonthCalendar />)
    await screen.findByText('Nothing this month.', { exact: false }).catch(() => screen.findByTestId('month-calendar'))
    expect(screen.queryByTestId('weekly-unset')).toBeNull(); b.unmount()
    answer({ '/calendar': { ...month, weekly_holidays: [5] } })
    wrap(<MonthCalendar admin />)
    await waitFor(() => expect(document.querySelector('[data-date]')).not.toBeNull())
    expect(screen.queryByTestId('weekly-unset')).toBeNull()
  })

  it('the router page shows it with a link and does not send it', async () => {
    const d = { mode: 'off', teacher_start: '09:00', staff_start: null, late_minutes: 10, away_minutes: 15, weekly_holidays: [5], fallback_start: null, missing: [], staff: 1, staff_without_login: 0 }
    answer({ '/presence/settings': d, '/presence/networks': [] })
    api.put.mockResolvedValue({ data: { data: d } })
    wrap(<PresenceSettings />)
    const box = await screen.findByTestId('presence-weekly')
    expect(within(box).getByRole('link')).toHaveAttribute('href', '/admin/academic/calendar')
    expect(screen.queryAllByRole('checkbox')).toHaveLength(0)
    fireEvent.submit(screen.getByTestId('presence-form'))
    await waitFor(() => expect(api.put).toHaveBeenCalled())
    expect(api.put.mock.calls[0][1]).not.toHaveProperty('weekly_holidays')
  })
})
