import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { PublicHome } from '../pages/public/PublicSite'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const base = { name: 'Fixture School', logo_url: null, programs: [{ id: 5, name: 'Fixture Program' }], notices: [{ id: 1, title: 'Open day', published_at: '2026-10-01T10:00:00+06:00' }] }
const DATA = {
  '/public/teachers': [{ id: 7, name: 'Fixture Teacher', designation: 'Teacher', photo_url: '/t7.png' }],
  '/public/achievers': [{ id: 3, name: 'Fixture Achiever', achievement: 'First place' }],
  '/public/testimonials': [{ id: 4, class_label: 'Class 2 parent', comment: 'Fixture comment' }],
}
const at = (settings, data = DATA, extra = {}) => {
  api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/public/site' ? { ...base, ...extra, settings: { contact: {}, ...settings } } : (data[u] ?? []) } }))
  return render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PublicHome /></MemoryRouter></QueryClientProvider>)
}

// D327 WEBD.6: bright splits the institution's headline at its first comma into the bright and the dark part, shows its curved cards
// and sections from the institution's own data; no admission button or card while closed; sections and cards without data are hidden.
// Synthetic data only.
describe('bright public home (D327 WEBD.6)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en') })

  it('shows the two-tone headline, the cards and the sections while admission is open', async () => {
    at({ home_design: 'bright', admission_open: true, show_programs: true, hero_url: '/hero.jpg', headline: 'Bright part, dark part', contact: { phone: '01700000000', map_url: 'https://example.test/map' } })
    const hero = await screen.findByTestId('bright-hero')
    expect(hero.querySelector('h1 span:first-child')).toHaveTextContent('Bright part,')
    expect(hero.querySelector('h1 span:last-child')).toHaveTextContent('dark part')
    expect(screen.getByTestId('bright-apply')).toBeInTheDocument()
    for (const id of ['bright-cards', 'bright-programs', 'bright-notices', 'bright-contact']) expect(screen.getByTestId(id)).toBeInTheDocument()
    expect(await screen.findByTestId('bright-teachers')).toHaveTextContent('Fixture Teacher')
    expect(await screen.findByTestId('bright-voices')).toHaveTextContent('Fixture comment')
    expect(screen.getByTestId('bright-cards')).toHaveTextContent('Admission')
    expect(await screen.findByText('Achievers')).toBeInTheDocument()
    expect(screen.getByTestId('bright-map')).toHaveAttribute('href', 'https://example.test/map')
  })

  it('no admission button or card while closed; sections without data are hidden', async () => {
    at({ home_design: 'bright', admission_open: false, show_programs: true }, {}, { programs: [], notices: [] })
    await screen.findByTestId('bright-home')
    expect(screen.queryByTestId('bright-apply')).toBeNull()
    expect(screen.getByTestId('bright-cards')).not.toHaveTextContent('Admission')
    for (const id of ['bright-programs', 'bright-notices', 'bright-teachers', 'bright-voices', 'bright-contact']) expect(screen.queryByTestId(id)).toBeNull()
  })
})
