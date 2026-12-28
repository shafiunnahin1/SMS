import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { startAppAlarm } from '../features/alarm/appAlarm'
import { forgetAppPhone } from '../features/push/appPush'
import AlarmChoice from '../features/alarm/AlarmChoice'
import AlarmSwitch from '../pages/admin/settings/AlarmSwitch'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const state = { institution_on: true, applies: true, on: true, minutes: 30, min: 5, max: 180, missing: null, times: ['2026-12-15T07:30:00+06:00'] }
const answer = (data) => ({ data: { data } })
/** the app's side of the contract in owner/sound-alarm-session-brief.md */
function app(info) {
  const heard = []
  const a = { onmessage: null, postMessage: (text) => { const m = JSON.parse(text); heard.push(m); if (m.type === 'info' && info) queueMicrotask(() => act(() => a.onmessage({ data: JSON.stringify({ type: 'info', ...info }) }))) } }
  window.IPSLiveAlarm = a
  return heard
}

describe('the morning alarm (D386 WAKE.1)', () => {
  beforeEach(() => {
    for (const f of ['get', 'put', 'delete']) api[f].mockReset()
    api.delete.mockResolvedValue(answer({}))
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: { id: 1, role: 'parent' }, role: 'parent' })
    useInstitutionStore.setState({ modules: ['academic_calendar'] })
  })
  afterEach(() => { delete window.IPSLiveAlarm })

  it('a person sees the next alarm, changes the minutes and turns it off; the app gets each new list', async () => {
    const heard = app({ exact: false, notifications: true })
    api.get.mockResolvedValue(answer(state))
    wrap(<AlarmChoice />)
    expect((await screen.findByTestId('alarm-next')).textContent).toMatch(/15.*7:30/)
    fireEvent.click(await screen.findByRole('button', { name: 'Give permission' }))
    expect(heard).toContainEqual({ type: 'ask' })
    api.put.mockResolvedValueOnce(answer({ ...state, minutes: 60, times: ['2026-12-15T07:00:00+06:00'] }))
    fireEvent.change(screen.getByRole('combobox'), { target: { value: '60' } })
    await waitFor(() => expect(heard).toContainEqual({ type: 'set', at: ['2026-12-15T07:00:00+06:00'] }))
    expect(api.put).toHaveBeenLastCalledWith('/alarm', { minutes: 60 })
    api.put.mockResolvedValueOnce(answer({ ...state, on: false, times: [] }))
    fireEvent.click(screen.getByRole('switch'))
    await waitFor(() => expect(heard.at(-1)).toEqual({ type: 'set', at: [] }))
    expect(screen.queryByRole('combobox')).toBeNull()
  })

  it('says why nothing rings, and is not there where the institution switched it off', async () => {
    api.get.mockResolvedValueOnce(answer({ ...state, missing: 'weekly', times: [] }))
    const one = wrap(<AlarmChoice />)
    await screen.findByText(/has not set its weekly holiday/)
    expect(screen.queryByRole('button', { name: 'Give permission' })).toBeNull()   // a browser
    one.unmount()
    api.get.mockResolvedValueOnce(answer({ ...state, institution_on: false }))
    wrap(<AlarmChoice />)
    await waitFor(() => expect(api.get).toHaveBeenCalledTimes(2))
    expect(screen.queryByTestId('alarm-choice')).toBeNull()
  })

  it('the app gets the list after a login and forgets it at a logout, not when the login ran out', async () => {
    useAuthStore.setState({ user: null })
    api.get.mockResolvedValue(answer(state))
    const stop = startAppAlarm()
    act(() => useAuthStore.setState({ user: { id: 2, role: 'student' } }))
    expect(api.get).not.toHaveBeenCalled()   // a browser
    const heard = app()
    act(() => useAuthStore.setState({ user: { id: 3, role: 'teacher' } }))
    await waitFor(() => expect(heard).toEqual([{ type: 'set', at: state.times }]))
    act(() => useAuthStore.setState({ user: null }))
    expect(heard).toHaveLength(1)
    await forgetAppPhone()
    expect(heard.at(-1)).toEqual({ type: 'clear' })
    stop()
  })

  it('the admin switches it for everybody and is told when the weekly holiday is missing', async () => {
    api.get.mockResolvedValue(answer({ enabled: true, weekly_set: false }))
    api.put.mockResolvedValue(answer({ enabled: false, weekly_set: false }))
    wrap(<AlarmSwitch />)
    await screen.findByText(/weekly holiday is not set yet/)
    expect(screen.getByRole('link')).toHaveAttribute('href', '/admin/academic/calendar')
    fireEvent.click(screen.getByRole('switch'))
    await waitFor(() => expect(screen.getByRole('switch')).not.toBeChecked())
    expect(api.put).toHaveBeenCalledWith('/admin/settings/alarm', { enabled: false })
  })
})
