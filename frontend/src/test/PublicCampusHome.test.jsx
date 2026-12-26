import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { PublicHome } from '../pages/public/PublicSite'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const base = { name: 'Fixture School', logo_url: null, programs: [], notices: [{ id: 1, title: 'Open day', published_at: '2026-10-01T10:00:00+06:00' }] }
const TEACHERS = [{ id: 7, name: 'Fixture Teacher', designation: 'Teacher', photo_url: '/t7.png' }]
const at = (settings, { notices = base.notices, voices = [] } = {}) => {
  api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/public/site' ? { ...base, notices, settings: { contact: {}, ...settings } } : u === '/public/testimonials' ? voices : TEACHERS } }))
  return render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PublicHome /></MemoryRouter></QueryClientProvider>)
}

// D327 WEBD.2: campus shows its sections with the institution's own data; no admission button while closed; sections without data are
// hidden (no notices, no comment). Synthetic data only.
describe('campus public home (D327 WEBD.2)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en') })

  it('shows its sections, the gallery, one parent comment and the admission button while open', async () => {
    at({ home_design: 'campus', admission_open: true, hero_url: '/hero.jpg', headline: 'Fixture headline', about: 'Fixture about' }, { voices: [{ id: 3, class_label: 'Class 2 parent', comment: 'Fixture comment' }] })
    expect(await screen.findByTestId('campus-home')).toHaveTextContent('Fixture headline')
    for (const id of ['campus-hero', 'campus-intro', 'campus-journey', 'campus-links', 'campus-news', 'campus-people', 'campus-cta']) expect(screen.getByTestId(id)).toBeInTheDocument()
    expect(screen.getByTestId('campus-intro')).toHaveTextContent('Fixture about')
    expect(screen.getByTestId('campus-news')).toHaveTextContent('Open day')
    expect(screen.getByTestId('campus-apply')).toBeInTheDocument()
    expect((await screen.findByTestId('campus-gallery')).querySelectorAll('img')).toHaveLength(5)   // D368: five drawings while the gallery is empty
    expect(await screen.findByTestId('campus-voice')).toHaveTextContent('Fixture comment')
    expect(screen.queryByTestId('modern-home')).toBeNull()
  })

  it('no admission button while closed; no news or comment section without data', async () => {
    at({ home_design: 'campus', admission_open: false }, { notices: [] })
    await screen.findByTestId('campus-home')
    expect(screen.queryByTestId('campus-apply')).toBeNull()
    expect(screen.queryByTestId('campus-news')).toBeNull()
    expect(screen.getByTestId('campus-links')).not.toHaveTextContent('Admission')
    expect(screen.queryByTestId('campus-voice')).toBeNull()
  })
})
