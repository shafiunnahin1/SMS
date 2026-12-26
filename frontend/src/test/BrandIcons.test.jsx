import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useInstitutionStore } from '../store/institutionStore'
import { applyIcons, applyTheme } from '../theme/applyTheme'
import BrandIcons from '../features/brand/BrandIcons'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const png = (bytes = 10) => new File([new Uint8Array(bytes)], 'i.png', { type: 'image/png' })
const URLS = { 512: '/i.png', 192: '/i-192.png', 180: '/i-180.png' }

// D364 LOGO.2: the square icon and the browser tab icon; without them the header logo is used
describe('brand icons (D364 LOGO.2)', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en'); useUiStore.setState({ toasts: [] })
    useInstitutionStore.setState({ institution: { id: 1, name: 'Fixture' }, theme: { logo_url: '/logo.png' }, settings: { public_site: { enabled: true } } })
  })

  it('shows the header logo until its own is uploaded, then the new one', async () => {
    api.post.mockResolvedValueOnce({ data: { data: { icon_urls: URLS } } }).mockResolvedValueOnce({ data: { data: { favicon_url: '/f.png' } } })
    render(<BrandIcons />)
    expect(screen.getByTestId('brand-icon-img')).toHaveAttribute('src', '/logo.png')
    expect(screen.getByTestId('brand-icon')).toHaveTextContent('the header logo is used')
    fireEvent.change(screen.getByTestId('icon-input'), { target: { files: [png()] } })
    await waitFor(() => expect(screen.getByTestId('brand-icon-img')).toHaveAttribute('src', '/i-192.png'))
    fireEvent.change(screen.getByTestId('favicon-input'), { target: { files: [png()] } })
    await waitFor(() => expect(screen.getByTestId('brand-favicon-img')).toHaveAttribute('src', '/f.png'))
    expect(api.post.mock.calls.map(c => c[0])).toEqual(['/admin/settings/website/icon', '/admin/settings/website/favicon'])
    expect(useInstitutionStore.getState().theme.logo_url).toBe('/logo.png')
    expect(useInstitutionStore.getState().settings.public_site.enabled).toBe(true)
  })

  it('refuses a wrong file before sending and shows the server refusal of a small one', async () => {
    render(<BrandIcons />)
    fireEvent.change(screen.getByTestId('icon-input'), { target: { files: [png(2 * 1024 * 1024 + 1)] } })
    fireEvent.change(screen.getByTestId('favicon-input'), { target: { files: [new File(['<svg/>'], 'x.svg', { type: 'image/svg+xml' })] } })
    expect(api.post).not.toHaveBeenCalled()
    api.post.mockRejectedValue({ response: { status: 422, data: { errors: { icon: ['Too small.'] } } } })
    fireEvent.change(screen.getByTestId('icon-input'), { target: { files: [png()] } })
    await waitFor(() => expect(useUiStore.getState().toasts.map(x => x.message)).toContain('Too small.'))
  })

  it('gives the phone and the web app the square icon, else the header logo, and one tab icon', () => {
    const base = { primary_color: '#185FA5', secondary_color: '#0F6E56', accent_color: '#E67E22', on_primary: '#FFFFFF', tokens: {} }
    document.head.querySelectorAll('link').forEach(l => l.remove())
    document.head.insertAdjacentHTML('beforeend', '<link rel="icon" sizes="32x32" href="/f.ico"><link rel="icon" href="/f.png">')
    const href = (rel) => document.head.querySelector(`link[rel='${rel}']`)?.getAttribute('href')
    applyIcons({ logo_url: null }, null); expect(href('manifest')).toBeUndefined()
    applyIcons({ logo_url: null }, null, true); expect([href('manifest'), href('apple-touch-icon')]).toEqual(['/api/v1/public/manifest', undefined])   // D378 (4)
    applyIcons({ logo_url: '/logo.png' }, null); expect(href('apple-touch-icon')).toBe('/logo.png')
    applyTheme({ ...base, logo_url: '/logo.png', favicon_url: '/f.png' }); applyIcons({ logo_url: '/logo.png' }, URLS)
    expect([href('apple-touch-icon'), href('manifest'), href('icon')]).toEqual(['/i-180.png', '/api/v1/public/manifest', '/f.png'])
    expect(document.head.querySelectorAll("link[rel='icon']")).toHaveLength(1)
  })
})
