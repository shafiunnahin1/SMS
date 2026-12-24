import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import PublicGallery from '../pages/public/PublicGallery'
import { PublicHome } from '../pages/public/PublicSite'
import GalleryAdmin from '../pages/admin/settings/GalleryAdmin'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const photo = (id, caption) => ({ id, caption, url: `/full-${id}.jpg`, thumb_url: `/thumb-${id}.jpg` })
const ITEMS = [photo(1, 'Race'), photo(2, null), photo(3, 'Prize')]
const SITE = { name: 'Fixture School', programs: [], notices: [], settings: { home_design: 'glossy', hero_url: '/hero.jpg', contact: {} } }
const serve = (map) => api.get.mockImplementation(u => (u in map ? Promise.resolve({ data: { data: map[u] } }) : Promise.reject({ response: { status: 404 } })))
const at = (el, url = '/') => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[url]}>{el}</MemoryRouter></QueryClientProvider>)
const key = (k) => fireEvent.keyDown(document, { key: k })
const shown = () => within(screen.getByTestId('lightbox')).getByRole('img').getAttribute('src')

// D364 GAL.1: the public gallery, its keyboard lightbox, the home page grid and the admin's upload. Synthetic data only.
describe('photo gallery (D364 GAL.1)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en') })
  afterEach(() => { document.documentElement.dir = 'ltr' })

  it('lists albums, opens one, and the lightbox follows the keyboard (mirrored in RTL)', async () => {
    serve({ '/public/site': SITE, '/public/gallery': { albums: [{ id: 5, title: 'Sports day', description: null, count: 3, cover_url: '/thumb-1.jpg' }], latest: [] }, '/public/gallery/5': { id: 5, title: 'Sports day', description: null, items: ITEMS } })
    at(<PublicGallery />)
    fireEvent.click(await screen.findByRole('button', { name: /Sports day/ }))
    const thumbs = within(await screen.findByTestId('gallery-photos')).getAllByRole('img')
    expect(thumbs.map(x => [x.getAttribute('src'), x.alt, x.getAttribute('loading')])).toEqual([['/thumb-1.jpg', 'Race', 'lazy'], ['/thumb-2.jpg', 'Gallery photo', 'lazy'], ['/thumb-3.jpg', 'Prize', 'lazy']])
    const first = thumbs[0].closest('button')
    first.focus(); fireEvent.click(first)
    expect(shown()).toBe('/full-1.jpg')
    key('ArrowRight'); expect(shown()).toBe('/full-2.jpg')
    key('ArrowLeft'); key('ArrowLeft'); expect(shown()).toBe('/full-3.jpg')
    document.documentElement.dir = 'rtl'
    key('ArrowRight'); expect(shown()).toBe('/full-2.jpg')
    key('Escape'); expect(screen.queryByTestId('lightbox')).toBeNull()
    expect(document.activeElement).toBe(first)
  })

  it('a hidden album says there are no photos', async () => {
    serve({ '/public/site': SITE })
    at(<PublicGallery />, '/gallery?album=9')
    expect(await screen.findByText('No photos yet')).toBeInTheDocument()
  })

  it('the glossy home shows the newest photos with "All photos", and the default drawings while there are none (D368)', async () => {
    serve({ '/public/site': SITE, '/public/gallery': { albums: [], latest: ITEMS } })
    const { unmount } = at(<PublicHome />)
    expect(await screen.findByTestId('glossy-all-photos')).toHaveAttribute('href', '/gallery')
    const srcs = () => [...screen.getByTestId('glossy-gallery').querySelectorAll('img')].map(x => x.getAttribute('src'))
    expect(srcs()).toEqual(['/full-1.jpg', '/full-2.jpg', '/full-3.jpg'])
    unmount()
    serve({ '/public/site': SITE, '/public/gallery': { albums: [], latest: [] } })
    at(<PublicHome />)
    await screen.findByTestId('glossy-gallery')
    expect(srcs()).toEqual(['school', 'classroom', 'library', 'science', 'field'].map(k => `/default-gallery/${k}.svg`))
    expect(screen.queryByTestId('glossy-all-photos')).toBeNull()
  })

  it('the admin sends several photos one by one, is told which was refused, and confirms before deleting', async () => {
    serve({ '/admin/site/albums': [{ id: 5, title: 'Sports day', description: null, is_public: true, max: 200, items: ITEMS }] })
    api.post.mockResolvedValue({ data: {} }); api.put.mockResolvedValue({ data: {} }); api.delete.mockResolvedValue({ data: {} })
    at(<GalleryAdmin />)
    fireEvent.click(await screen.findByRole('button', { name: 'Photos and editing' }))
    expect(screen.getByRole('note')).toHaveTextContent("student's name")
    const f = (name, type, size = 10) => { const x = new File(['x'], name, { type }); Object.defineProperty(x, 'size', { value: size }); return x }
    fireEvent.change(screen.getByLabelText('Add photos'), { target: { files: [f('a.jpg', 'image/jpeg'), f('b.pdf', 'application/pdf'), f('c.png', 'image/png', 4 * 1024 * 1024), f('d.webp', 'image/webp')] } })
    const alert = await screen.findByRole('alert')
    expect(alert).toHaveTextContent('b.pdf'); expect(alert).toHaveTextContent('c.png'); expect(alert).not.toHaveTextContent('a.jpg')
    expect(api.post.mock.calls.map(c => c[0])).toEqual(['/admin/site/albums/5/items', '/admin/site/albums/5/items'])
    fireEvent.click(screen.getAllByRole('button', { name: 'Move later' })[1])
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/admin/site/albums/5/items/order', { ids: [2, 1, 3] }))
    await waitFor(() => expect(screen.getAllByRole('button', { name: 'Remove' })[1]).toBeEnabled())
    fireEvent.click(screen.getAllByRole('button', { name: 'Remove' })[1])
    expect(api.delete).not.toHaveBeenCalled()
    await useUiStore.getState().confirmModal.onConfirm()
    expect(api.delete).toHaveBeenCalledWith('/admin/site/album-items/1')
  })
})
