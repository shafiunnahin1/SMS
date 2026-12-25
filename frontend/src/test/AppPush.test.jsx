import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import { APP_EVENT, startAppPush } from '../features/push/appPush'
import PushChoice from '../features/push/PushChoice'
import UserMenu from '../layouts/parts/UserMenu'

const info = { device_uuid: '6f1c2d3e-4b5a-4c6d-8e7f-0a1b2c3d4e5f', platform: 'android', app_version: '1.1.0', permission: 'granted', push_token: 'tok-1' }
const sent = { device_uuid: info.device_uuid, platform: 'android', app_version: '1.1.0', push_token: 'tok-1' }
const app = (over = {}) => { window.IPSLivePush = { getInfo: () => JSON.stringify({ ...info, ...over }), requestPermission: vi.fn() } }
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const signIn = (over = {}) => act(() => useAuthStore.getState().setAuth(null, { id: 1, name: 'P', role: 'parent', ...over }))

// D365 (8) PUSH.2: the contract with the IPS Live app (owner/push-github-session-brief.md)
describe('the site inside the IPS Live app (D365 PUSH.2)', () => {
  let stop, calls, answer
  beforeEach(() => {
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: null, role: null, isAuthenticated: false })
    useUiStore.setState({ toasts: [] })
    calls = []; answer = () => ({ status: 200, data: { data: {} } })
    api.defaults.adapter = async (config) => {
      calls.push([config.method, config.url, config.data ? JSON.parse(config.data) : null])
      const r = { headers: {}, config, statusText: '', ...answer(config) }
      if (r.status >= 400) throw Object.assign(new Error('x'), { config, response: r })
      return r
    }
    stop = startAppPush()
  })
  afterEach(() => { stop(); delete window.IPSLivePush })

  it('registers after a login, on the app\'s event and after a password change, and not before the forced change', async () => {
    app()
    window.dispatchEvent(new Event(APP_EVENT))
    expect(calls).toEqual([])                                           // nobody is signed in
    signIn({ must_change_password: true })
    expect(calls).toEqual([])
    act(() => useAuthStore.getState().updateUser({ must_change_password: false }))
    await waitFor(() => expect(calls).toEqual([['put', '/push-device', sent]]))
    app({ push_token: null, permission: 'denied' })
    window.dispatchEvent(new Event(APP_EVENT))
    await waitFor(() => expect(calls[1]).toEqual(['put', '/push-device', { ...sent, push_token: null }]))
  })

  it('does nothing in a browser, in an app with a broken answer, or for a platform user', async () => {
    signIn()
    window.IPSLivePush = { getInfo: () => 'not json' }
    window.dispatchEvent(new Event(APP_EVENT))
    app()
    signIn({ role: 'super_admin' })
    expect(calls).toEqual([])
  })

  it('a failed registration says nothing and keeps the person signed in', async () => {
    app()
    for (const status of [401, 409, 500]) { answer = () => ({ status, data: {} }); signIn({ id: status }) }
    await waitFor(() => expect(calls).toHaveLength(3))
    await act(async () => {})
    expect(useAuthStore.getState().user.id).toBe(500)
    expect(useUiStore.getState().toasts).toEqual([])
  })

  it('forgets the phone just before the logout, and a failure does not stop the logout', async () => {
    app()
    signIn()
    answer = (c) => ({ status: c.method === 'delete' ? 500 : 200, data: {} })
    wrap(<UserMenu user={{ name: 'P' }} />)
    await waitFor(() => expect(calls).toHaveLength(1))
    calls.length = 0
    fireEvent.click(screen.getByTestId('logout'))
    await waitFor(() => expect(useAuthStore.getState().user).toBeNull())
    expect(calls.map(c => c.slice(0, 2))).toEqual([['delete', '/push-device'], ['post', '/auth/logout']])
    expect(calls[0][2]).toEqual({ device_uuid: info.device_uuid })
  })

  it('the person\'s own switch, and the phone\'s permission', async () => {
    app({ permission: 'default' })
    let on = true
    answer = (c) => { if (c.method === 'put') on = JSON.parse(c.data).on; return { status: 200, data: { data: { offered: true, on } } } }
    wrap(<PushChoice />)
    fireEvent.click(await screen.findByText('Give permission'))
    expect(window.IPSLivePush.requestPermission).toHaveBeenCalled()
    app({ permission: 'denied' })
    act(() => { window.dispatchEvent(new Event(APP_EVENT)) })
    expect(screen.getByText(/not allowed on this phone/)).toBeInTheDocument()
    fireEvent.click(screen.getByRole('switch'))
    await waitFor(() => expect(screen.getByRole('switch')).not.toBeChecked())
    expect(calls.at(-1)).toEqual(['put', '/push-preference', { on: false }])
    expect(screen.queryByText(/not allowed on this phone/)).toBeNull()
  })

  it('no switch where the institution does not push', async () => {
    answer = () => ({ status: 200, data: { data: { offered: false, on: true } } })
    wrap(<PushChoice />)
    await waitFor(() => expect(calls).toHaveLength(1))
    expect(screen.queryByTestId('push-choice')).toBeNull()
  })
})
