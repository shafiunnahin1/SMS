import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { render, screen, fireEvent, waitFor, act } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { PublicHome } from '../pages/public/PublicSite'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const base = { name: 'Fixture School', logo_url: null, programs: [], notices: [{ id: 1, title: 'Open day', published_at: '2026-10-01T10:00:00+06:00' }] }
const DATA = {
  '/public/teachers': [{ id: 7, name: 'Fixture Teacher', designation: 'Teacher', subjects: ['Science'], photo_url: '/t7.png' }],
  '/public/people': [{ id: 1, kind: 'founder', name: 'Fixture Founder', position: 'Founder', bio: 'Fixture message' }, { id: 2, kind: 'committee', name: 'Fixture Member', position: 'Chair' }],
  '/public/achievers': [{ id: 3, name: 'Fixture Achiever', achievement: 'First place', year: 2026 }],
  '/public/testimonials': [{ id: 4, class_label: 'Class 2 parent', comment: 'Fixture comment' }],
}
const at = (settings, data = DATA, site = {}) => {
  api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/public/site' ? { ...base, ...site, settings: { contact: {}, ...settings } } : (data[u] ?? []) } }))
  return render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PublicHome /></MemoryRouter></QueryClientProvider>)
}

// D327 WEBD.5: glossy shows its sections from the institution's own people, achievers, comments, notices and contact; no admission
// button while closed; sections without data are hidden; no made-up figures. Synthetic data only.
describe('glossy public home (D327 WEBD.5)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en') })

  it('shows its sections from the institution data and the admission button while open', async () => {
    at({ home_design: 'glossy', admission_open: true, hero_url: '/hero.jpg', headline: 'Fixture headline', contact: { address: 'Fixture road', phone: '01700000000', facebook_url: 'https://example.test/page', map_url: 'https://example.test/map' } })
    expect(await screen.findByTestId('glossy-home')).toHaveTextContent('Fixture headline')
    for (const id of ['glossy-hero', 'glossy-dock', 'glossy-why', 'glossy-about', 'glossy-notices', 'glossy-cta', 'glossy-contact']) expect(screen.getByTestId(id)).toBeInTheDocument()
    expect(await screen.findByTestId('glossy-gallery')).toBeInTheDocument()
    expect(await screen.findByTestId('glossy-founder')).toHaveTextContent('Fixture message')
    expect(await screen.findByTestId('glossy-teachers')).toHaveTextContent('Fixture Teacher')
    expect(await screen.findByTestId('glossy-committee')).toHaveTextContent('Fixture Member')
    expect(await screen.findByTestId('glossy-achievers')).toHaveTextContent('First place')
    expect(await screen.findByTestId('glossy-voices')).toHaveTextContent('Fixture comment')
    expect(screen.getByTestId('glossy-facebook')).toHaveAttribute('href', 'https://example.test/page')
    expect(screen.getByTestId('glossy-map')).toHaveAttribute('href', 'https://example.test/map')
    expect(screen.getByTestId('glossy-apply')).toBeInTheDocument()
    expect(screen.queryByText(/2000\+|98%/)).toBeNull()
  })

  it('no admission button while closed; sections without data are hidden', async () => {
    at({ home_design: 'glossy', admission_open: false }, {})
    await screen.findByTestId('glossy-home')
    expect(screen.queryByTestId('glossy-apply')).toBeNull()
    for (const id of ['glossy-founder', 'glossy-teachers', 'glossy-committee', 'glossy-achievers', 'glossy-voices', 'glossy-contact']) expect(screen.queryByTestId(id)).toBeNull()
    expect(await screen.findByTestId('glossy-gallery')).toHaveTextContent('Sample picture')   // D368: no longer hidden, the drawings are shown
  })

  // D364 WEBD.7: the institution's own statistics, floating cards, office hours and FAQ; empty ones hidden; the map without a tap (D370);
  // its own top bar and footer; the phone menu closes on Escape and on a link
  it('shows the owner-sample sections from settings, and the map once the visitor scrolls to it', async () => {
    at({ home_design: 'glossy', admission_open: true, office_hours: 'Sat-Thu 8-2',
      stats: [{ value: '800+', label: 'Students' }, { value: '', label: '' }], float_cards: [{ value: '01-10', label: 'Classes' }],
      faq: [{ q: 'When is admission?', a: 'In January.' }], contact: { address: 'Fixture road', map_url: 'https://example.test/map' } })
    await screen.findByTestId('glossy-home')
    expect(screen.getByTestId('glossy-topbar')).toBeInTheDocument()
    expect(screen.getByTestId('glossy-footer')).toHaveTextContent('Fixture School')
    expect(screen.getByTestId('glossy-hours')).toHaveTextContent('Sat-Thu 8-2')
    expect(screen.getByTestId('glossy-stats')).toHaveTextContent('800+')
    expect(screen.getByTestId('glossy-stats').querySelectorAll('.g-stat')).toHaveLength(1)
    expect(screen.getAllByTestId('glossy-float')).toHaveLength(1)
    expect(screen.getByTestId('glossy-faq')).toHaveTextContent('When is admission?')
    expect(screen.queryByTestId('glossy-map-frame')).toBeNull()
    expect(screen.queryByTestId('glossy-map-load')).toBeNull()   // D370: the tap button of D364 is gone
    fireEvent.scroll(window)                                     // jsdom draws nothing: every box counts as on the screen
    expect(screen.getByTestId('glossy-map-frame').getAttribute('src')).toContain('output=embed')
    expect(screen.getByTestId('glossy-map')).toHaveAttribute('href', 'https://example.test/map')
    expect(screen.getByTestId('glossy-login')).toHaveAttribute('href', '/login')
    fireEvent.click(screen.getByTestId('glossy-mode'))
    expect(document.documentElement.classList.contains('dark')).toBe(true)
    fireEvent.click(screen.getByTestId('glossy-mode'))
    expect(document.documentElement.classList.contains('dark')).toBe(false)
    fireEvent.click(screen.getByTestId('public-menu-toggle'))
    expect(screen.getByTestId('public-menu')).toBeInTheDocument()
    fireEvent.keyDown(document, { key: 'Escape' })
    expect(screen.queryByTestId('public-menu')).toBeNull()
    fireEvent.click(screen.getByTestId('public-menu-toggle'))
    fireEvent.click(screen.getByTestId('public-menu').querySelector('a'))
    expect(screen.queryByTestId('public-menu')).toBeNull()
  })

  it('hides statistics, cards, hours, FAQ and the map without settings', async () => {
    at({ home_design: 'glossy' }, {})
    await screen.findByTestId('glossy-home')
    for (const id of ['glossy-stats', 'glossy-float', 'glossy-hours', 'glossy-faq', 'glossy-location']) expect(screen.queryByTestId(id)).toBeNull()
  })
})

