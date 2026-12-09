import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import Landing from '../pages/central/Landing'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../store/authStore', async (orig) => ({ ...(await orig()), ensureCsrf: () => Promise.resolve() }))
// the real scene needs WebGL; here a stand-in proves which view the page chose and that "normal view" goes back
vi.mock('../features/landing/Campus3D', () => ({ default: ({ onPlain }) => <div data-testid="campus3d"><button onClick={() => onPlain('user')}>plain</button></div> }))

const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const platform = { name: 'SN-LMS', base_domain: 'snlms.test', core_modules: [], signup_open: true, video: null,
  types: [{ key: 'school', label: { en: 'School', bn: 'School' }, modules: [{ key: 'fees', free: false, monthly_price: '250.00' }] }] }
const setDevice = ({ reduced = false, webgl = true }) => {
  window.matchMedia = vi.fn().mockReturnValue({ matches: reduced, addEventListener() {}, removeEventListener() {} })
  vi.spyOn(HTMLCanvasElement.prototype, 'getContext').mockImplementation((k) => (webgl && String(k).startsWith('webgl') ? {} : null))
}

// D258/D259 LND.2: the 3D campus only where it can run; the plain D251 page is always there for readers and the fallback
describe('SN-LMS 3D landing campus (D258/D259)', () => {
  beforeEach(() => { api.get.mockReset(); api.get.mockResolvedValue({ data: { data: platform } }); i18n.changeLanguage('en'); window.sessionStorage.clear() })
  afterEach(() => vi.restoreAllMocks())

  it('shows the campus with WebGL and keeps the plain page for screen readers', async () => {
    setDevice({})
    wrap(<Landing />)
    expect(await screen.findByTestId('campus3d')).toBeInTheDocument()
    expect((await screen.findByTestId('landing-modules')).closest('.sr-only')).not.toBeNull()
  })

  it('stays plain when the visitor asked for less motion', async () => {
    setDevice({ reduced: true })
    wrap(<Landing />)
    expect((await screen.findByTestId('landing-modules')).closest('.sr-only')).toBeNull()
    expect(screen.queryByTestId('campus3d')).toBeNull()
  })

  it('stays plain without WebGL', async () => {
    setDevice({ webgl: false })
    wrap(<Landing />)
    expect((await screen.findByTestId('landing-modules')).closest('.sr-only')).toBeNull()
    expect(screen.queryByTestId('campus3d')).toBeNull()
  })

  it('"normal view" switches to the plain page and remembers it for the visit', async () => {
    setDevice({})
    wrap(<Landing />)
    fireEvent.click(await screen.findByText('plain'))
    expect(screen.queryByTestId('campus3d')).toBeNull()
    expect(window.sessionStorage.getItem('snlms.landing.plain')).toBe('1')
  })
})
