import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import MyAttendance from '../pages/r3/MyAttendance'
import PresenceSettings from '../pages/admin/settings/PresenceSettings'
import { PhoneAttendanceNote } from '../features/presence/PhoneAttendance'
import { startAppPresence } from '../features/presence/appPresence'
import { targetOf } from '../features/notifications/target'
import { MENU, buildNav } from '../nav/menu'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const answer = (map) => api.get.mockImplementation(u => Promise.resolve({ data: map[u] ?? { data: [] } }))
const INFO = { type: 'info', supported: true, permission: 'always', wifi: true, location: true, enrolled: true }
const uuid = '6f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f'

/** the app's side of the contract: `replies` by message type, a function or a message */
function app(replies) {
  const sent = []
  let hear
  const say = (m) => act(() => hear({ data: JSON.stringify(m) }))
  window.IPSLivePush = { getInfo: () => JSON.stringify({ device_uuid: uuid, app_version: '1.2.0', platform: 'android' }) }
  window.IPSLivePresence = {
    addEventListener: (_, fn) => { hear = fn },
    postMessage: (text) => { const m = JSON.parse(text); sent.push(m); const r = replies[m.type]; const out = typeof r === 'function' ? r(m) : r; if (out) queueMicrotask(() => hear({ data: JSON.stringify(out) })) },
  }
  return { sent, say, of: (type) => sent.filter(m => m.type === type) }
}
const me = (over = {}) => ({ '/presence/me': { data: { date: '2026-11-18', mode: 'on', row: null, on_leave: false, by_hand: false, gaps: [], phones: [], ...over } }, '/presence/requests': { days_back: 3, data: [] } })

beforeEach(() => {
  vi.clearAllMocks(); i18n.changeLanguage('en')
  useAuthStore.setState({ role: 'teacher', user: { id: 1, role: 'teacher' } })
  useInstitutionStore.setState({ modules: ['teacher_attendance'] })
  useUiStore.setState({ addToast: vi.fn(), openConfirm: ({ onConfirm }) => onConfirm() })
  api.post.mockResolvedValue({ data: { data: {} } }); api.put.mockResolvedValue({ data: { data: {} } })
})
afterEach(() => { delete window.IPSLivePresence; delete window.IPSLivePush })