// D370 WEBD.8: the institution's Facebook page and the map stand in frames that come by themselves, each only when the visitor scrolls near
// it; the two buttons are always there; an empty link or address hides its part; the other designs have no frame. Synthetic data only.
describe('the Facebook page and the map on the glossy home (D370 WEBD.8)', () => {
  const contact = { address: 'Fixture road', facebook_url: 'https://www.facebook.com/fixture.page/?ref=x', map_url: 'https://example.test/map' }
  const frames = () => document.querySelectorAll('iframe').length
  let tops   // how far below the upper edge of the screen a box stands (jsdom draws nothing); a box not named is far away
  const scroll = (now) => { tops = now; fireEvent.scroll(window) }
  beforeEach(() => {
    api.get.mockReset(); i18n.changeLanguage('en'); tops = {}
    vi.spyOn(Element.prototype, 'getBoundingClientRect').mockImplementation(function () { const top = tops[this.dataset?.testid] ?? tops.all ?? 5000; return { top, bottom: top + 400 } })
    vi.spyOn(Element.prototype, 'clientWidth', 'get').mockReturnValue(620)
    vi.spyOn(Element.prototype, 'clientHeight', 'get').mockReturnValue(560)
  })
  afterEach(() => vi.restoreAllMocks())

  it('asks nothing when the page opens, then brings each one only when the visitor is within 300 px of it', async () => {
    tops = { all: 0 }                                                    // even a screen so tall that both are on it at once
    at({ home_design: 'glossy', contact })
    await screen.findByTestId('glossy-home')
    await screen.findByTestId('glossy-voices')
    expect(frames()).toBe(0)
    scroll({ 'glossy-facebook-box': window.innerHeight + 301, 'glossy-map-box': window.innerHeight + 2000 })
    expect(frames()).toBe(0)
    scroll({ 'glossy-facebook-box': window.innerHeight + 299, 'glossy-map-box': window.innerHeight + 1998 })
    const fb = screen.getByTestId('glossy-facebook-frame')
    const url = new URL(fb.src)
    expect(url.origin + url.pathname).toBe('https://www.facebook.com/plugins/page.php')
    expect(Object.fromEntries(url.searchParams)).toMatchObject({ href: 'https://www.facebook.com/fixture.page', tabs: 'timeline', width: '500', height: '560' })
    expect(screen.queryByTestId('glossy-map-frame')).toBeNull()          // one does not bring the other
    scroll({ 'glossy-facebook-box': -2000, 'glossy-map-box': 100 })
    const map = screen.getByTestId('glossy-map-frame')
    expect(map.src).toBe('https://maps.google.com/maps?q=Fixture%20road&output=embed')
    expect(screen.getByTestId('glossy-facebook-frame')).toBe(fb)         // asked for once, and it stays
    expect(fb).toHaveAttribute('title', 'Facebook page of Fixture School')
    expect(map).toHaveAttribute('title', 'Map of Fixture School')
    for (const f of [fb, map]) expect(f).toHaveAttribute('referrerpolicy', 'strict-origin-when-cross-origin')   // this website's address, never the page's path
  })

  it('comes at once when the page opens where the visitor had left it', async () => {
    vi.spyOn(window, 'scrollY', 'get').mockReturnValue(3000)
    tops = { 'glossy-facebook-box': 200, 'glossy-map-box': 1800 }
    at({ home_design: 'glossy', contact })
    expect(await screen.findByTestId('glossy-facebook-frame')).toBeInTheDocument()
    expect(screen.queryByTestId('glossy-map-frame')).toBeNull()
  })

  it('a scroll in the moment the visitor leaves the page breaks nothing', async () => {
    const { unmount } = at({ home_design: 'glossy', contact })
    await screen.findByTestId('glossy-home')
    const kept = vi.spyOn(window, 'removeEventListener').mockImplementation(() => {})   // React takes the listener off a moment after the page is gone
    const failed = vi.fn(); window.addEventListener('error', failed)
    unmount()
    scroll({ all: 0 })
    expect(failed).not.toHaveBeenCalled()
    expect(frames()).toBe(0)
    kept.mockRestore(); window.removeEventListener('error', failed)
  })

  it('keeps both buttons, and the line that names them, before and after', async () => {
    at({ home_design: 'glossy', contact })
    await screen.findByTestId('glossy-home')
    const there = () => {
      expect(screen.getByTestId('glossy-facebook')).toHaveAttribute('href', contact.facebook_url)
      expect(screen.getByTestId('glossy-map')).toHaveAttribute('href', contact.map_url)
      expect(screen.getByTestId('glossy-facebook-hint')).toHaveTextContent('If nothing shows here, use the “Go to the Facebook page” button.')
      expect(screen.getByTestId('glossy-map-hint')).toHaveTextContent('If nothing shows here, use the “See on the map” button.')
    }
    there()
    scroll({ all: 0 })
    expect(frames()).toBe(2)
    there()
    await act(() => i18n.changeLanguage('bn'))
    expect(screen.getByTestId('glossy-facebook-hint')).toHaveTextContent('এখানে কিছু না দেখা গেলে “ফেসবুক পাতায় যান” বোতামে চাপুন।')
    expect(screen.getByTestId('glossy-map-hint')).toHaveTextContent('এখানে কিছু না দেখা গেলে “ম্যাপে দেখুন” বোতামে চাপুন।')
  })

  it('an empty link or address hides its part', async () => {
    const { unmount } = at({ home_design: 'glossy', contact: { address: '', facebook_url: '', map_url: '' } }, {}, { notices: [] })
    await screen.findByTestId('glossy-home')
    for (const id of ['glossy-notices', 'glossy-facebook', 'glossy-facebook-box', 'glossy-location', 'glossy-map-box']) expect(screen.queryByTestId(id)).toBeNull()
    unmount()
    at({ home_design: 'glossy', contact: { map_url: contact.map_url } }, {})   // a map link alone cannot be shown in a frame
    expect(await screen.findByTestId('glossy-map')).toHaveAttribute('href', contact.map_url)
    expect(screen.queryByTestId('glossy-map-box')).toBeNull()
    expect(screen.getByTestId('glossy-notices')).toHaveTextContent('Open day')
    expect(screen.queryByTestId('glossy-facebook')).toBeNull()
  })

  // D371 WEBD.9: the place the admin wrote for the map (a name or coordinates) goes to the frame, and to the button only while there is no
  // map link; without it both use the address, as before. The address text on the page is never that place.
  it.each([
    ['a name', 'Fixture School, Fixture Upazila', 'Fixture%20School%2C%20Fixture%20Upazila'],
    ['coordinates', '23.7275, 90.4042', '23.7275%2C%2090.4042'],
    ['nothing', '', 'Fixture%20road'],
  ])('the map shows the place written for it: %s', async (_, map_place, asked) => {
    const { unmount } = at({ home_design: 'glossy', contact: { ...contact, map_place } })
    await screen.findByTestId('glossy-home')
    scroll({ 'glossy-map-box': 100 })
    expect(screen.getByTestId('glossy-map-frame').src).toBe(`https://maps.google.com/maps?q=${asked}&output=embed`)
    expect(screen.getByTestId('glossy-map')).toHaveAttribute('href', contact.map_url)
    for (const id of ['glossy-location', 'glossy-contact']) expect(screen.getByTestId(id)).toHaveTextContent('Fixture road')
    if (map_place) expect(screen.getByTestId('glossy-home')).not.toHaveTextContent(map_place)
    unmount()
    at({ home_design: 'glossy', contact: { address: contact.address, map_place } })
    expect(await screen.findByTestId('glossy-map')).toHaveAttribute('href', `https://www.google.com/maps/search/?api=1&query=${asked}`)
    expect(screen.getByTestId('glossy-location')).toHaveTextContent('Fixture road')
  })

  it('the place alone is enough for the map', async () => {
    at({ home_design: 'glossy', contact: { address: '', map_url: '', map_place: '23.7275, 90.4042' } })
    expect(await screen.findByTestId('glossy-location')).toBeInTheDocument()
    scroll({ all: 0 })
    expect(screen.getByTestId('glossy-map-frame').src).toBe('https://maps.google.com/maps?q=23.7275%2C%2090.4042&output=embed')
    expect(screen.queryByTestId('glossy-contact')).toBeNull()
    expect(screen.getByTestId('glossy-home')).not.toHaveTextContent('23.7275')
  })

  it('a Facebook link that is not a page keeps the button only', async () => {
    at({ home_design: 'glossy', contact: { facebook_url: 'https://www.facebook.com/groups/123456' } })
    expect(await screen.findByTestId('glossy-facebook')).toHaveAttribute('href', 'https://www.facebook.com/groups/123456')
    scroll({ all: 0 })
    expect(screen.queryByTestId('glossy-facebook-box')).toBeNull()
    expect(frames()).toBe(0)
  })

  it.each(['classic', 'modern', 'campus', 'atlas', 'discover', 'bright'])('the %s design has no frame', async (home_design) => {
    const { container } = at({ home_design, contact: { ...contact, map_place: '23.7275, 90.4042' } })
    await waitFor(() => expect(screen.getAllByText(/Fixture School|Open day/).length).toBeGreaterThan(0))
    scroll({ all: 0 })
    expect(screen.queryByTestId('glossy-home')).toBeNull()
    expect(frames()).toBe(0)
    expect(container.innerHTML).not.toContain('23.7275')   // the place for the map (D371) is the glossy home page's own
  })
})
