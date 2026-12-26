import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { PublicHome } from '../pages/public/PublicSite'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const base = { name: 'Fixture School', logo_url: null, programs: [], notices: [] }
const TEACHERS = [{ id: 7, name: 'Fixture Teacher', designation: 'Teacher', photo_url: '/t7.png' }]
const at = (settings) => {
  api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/public/site' ? { ...base, settings: { contact: {}, ...settings } } : TEACHERS } }))
  return render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PublicHome /></MemoryRouter></QueryClientProvider>)
}

// D327 WEBD.4: discover shows its sections with the institution's own contact; no admission button while closed; the follow section
// and its cards are hidden without data; only http(s) links are used. Synthetic data only.
describe('discover public home (D327 WEBD.4)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en') })

  it('shows its sections, the slider, the contact cards and the admission button while open', async () => {
    at({ home_design: 'discover', admission_open: true, hero_url: '/hero.jpg', headline: 'Fixture headline', contact: { facebook_url: 'https://example.test/page', map_url: 'https://example.test/map', address: 'Fixture road', phone: '01700000000' } })
    expect(await screen.findByTestId('discover-home')).toHaveTextContent('Fixture headline')
    for (const id of ['discover-hero', 'discover-start', 'discover-steps', 'discover-follow', 'discover-community', 'discover-cta']) expect(screen.getByTestId(id)).toBeInTheDocument()
    expect(screen.getByTestId('discover-apply')).toBeInTheDocument()
    expect(screen.getByTestId('discover-facebook')).toHaveAttribute('href', 'https://example.test/page')
    expect(screen.getByTestId('discover-location')).toHaveTextContent('Fixture road')
    expect(await screen.findByTestId('discover-gallery')).toBeInTheDocument()
    expect(await screen.findByLabelText('Next')).toBeInTheDocument()
  })

  it('no admission button while closed; no follow section without contact; unsafe links are dropped', async () => {
    at({ home_design: 'discover', admission_open: false, contact: { facebook_url: 'javascript:alert(1)' } })
    await screen.findByTestId('discover-home')
    expect(screen.queryByTestId('discover-apply')).toBeNull()
    expect(screen.getByTestId('discover-start')).not.toHaveTextContent('Go to admission')
    expect(screen.queryByTestId('discover-follow')).toBeNull()
  })
})
