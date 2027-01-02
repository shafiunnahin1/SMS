import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import PlatformLogoCard from '../features/brand/PlatformLogoCard'
import { DEFAULT_MARK } from '../features/brand/PlatformMark'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><PlatformLogoCard /></QueryClientProvider>)

// D262 LOGO.1: Super Admin uploads the platform logo or goes back to the default SN-LMS mark
describe('Platform logo card (D262 LOGO.1)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en') })

  it('shows the default mark and uploads a file as multipart', async () => {
    api.get.mockResolvedValue({ data: { data: { logo_url: null } } })
    api.post.mockResolvedValue({ data: { data: {} } })
    wrap()
    expect(screen.getByAltText('Current logo')).toHaveAttribute('src', DEFAULT_MARK)
    expect(screen.queryByRole('button', { name: 'Back to the default logo' })).toBeNull()
    const file = new File(['x'], 'logo.png', { type: 'image/png' })
    fireEvent.change(screen.getByTestId('platform-logo-input'), { target: { files: [file] } })
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    const [url, body] = api.post.mock.calls[0]
    expect(url).toBe('/super/settings/logo'); expect(body.get('logo')).toBe(file)
  })

  it('shows an uploaded logo, resets to default and shows server errors', async () => {
    api.get.mockResolvedValue({ data: { data: { logo_url: '/storage/platform/branding/logo-a.png' } } })
    api.delete.mockResolvedValue({ data: {} })
    api.post.mockRejectedValue({ response: { data: { errors: { logo: ['Too big'] } } } })
    wrap()
    await waitFor(() => expect(screen.getByAltText('Current logo')).toHaveAttribute('src', '/storage/platform/branding/logo-a.png'))
    fireEvent.click(screen.getByRole('button', { name: 'Back to the default logo' }))
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/super/settings/logo'))
    fireEvent.change(screen.getByTestId('platform-logo-input'), { target: { files: [new File(['x'], 'a.png', { type: 'image/png' })] } })
    expect(await screen.findByRole('alert')).toHaveTextContent('Too big')
  })
})
