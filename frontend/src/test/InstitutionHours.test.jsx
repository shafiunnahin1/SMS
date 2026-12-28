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
import MyAttendance from '../pages/r3/MyAttendance'
import PresenceSettings from '../pages/admin/settings/PresenceSettings'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const answer = (map) => api.get.mockImplementation((u) => Promise.resolve({ data: { data: map[u] ?? [] } }))
const none = { teacher_start: null, teacher_end: null, staff_start: null, staff_end: null, student_start: null, student_end: null, programs: [] }
const type = (el, value) => fireEvent.change(el, { target: { value } })

// D386 (2) HRS.2: the regular hours and special ones by date are one form on the academic calendar
describe('the hours of the institution', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {} })
    useAuthStore.setState({ role: 'admin', user: { id: 1, role: 'admin' } })
    useInstitutionStore.setState({ modules: ['academic_calendar', 'teacher_attendance'] })
  })

  it('adds winter hours with a class of its own, shows why it is refused, and saves', async () => {
    answer({ '/institution-hours': { regular: { ...none, teacher_start: '08:00' }, special: [] }, '/programs': [{ id: 3, name: 'Play' }] })
    api.put.mockRejectedValueOnce({ response: { status: 422, data: { errors: { 'special.0.to': ['The last date is before the first.'] } } } })
    wrap(<CalendarAdmin />)
    fireEvent.click(await screen.findByRole('tab', { name: 'Hours' }))
    const form = await screen.findByTestId('hours-form')
    expect(within(form).getAllByLabelText('Start')[0]).toHaveValue('08:00')
    fireEvent.click(screen.getByRole('button', { name: 'Add special hours' }))
    const card = within(screen.getByTestId('hours-special'))
    type(card.getByLabelText(/Name/), 'Winter'); type(card.getByLabelText('First date'), '2026-12-31'); type(card.getByLabelText('Last date'), '2026-12-01')
    type(card.getAllByLabelText('Start')[0], '09:00')
    fireEvent.click(card.getByRole('button', { name: /^Different time/ }))
    const row = within(screen.getByTestId('hours-class'))
    type(row.getByRole('combobox'), '3'); type(row.getByLabelText('Start'), '10:00')
    fireEvent.submit(form)
    await screen.findByText('The last date is before the first.')
    const winter = { ...none, name: 'Winter', from: '2026-12-01', to: '2027-01-31', teacher_start: '09:00', programs: [{ program_id: 3, start: '10:00', end: null }] }
    api.put.mockResolvedValueOnce({ data: { data: { regular: { ...none, teacher_start: '08:00' }, special: [{ ...winter, active: true }] } } })
    type(card.getByLabelText('First date'), '2026-12-01'); type(card.getByLabelText('Last date'), '2027-01-31')
    fireEvent.submit(form)
    await screen.findByText('In use today')
    expect(api.put).toHaveBeenLastCalledWith('/institution-hours', { regular: { ...none, teacher_start: '08:00' }, special: [winter] })
    expect(within(screen.getByTestId('hours-special')).getByText('In use today')).toBeTruthy()
    fireEvent.click(within(screen.getByTestId('hours-special')).getAllByRole('button', { name: 'Remove' })[0])
    expect(screen.queryByTestId('hours-special')).toBeNull()
  })

  it('a reader sees the own hours under the month', async () => {
    answer({ '/calendar': { holidays: [], exams: [], events: [], weekly_holidays: [5], hours: [{ class: null, name: null, from: null, to: null, start: '08:00', end: '14:00' }, { class: 'Play', name: 'Winter', from: '2026-12-01', to: '2027-01-31', start: '09:00', end: null }] } })
    wrap(<MonthCalendar />)
    const box = await screen.findByTestId('month-hours')
    expect(box.textContent).toMatch(/Regular hours: 8:00\s?am – 2:00\s?pm/i)
    expect(box.textContent).toMatch(/Play · Winter .*9:00\s?am/i)
  })

  it('the own attendance shows the hours of the day', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: u === '/presence/me' ? { data: { date: '2026-12-15', row: null, on_leave: false, start: '09:00', end: '14:00' } } : { days_back: 3, data: [] } }))
    wrap(<MyAttendance />)
    expect((await screen.findByTestId('own-hours')).textContent).toMatch(/Hours: 9:00\s?am – 2:00\s?pm/i)
  })

  it('the router page shows the start times of today and sends none', async () => {
    const d = { mode: 'off', teacher_start: '08:00', staff_start: null, late_minutes: 10, away_minutes: 15, weekly_holidays: [5], fallback_start: null, missing: [], staff: 1, staff_without_login: 0, today: { name: 'Winter', teacher_start: '09:00', staff_start: null } }
    answer({ '/presence/settings': d, '/presence/networks': [] })
    api.put.mockResolvedValue({ data: { data: d } })
    wrap(<PresenceSettings />)
    const box = await screen.findByTestId('presence-weekly')
    expect(box.textContent).toMatch(/9:00\s?am/i); expect(box).toHaveTextContent('Winter')
    fireEvent.submit(screen.getByTestId('presence-form'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/presence/settings', { mode: 'off', late_minutes: 10, away_minutes: 15 }))
  })
})