// D383 (3), (4), (10) WIFI.2
describe('own attendance by the phone', () => {
  it('shows nothing of it in a browser or while the institution has it off', async () => {
    answer(me()); const a = wrap(<MyAttendance />)
    await screen.findByText('No attendance yet today.')
    expect(screen.queryByTestId('phone-attendance')).toBeNull()
    a.unmount(); app({ info: INFO }); answer(me({ mode: 'off' })); wrap(<MyAttendance />)
    await screen.findByText('No attendance yet today.')
    expect(screen.queryByTestId('phone-attendance')).toBeNull()
  })
  it('asks first, then gives the key to the app and nowhere else', async () => {
    let enrolled = false
    const it = app({ info: () => ({ ...INFO, enrolled }), enroll: () => { enrolled = true; return INFO } })
    answer(me())
    api.post.mockResolvedValue({ data: { data: { status: 'approved', key: 'K'.repeat(64), salt: 's1', away_minutes: 15, routers: [{ id: 1, hash: 'h' }], path: '/api/v1/presence' } } })
    wrap(<MyAttendance />)
    fireEvent.click(await screen.findByRole('button', { name: 'I agree, start' }))
    await waitFor(() => expect(it.of('enroll')).toEqual([{ type: 'enroll', key: 'K'.repeat(64), url: `${window.location.origin}/api/v1/presence`, awayMinutes: 15, salt: 's1', routers: [{ id: 1, hash: 'h' }] }]))
    expect(api.post).toHaveBeenCalledWith('/presence/phone', { device_uuid: uuid, app_version: '1.2.0', agreed: true }, { background: false })
    await screen.findByText('Automatic attendance is on')
    expect(document.body.textContent).not.toContain('KKKK')
    expect(JSON.stringify({ ...localStorage })).not.toContain('KKKK')
  })
  it('a second phone waits for the admin and is asked for by itself only once', async () => {
    app({ info: { ...INFO, enrolled: false } }); answer(me({ phones: [{ id: 3, status: 'approved' }] }))
    api.post.mockResolvedValue({ data: { data: { status: 'pending' } } })
    wrap(<MyAttendance />)
    await screen.findByText(/waiting for the admin/)
    expect(api.post).toHaveBeenCalledTimes(1)
    expect(api.post.mock.calls[0][1].agreed).toBe(false)
  })
  it('turn on location goes away when the app says that all is well', async () => {
    const it = app({ info: { ...INFO, permission: 'foreground' } }); answer(me({ phones: [{ id: 3, status: 'approved' }] }))
    wrap(<MyAttendance />)
    fireEvent.click(await screen.findByRole('button', { name: 'Turn on location' }))
    expect(it.of('ask')).toHaveLength(1)
    it.say(INFO)
    await screen.findByText('Automatic attendance is on')
    expect(screen.queryByRole('button', { name: 'Turn on location' })).toBeNull()
  })
  it('the buttons go through the app, which matches the router', async () => {
    const it = app({ info: INFO, mark: (m) => (m.event === 'in' ? { type: 'mark', ok: true } : { type: 'mark', error: 'not_school' }) }); answer(me())
    wrap(<MyAttendance />)
    fireEvent.click(await screen.findByRole('button', { name: 'Check in' }))
    await waitFor(() => expect(useUiStore.getState().addToast).toHaveBeenCalledWith('Sent'))
    fireEvent.click(screen.getByRole('button', { name: 'Check out' }))
    await waitFor(() => expect(useUiStore.getState().addToast).toHaveBeenCalledWith(expect.stringContaining("not on the school's Wi-Fi"), 'error'))
    expect(it.of('mark').map(m => m.event)).toEqual(['in', 'out'])
    expect(api.post).not.toHaveBeenCalled()
  })
  it('"by hand" is saved, also from a browser when the person has a phone', async () => {
    answer(me({ phones: [{ id: 3, status: 'approved' }] })); wrap(<MyAttendance />)
    fireEvent.click(await screen.findByRole('checkbox'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/presence/by-hand', { on: true }))
  })
  it('the dashboard line: in the app only, for staff only, not for one who gives it by hand', async () => {
    const it = app({ info: { ...INFO, location: false } }); answer(me()); const a = wrap(<PhoneAttendanceNote />)
    fireEvent.click(await screen.findByRole('button', { name: 'Turn on location' }))
    expect(it.of('ask')).toHaveLength(1)
    a.unmount(); api.get.mockClear(); useAuthStore.setState({ role: 'parent', user: { id: 2, role: 'parent' } })
    const b = wrap(<PhoneAttendanceNote />)
    expect(b.container.textContent).toBe(''); expect(api.get).not.toHaveBeenCalled()
  })
  it('a guardian signing in on the phone ends its key; a teacher does not', () => {
    const it = app({}); const stop = startAppPresence()
    useAuthStore.setState({ role: 'teacher', user: { id: 5, role: 'teacher' } })
    expect(it.of('forget')).toEqual([])
    useAuthStore.setState({ role: 'parent', user: { id: 6, role: 'parent' } })
    expect(it.of('forget')).toHaveLength(1); stop()
  })
  it('the reminder opens the own attendance, a waiting phone the router page', () => {
    expect(targetOf({ type: 'presence_off' }, 'institution_staff', MENU.institution_staff)).toBe('/staff/my-attendance')
    expect(targetOf({ type: 'request_waiting', data: { of: 'phone' } }, 'admin', buildNav('admin', { modules: ['teacher_attendance'], features: {}, release: 'R3' }))).toBe('/admin/settings/presence')
  })
})

describe('the router page of the admin', () => {
  const settings = { mode: 'off', teacher_start: null, staff_start: null, late_minutes: 10, away_minutes: 15, browser: false, weekly_holidays: [], fallback_start: null, missing: ['weekly_holidays', 'network'], staff: 0, staff_without_login: 0 }
  const maps = { '/presence/settings': { data: settings }, '/presence/networks': { data: [{ id: 1, bssid: 'a4:2b:b0:11:22:33', ssid: 'School', label: 'Office', registered_at: '2026-11-18T03:00:00Z', revoked_at: null }, { id: 2, bssid: 'a4:2b:b0:11:22:34', label: 'Old one', registered_at: '2026-11-18T03:00:00Z', revoked_at: '2026-11-19T03:00:00Z' }] },
    '/presence/phones': { data: [{ id: 7, name: 'Rahima', status: 'pending', app_version: '1.2.0' }, { id: 8, name: 'Karim', status: 'approved', app_version: '1.2.0', permission: 'denied' }] },
    '/presence/days': { data: { date: '2026-11-18', mode: 'trial', working_day: true, people: [{ user_id: 1, type: 'teacher', name: 'Rahima', check_in: '09:20', check_out: null, late: true, undecided: false, row: null, by_hand: false, phone: 'on' }] } },
    '/presence/gaps': { data: [{ id: 4, name: 'Karim', out_at: '2026-11-18T05:00:00Z', in_at: '2026-11-18T05:40:00Z', kind: 'gap', status: 'pending' }], meta: { current_page: 1, last_page: 1, total: 1 } },
    '/presence/review': { data: { clock: [], payroll: [], silent: [{ phone_id: 7, user_id: 1, name: 'Rahima', date: '2026-11-17', last_seen_at: null }], together: [{ user_ids: [1, 2], names: ['Rahima', 'Karim'], days: 6 }] } } }
  beforeEach(() => { useAuthStore.setState({ role: 'admin', user: { id: 9, role: 'admin' } }); answer(maps) })

  it('says what is missing, saves the rules and shows why it cannot be on', async () => {
    wrap(<PresenceSettings />)
    expect((await screen.findByTestId('presence-missing')).textContent).toContain('At least one router')
    expect(screen.getByTestId('presence-staff').textContent).toContain('give them a login')
    fireEvent.click(screen.getByRole('checkbox', { name: 'শুক্রবার' }))
    fireEvent.change(screen.getByLabelText('Start time for teachers'), { target: { value: '09:00' } })
    fireEvent.change(screen.getByLabelText('State'), { target: { value: 'on' } })
    api.put.mockRejectedValue({ response: { status: 422, data: { errors: { mode: ['Save a router first.'] } } } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await screen.findByText('Save a router first.')
    expect(api.put).toHaveBeenCalledWith('/presence/settings', { mode: 'on', teacher_start: '09:00', staff_start: null, late_minutes: 10, away_minutes: 15, weekly_holidays: [5] })
  })
  it('a router: typed in a browser, filled in by the app, and removed', async () => {
    const a = wrap(<PresenceSettings />)
    const list = await screen.findByTestId('router-list')
    expect(list.textContent).toContain('Office'); expect(list.textContent).not.toContain('Old one')
    expect(screen.queryByRole('button', { name: /present router/ })).toBeNull()
    fireEvent.click(within(list).getByRole('button', { name: 'Remove' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/presence/networks/1/revoke'))
    a.unmount(); app({ router: { type: 'router', bssid: 'aa:bb:cc:dd:ee:ff', ssid: 'School 5G' } }); wrap(<PresenceSettings />)
    fireEvent.click(await screen.findByRole('button', { name: /present router/ }))
    await waitFor(() => expect(screen.getByLabelText('Router address (BSSID)').value).toBe('aa:bb:cc:dd:ee:ff'))
    fireEvent.click(screen.getByRole('button', { name: 'Save router' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/presence/networks', { bssid: 'aa:bb:cc:dd:ee:ff', ssid: 'School 5G', label: null }))
  })
  it('phones, the day in the trial, the gaps and the list to check', async () => {
    wrap(<PresenceSettings />)
    fireEvent.click(screen.getByRole('tab', { name: 'Phones' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Approve' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/presence/phones/7/decision', { decision: 'approve' }))
    expect(screen.getByTestId('phone-list').textContent).toContain('Location or permission is off')
    fireEvent.click(screen.getByRole('tab', { name: 'Day list' }))
    expect((await screen.findByTestId('day-list')).textContent).toContain('09:20')
    screen.getByText(/does not go to the real attendance/)
    fireEvent.click(await screen.findByRole('button', { name: 'Do not accept' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/presence/gaps/4/decision', { decision: 'reject' }))
    fireEvent.click(screen.getByRole('tab', { name: 'To check' }))
    expect((await screen.findByTestId('review-silent')).textContent).toContain('Rahima')
    expect(screen.getByTestId('review-together').textContent).toContain('Rahima, Karim')
    expect(screen.getByTestId('review-clock').textContent).toContain('Nothing here')
  })
})

// D383 (5) WIFI.3
describe('attendance by the browser', () => {
  it('is there only when the institution has it on, and never inside the app', async () => {
    answer(me()); const a = wrap(<MyAttendance />)
    await screen.findByRole('button', { name: 'Send request' })
    expect(screen.queryByTestId('browser-attendance')).toBeNull()
    a.unmount(); app({ info: INFO }); answer(me({ browser: { status: null } })); wrap(<MyAttendance />)
    await screen.findByTestId('phone-attendance')
    expect(screen.queryByTestId('browser-attendance')).toBeNull()
  })
  it('asks first, then the buttons; a refusal of the server is shown', async () => {
    answer(me({ browser: { status: null } })); const a = wrap(<MyAttendance />)
    fireEvent.click(await screen.findByRole('button', { name: 'I agree, start' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/presence/browser', { agreed: true }))
    a.unmount(); answer(me({ browser: { status: 'pending' } })); const b = wrap(<MyAttendance />)
    await screen.findByText(/This browser waits for the admin/)
    expect(screen.queryByRole('button', { name: 'Check in' })).toBeNull()
    b.unmount(); answer(me({ browser: { status: 'approved' } })); wrap(<MyAttendance />)
    fireEvent.click(await screen.findByRole('button', { name: 'Check in' }))
    await waitFor(() => expect(useUiStore.getState().addToast).toHaveBeenCalledWith('Sent'))
    expect(api.post).toHaveBeenLastCalledWith('/presence/browser/mark', { event: 'in' })
    api.post.mockRejectedValue({ response: { status: 422, data: { message: 'Not on the Wi-Fi.' } } })
    await waitFor(() => expect(screen.getByRole('button', { name: 'Check out' })).toBeEnabled())
    fireEvent.click(screen.getByRole('button', { name: 'Check out' }))
    expect((await screen.findByRole('alert')).textContent).toBe('Not on the Wi-Fi.')
  })
  it('the admin switches it on and sees whether this browser matches', async () => {
    useAuthStore.setState({ role: 'admin', user: { id: 9, role: 'admin' } })
    const s = { mode: 'on', late_minutes: 10, away_minutes: 15, browser: false, browser_check: { here: false, known_at: null }, weekly_holidays: [5], missing: [], staff: 1, staff_without_login: 0 }
    api.put.mockResolvedValue({ data: { data: { ...s, browser: true } } })   // the server answers with the whole page's state
    answer({ '/presence/settings': { data: s } }); const a = wrap(<PresenceSettings />)
    fireEvent.click(await screen.findByRole('switch', { name: /iPhone or a browser/ }))
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/presence/settings', expect.objectContaining({ browser: true })))
    a.unmount(); answer({ '/presence/settings': { data: { ...s, browser: true, browser_check: { here: true, known_at: '2026-11-18T03:00:00Z' } } }, '/presence/phones': { data: [{ id: 3, name: 'Mina', status: 'approved', browser: true, app_version: 'web' }] } }); wrap(<PresenceSettings />)
    expect((await screen.findByTestId('presence-browser')).textContent).toContain('is recognised as being on')
    fireEvent.click(screen.getByRole('tab', { name: 'Phones' }))
    expect((await screen.findByTestId('phone-list')).textContent).toMatch(/Browser(?!.*web)/)
  })
})

// D383 (7) WIFI.4
it('the app of an admin or accountant is told to ask for the fingerprint or PIN, and no more after the logout', () => {
  useAuthStore.setState({ role: null, user: null })
  const it = app({}); const stop = startAppPresence()
  const last = () => it.of('lock').at(-1)?.on
  useAuthStore.setState({ role: 'accountant', user: { id: 7, role: 'accountant' } }); expect(last()).toBe(true)
  useAuthStore.getState().clearAuth(); expect(last()).toBe(false)
  useAuthStore.setState({ role: 'admin', user: { id: 8, role: 'admin' } }); expect(last()).toBe(true)
  useAuthStore.setState({ role: 'teacher', user: { id: 9, role: 'teacher' } }); expect(last()).toBe(false)
  expect(it.of('lock')).toHaveLength(4); stop()
})
