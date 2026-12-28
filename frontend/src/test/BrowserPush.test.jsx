import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { readFileSync, readdirSync } from 'node:fs'
import { join, resolve } from 'node:path'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import { startAppPush } from '../features/push/appPush'
import PushChoice from '../features/push/PushChoice'
import UserMenu from '../layouts/parts/UserMenu'

const fire = vi.hoisted(() => ({ fetchToken: vi.fn(), dropToken: vi.fn() }))
vi.mock('../features/push/firebasePush', () => fire)

const web = { project_id: 'p', api_key: 'a', app_id: 'b', sender_id: '1', vapid_key: 'v' }
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const signIn = (over = {}) => act(async () => useAuthStore.getState().setAuth(null, { id: 1, name: 'P', role: 'parent', ...over }))
const kept = () => JSON.parse(localStorage.getItem('browser_push'))

// D378 (3)-(4) WPUSH.2: push in an ordinary browser on an institution's site; Firebase is always a fake here
describe('push in the browser (D378 WPUSH.2)', () => {
  let stop, calls, preference, unsubscribe, registerWorker, asked, answer
  const permission = (now, reply = now) => {
    asked = vi.fn(async () => { window.Notification.permission = reply; return reply })
    vi.stubGlobal('Notification', { permission: now, requestPermission: asked })
  }
  const userAgent = (ua) => vi.spyOn(navigator, 'userAgent', 'get').mockReturnValue(ua)
  const puts = () => calls.filter(c => c[0] === 'put' && c[1] === '/push-device').map(c => c[2])

  beforeEach(() => {
    i18n.changeLanguage('en')
    localStorage.clear()
    useAuthStore.setState({ user: null, role: null, isAuthenticated: false })
    useUiStore.setState({ toasts: [] })
    calls = []; preference = { offered: true, on: true, web }; answer = () => ({ registered: true })
    api.defaults.adapter = async (config) => {
      calls.push([config.method, config.url, config.data ? JSON.parse(config.data) : null])
      const data = config.url.endsWith('/push-preference') ? preference : config.url.endsWith('/push-device') ? answer() : {}
      return { status: 200, headers: {}, config, statusText: '', data: { data } }
    }
    unsubscribe = vi.fn(async () => true)
    const registration = { pushManager: { getSubscription: async () => ({ unsubscribe }) } }
    registerWorker = vi.fn(async () => registration)
    Object.defineProperty(navigator, 'serviceWorker', { configurable: true, value: { register: registerWorker, ready: Promise.resolve(registration), getRegistration: async () => registration } })
    vi.stubGlobal('PushManager', class {})
    permission('default', 'granted')
    fire.fetchToken.mockReset().mockResolvedValue('tok-web'); fire.dropToken.mockReset().mockResolvedValue()
    stop = startAppPush()
  })
  afterEach(() => { stop(); vi.unstubAllGlobals(); vi.restoreAllMocks(); delete navigator.serviceWorker; delete window.IPSLivePush })

  it('asks nothing until the button is pressed, then registers this browser and keeps no token in it', async () => {
    await signIn()
    wrap(<PushChoice />)
    const button = await screen.findByText('Turn on in this browser')
    expect(screen.getByText(/only on your own phone or computer/)).toBeInTheDocument()
    expect([asked, registerWorker, fire.fetchToken].map(f => f.mock.calls.length)).toEqual([0, 0, 0])
    fireEvent.click(button)
    await screen.findByText('Messages are on in this browser.')
    expect(registerWorker).toHaveBeenCalledWith('/push-sw.js?v=1', { scope: '/', updateViaCache: 'none' })
    const { device_uuid, ...rest } = puts()[0]
    expect(rest).toEqual({ platform: 'web', app_version: 'web', push_token: 'tok-web' })
    expect(device_uuid).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/)
    expect(kept()).toEqual({ device: device_uuid, user: 1 })
    expect(JSON.stringify({ ...localStorage })).not.toContain('tok-web')

    fireEvent.click(screen.getByText('Turn off in this browser'))
    await screen.findByText('Turn on in this browser')
    expect(calls.filter(c => c[0] === 'delete')).toEqual([['delete', '/push-device', { device_uuid }]])
    expect([kept(), fire.dropToken.mock.calls.length, unsubscribe.mock.calls.length]).toEqual([null, 1, 1])
  })

  it('says what to do when the browser refuses, and offers the button again after a failure', async () => {
    await signIn()
    permission('default', 'denied')
    const first = wrap(<PushChoice />)
    fireEvent.click(await screen.findByText('Turn on in this browser'))
    expect(await screen.findByText(/set Notifications to Allow/)).toBeInTheDocument()
    expect(screen.queryByText('Turn on in this browser')).toBeNull()
    first.unmount()

    permission('default', 'granted')
    fire.fetchToken.mockRejectedValue(new Error('x'))
    wrap(<PushChoice />)
    fireEvent.click(await screen.findByText('Turn on in this browser'))
    expect(await screen.findByRole('alert')).toHaveTextContent('could not be turned on')
    expect(kept()).toBeNull()
    fire.fetchToken.mockResolvedValue('tok-web'); answer = () => ({ registered: false })     // a visiting head office admin
    fireEvent.click(screen.getByText('Turn on in this browser'))
    await waitFor(() => expect(puts()).toHaveLength(1))
    await waitFor(() => expect(screen.getByRole('alert')).toBeInTheDocument())
    expect(kept()).toBeNull()
  })

  it('shows nothing without the server\'s values, with the own switch off, or inside the app', async () => {
    await signIn()
    preference = { offered: true, on: true, web: null }
    let page = wrap(<PushChoice />)
    await screen.findByTestId('push-choice')
    expect(screen.queryByTestId('browser-push')).toBeNull(); page.unmount()
    preference = { offered: true, on: false, web }
    page = wrap(<PushChoice />)
    await screen.findByTestId('push-choice')
    expect(screen.queryByTestId('browser-push')).toBeNull(); page.unmount()
    preference = { offered: true, on: true, web }
    userAgent('Mozilla/5.0 (Linux; Android 14) IPSLiveAndroid/1.0.4')
    localStorage.setItem('browser_push', JSON.stringify({ device: 'd', user: 2 }))
    permission('granted')
    page = wrap(<PushChoice />)
    await screen.findByTestId('push-choice')
    expect(screen.queryByTestId('browser-push')).toBeNull()
    await signIn({ id: 2 })
    expect(puts()).toEqual([])
  })

  it('an iPhone outside its home screen gets the steps, and another browser without push nothing', async () => {
    await signIn()
    vi.unstubAllGlobals(); delete window.PushManager
    userAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1')
    const page = wrap(<PushChoice />)
    expect(await screen.findByText(/Add to Home Screen/)).toBeInTheDocument()
    expect(screen.queryByText('Turn on in this browser')).toBeNull(); page.unmount()
    userAgent('Mozilla/5.0 (X11; Linux) Old/1')
    wrap(<PushChoice />)
    await screen.findByTestId('push-choice')
    expect(screen.queryByTestId('browser-push')).toBeNull()
  })

  it('the same person\'s next opening refreshes the token; before a forced password change it does not', async () => {
    permission('granted')
    localStorage.setItem('browser_push', JSON.stringify({ device: 'dev-1', user: 1 }))
    await signIn({ must_change_password: true })
    expect(puts()).toEqual([])
    await signIn()
    await waitFor(() => expect(puts()).toEqual([{ device_uuid: 'dev-1', platform: 'web', app_version: 'web', push_token: 'tok-web' }]))
    expect(asked).not.toHaveBeenCalled()
  })

  it('somebody else on the same browser: the earlier person\'s messages stop and nothing starts by itself', async () => {
    permission('granted')
    localStorage.setItem('browser_push', JSON.stringify({ device: 'dev-1', user: 1 }))
    await signIn({ id: 2 })
    await waitFor(() => expect(unsubscribe).toHaveBeenCalled())
    expect([kept(), puts()]).toEqual([null, []])
    wrap(<PushChoice />)
    expect(await screen.findByText('Turn on in this browser')).toBeInTheDocument()
  })

  it('a logout stops the messages here, and a browser that does not answer does not hold it up', async () => {
    permission('granted')
    localStorage.setItem('browser_push', JSON.stringify({ device: 'dev-1', user: 1 }))
    await signIn()
    await waitFor(() => expect(puts()).toHaveLength(1))
    calls.length = 0
    wrap(<UserMenu user={{ name: 'P' }} />)
    fireEvent.click(screen.getByTestId('logout'))
    await waitFor(() => expect(useAuthStore.getState().user).toBeNull())
    expect(calls.map(c => c.slice(0, 2))).toEqual([['delete', '/push-device'], ['post', '/auth/logout']])
    expect([unsubscribe.mock.calls.length, fire.dropToken.mock.calls.length]).toEqual([1, 1])

    await signIn()
    vi.useFakeTimers()
    try {
      unsubscribe.mockReturnValue(new Promise(() => {}))
      fireEvent.click(screen.getByTestId('logout'))
      await act(() => vi.advanceTimersByTimeAsync(3100))
      expect(useAuthStore.getState().user).toBeNull()
    } finally { vi.useRealTimers() }
  })

  it('the platform\'s own people use the addresses of the central host (WPUSH.3), and an iPhone gets no steps there', async () => {
    await signIn({ id: 7, role: 'content_writer' })
    const page = wrap(<PushChoice />)
    fireEvent.click(await screen.findByText('Turn on in this browser'))
    await screen.findByText('Messages are on in this browser.')
    fireEvent.click(screen.getByText('Turn off in this browser'))
    await screen.findByText('Turn on in this browser')
    expect(calls.map(c => c.slice(0, 2))).toEqual([['get', '/writer/push-preference'], ['put', '/writer/push-device'], ['delete', '/writer/push-device']])
    page.unmount()
    vi.unstubAllGlobals(); delete window.PushManager
    userAgent('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Safari/604.1')
    wrap(<PushChoice />)
    await screen.findByTestId('push-choice')
    expect(screen.queryByTestId('browser-push')).toBeNull()
  })

  it('only the lazy file imports Firebase, and only its app and messaging parts', () => {
    const files = (dir) => readdirSync(dir, { withFileTypes: true }).flatMap(f => (f.isDirectory() ? files(join(dir, f.name)) : [join(dir, f.name)]))
    const found = files(resolve(process.cwd(), 'src')).filter(f => !f.includes('/test/')).flatMap(f => [...readFileSync(f, 'utf8').matchAll(/from '(@?firebase[^']*)'/g)].map(m => [f.split('/').pop(), m[1]]))
    expect(found).toEqual([['firebasePush.js', 'firebase/app'], ['firebasePush.js', 'firebase/messaging']])
    expect(readFileSync(resolve(process.cwd(), 'src/features/push/browserPush.js'), 'utf8')).toContain("import('./firebasePush')")
  })
})
