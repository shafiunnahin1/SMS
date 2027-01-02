import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { PublicHome } from '../pages/public/PublicSite'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const base = { name: 'Fixture School', logo_url: null, programs: [], notices: [{ id: 1, title: 'Open day', published_at: '2026-10-01T10:00:00+06:00' }] }
const TEACHERS = [{ id: 7, name: 'Fixture Teacher', designation: 'Teacher', photo_url: '/t7.png' }, { id: 8, name: 'No Photo', photo_url: null }]
const at = (settings) => {
  api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/public/site' ? { ...base, settings: { contact: {}, ...settings } } : TEACHERS } }))
  return render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PublicHome /></MemoryRouter></QueryClientProvider>)
}

// D326 WEBD.1: classic stays the default; modern shows its sections; no admission button while admission is closed; the gallery has
// default drawings while there is no gallery photo, never a teacher (D369). Synthetic data only.
describe('modern public home (D326 WEBD.1)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en') })

  it('classic by default', async () => {
    at({ admission_open: true })
    expect(await screen.findByTestId('public-hero')).toBeInTheDocument()
    expect(screen.queryByTestId('modern-home')).toBeNull()
  })

  it('modern shows its sections, the gallery and the admission button while open', async () => {
    at({ home_design: 'modern', admission_open: true, hero_url: '/hero.jpg', headline: 'Fixture headline' })
    expect(await screen.findByTestId('modern-home')).toHaveTextContent('Fixture headline')
    for (const id of ['modern-hero', 'modern-rail', 'modern-note', 'modern-cta']) expect(screen.getByTestId(id)).toBeInTheDocument()
    expect(screen.getByTestId('modern-note')).toHaveTextContent('Open day')
    expect(screen.getByTestId('modern-apply')).toBeInTheDocument()
    const gallery = await screen.findByTestId('modern-gallery')
    expect(gallery.querySelectorAll('button[aria-label]')).toHaveLength(5)   // D369: the five default drawings while the gallery is empty
    expect(screen.queryByLabelText('No Photo')).toBeNull()
  })

  it('no admission button while admission is closed', async () => {
    at({ home_design: 'modern', admission_open: false })
    await screen.findByTestId('modern-home')
    expect(screen.queryByTestId('modern-apply')).toBeNull()
  })
})
