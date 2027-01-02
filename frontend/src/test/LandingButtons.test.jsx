import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within, act } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import Landing from '../pages/central/Landing'
import Signup from '../pages/central/Signup'
import LandingButton from '../features/landing/LandingButton'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../store/authStore', async (orig) => ({ ...(await orig()), ensureCsrf: () => Promise.resolve() }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const type = (key, en) => ({ key, label: { en, bn: en }, modules: [{ key: 'fees', free: false, monthly_price: '250.00' }] })
const platform = (over = {}) => ({ data: { data: { name: 'SN-LMS', base_domain: 'snlms.test', core_modules: [], signup_open: true, video: null,
  types: [type('school', 'School'), type('college', 'College'), type('coaching', 'Coaching')], ...over } } })

// D396 LBTN.1: the new buttons of the SN-LMS landing page
describe('landing buttons (D396 LBTN.1)', () => {
  let watch
  beforeEach(() => {
    api.get.mockReset(); api.post.mockReset(); i18n.changeLanguage('en'); useUiStore.setState({ addToast: () => {} })
    vi.stubGlobal('IntersectionObserver', class { constructor(cb) { watch = cb; this.seen = []; watch.els = this.seen } observe(el) { this.seen.push(el) } disconnect() {} })
  })
  afterEach(() => vi.unstubAllGlobals())

  it('arrow keys move the chosen institution type and the pill goes with it', async () => {
    api.get.mockResolvedValue(platform()); wrap(<Landing />)
    const tabs = await screen.findByRole('tablist')
    fireEvent.keyDown(screen.getByRole('tab', { name: 'School' }), { key: 'ArrowRight' })
    expect(screen.getByRole('tab', { name: 'College' })).toHaveAttribute('aria-selected', 'true')
    expect(screen.getByRole('tab', { name: 'College' })).toHaveFocus()
    expect(tabs.querySelector('.lnd-pill').style.getPropertyValue('--x4')).toBe('1')
    fireEvent.keyDown(tabs, { key: 'ArrowLeft' }); fireEvent.keyDown(tabs, { key: 'ArrowLeft' })
    expect(screen.getByRole('tab', { name: 'Coaching' })).toHaveAttribute('aria-selected', 'true')
  })

  it('the bottom bar comes after the hero, leaves at registration, and has no registration while it is closed', async () => {
    api.get.mockResolvedValue(platform()); const { unmount } = wrap(<Landing />)
    const dock = await screen.findByTestId('landing-dock')
    const [hero, join] = watch.els, at = (target, isIntersecting, top = 900) => act(() => watch([{ target, isIntersecting, boundingClientRect: { top } }]))
    expect(dock).toHaveAttribute('data-on', 'false')
    at(hero, false, -300); expect(dock).toHaveAttribute('data-on', 'true')
    expect(within(dock).getByText('Register an institution')).toBeInTheDocument()
    at(join, true, 300); expect(dock).toHaveAttribute('data-on', 'false')
    at(join, false, -500); expect(dock).toHaveAttribute('data-on', 'false')
    unmount()
    api.get.mockResolvedValue(platform({ signup_open: false })); wrap(<Landing />)
    expect(within(await screen.findByTestId('landing-dock')).queryByText('Register an institution')).toBeNull()
  })

  it('only a mouse pulls the main button, never a finger', () => {
    render(<LandingButton beam>Go</LandingButton>)
    const beam = screen.getByRole('button', { name: 'Go' }).parentElement
    beam.getBoundingClientRect = () => ({ left: 0, top: 0, width: 100, height: 40 })
    const go = (pointerType) => {
      for (const n of ['pointerover', 'pointermove']) { const e = new MouseEvent(n, { bubbles: true, clientX: 100, clientY: 20 }); Object.defineProperty(e, 'pointerType', { value: pointerType }); fireEvent(beam, e) }
    }
    go('touch'); expect(beam.style.transform).toBe('')
    fireEvent(beam, new MouseEvent('pointerout', { bubbles: true }))
    go('mouse'); expect(beam.style.transform).toBe('translate(6px, 0px)')
    fireEvent(beam, new MouseEvent('pointerout', { bubbles: true })); expect(beam.style.transform).toBe('')
  })

  it('the signup button says "Sent" only after the server accepted the form; a refusal gives the button back', async () => {
    api.get.mockResolvedValue(platform()); wrap(<Signup />)
    const form = await screen.findByTestId('signup-form'), fill = (l, value) => fireEvent.change(within(form).getByLabelText(l), { target: { value } })
    fill('Institution name', 'Rose School'); fill('Web address (small letters, digits, -)', 'rose'); fill('Your name (principal / owner)', 'Head')
    fill('Your mobile number', '01711000001'); fill('Password', 'Secret-pass-42'); fill('Password again', 'Secret-pass-42')
    api.post.mockRejectedValueOnce({ response: { data: { errors: { slug: ['Taken'] } } } })
    fireEvent.click(within(form).getByRole('button', { name: 'Register an institution' }))
    expect(await screen.findByText('Taken')).toBeInTheDocument()
    const button = within(form).getByRole('button', { name: 'Register an institution' }); expect(button).toBeEnabled()
    let accept; api.post.mockReturnValueOnce(new Promise(r => { accept = r }))
    fill('Web address (small letters, digits, -)', 'rose-2'); fireEvent.click(button)
    await waitFor(() => expect(button).toHaveAccessibleName('Sending…')); expect(button).toBeDisabled()
    await act(async () => accept({ data: { data: { institution_id: 5, public_id: 'pid', status: 'pending' } } }))
    await waitFor(() => expect(button).toHaveAccessibleName('Sent'))
    expect(await screen.findByTestId('signup-verify')).toBeInTheDocument()
  })
})
