import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent } from '@testing-library/react'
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
const at = (settings, data = DATA) => {
  api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/public/site' ? { ...base, settings: { contact: {}, ...settings } } : (data[u] ?? []) } }))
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

  // D364 WEBD.7: the institution's own statistics, floating cards, office hours and FAQ; empty ones hidden; the map only on a tap;
  // its own top bar and footer; the phone menu closes on Escape and on a link
  it('shows the owner-sample sections from settings and loads the map only on a tap', async () => {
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
    fireEvent.click(screen.getByTestId('glossy-map-load'))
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
