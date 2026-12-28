import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import '../i18n'
import api from '../api/axios'
import MonthCalendar from '../pages/calendar/MonthCalendar'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))

// CAL.2 follow-up: on a computer in Bangladesh the title said January above the days of February
describe('the title of the month calendar', () => {
  afterEach(() => { vi.useRealTimers(); vi.unstubAllEnvs() })

  it.each(['Asia/Dhaka', 'America/New_York', 'UTC'])('names the month that is asked and shown (%s)', async (zone) => {
    vi.stubEnv('TZ', zone)
    expect(Intl.DateTimeFormat().resolvedOptions().timeZone).toBe(zone)
    vi.useFakeTimers({ toFake: ['Date'], now: new Date('2027-02-10T06:00:00Z') })
    api.get.mockResolvedValue({ data: { data: { holidays: [], exams: [], events: [], weekly_holidays: [5] } } })
    const { container } = render(<QueryClientProvider client={new QueryClient()}><MemoryRouter><MonthCalendar /></MemoryRouter></QueryClientProvider>)
    const title = await screen.findByTestId('month-title')
    expect(title).toHaveTextContent('ফেব্রুয়ারি 2027')
    expect(api.get).toHaveBeenLastCalledWith('/calendar', { params: { month: '2027-02' } })
    fireEvent.click(screen.getAllByRole('button')[1])
    expect(title).toHaveTextContent('মার্চ 2027')
    expect(await screen.findByText('31')).toBeInTheDocument()
    expect(container.querySelector('[data-date="2027-03-31"]')).not.toBeNull()
  })
})
