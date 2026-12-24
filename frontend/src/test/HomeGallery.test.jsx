import { describe, it, expect, vi, beforeEach } from 'vitest'
import { existsSync, readFileSync } from 'node:fs'
import { render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { PublicHome } from '../pages/public/PublicSite'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const PHOTO = { id: 9, caption: 'Sports day', url: '/own.jpg', thumb_url: '/own-t.jpg' }
const TEACHERS = [{ id: 7, name: 'Fixture Teacher', designation: 'Teacher', photo_url: '/t7.png' }]
const at = (design, latest) => {
  api.get.mockImplementation(u => (u === '/public/gallery' && !latest ? Promise.reject(new Error('down')) : Promise.resolve({ data: { data:
    u === '/public/site' ? { name: 'Fixture School', logo_url: null, programs: [], notices: [], settings: { contact: {}, home_design: design, hero_url: '/hero.jpg' } }
      : u === '/public/gallery' ? { albums: [], latest } : u === '/public/teachers' ? TEACHERS : [] } })))
  return render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PublicHome /></MemoryRouter></QueryClientProvider>)
}
const srcs = (box) => [...box.querySelectorAll('img')].map(x => x.getAttribute('src'))

// D368 GAL.2: default drawings, marked as samples, only while the institution has no public gallery photo. Synthetic data only.
describe('home page gallery (D368 GAL.2, D369 GAL.3)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en') })

  it.each([['glossy', 5], ['atlas', 5], ['campus', 5], ['discover', 1], ['modern', 1]])('%s: drawings marked as samples while empty, never the hero or a teacher', async (design, n) => {
    at(design, [])
    const box = await screen.findByTestId(`${design}-gallery`)
    expect(srcs(box)).toHaveLength(n)
    for (const s of srcs(box)) expect(s).toMatch(/^\/default-gallery\/[a-z]+\.svg$/)
    expect(box.textContent.match(/Sample picture/g)).toHaveLength(n)
    expect(box.querySelectorAll('a, img[role]')).toHaveLength(0)
  })

  it.each(['glossy', 'atlas', 'campus', 'discover', 'modern'])('%s: one own photo removes every drawing', async (design) => {
    at(design, [PHOTO])
    const box = await screen.findByTestId(`${design}-gallery`)
    expect(srcs(box)).toEqual(['/own.jpg'])
    expect(box).not.toHaveTextContent('Sample picture')
  })

  it('shows no drawings when the gallery could not be read', async () => {
    at('glossy', null)
    await screen.findByTestId('glossy-home')
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/public/gallery'))
    expect(screen.queryByTestId('glossy-gallery')).toBeNull()
  })

  it('the bright design does not show the drawings', async () => {
    at('bright', [])
    expect(srcs(await screen.findByTestId('bright-home')).join()).not.toContain('default-gallery')
  })

  it('the drawing files are there and hold no text, script or outside link', () => {
    for (const k of ['school', 'classroom', 'library', 'science', 'field']) {
      const f = `public/default-gallery/${k}.svg`
      expect(existsSync(f)).toBe(true)
      expect(readFileSync(f, 'utf8').replace('http://www.w3.org/2000/svg', '')).not.toMatch(/<text|<script|<image|href|https?:/)
    }
  })
})
