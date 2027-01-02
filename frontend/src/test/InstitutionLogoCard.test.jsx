import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useInstitutionStore } from '../store/institutionStore'
import InstitutionLogoCard from '../features/brand/InstitutionLogoCard'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const png = (bytes = 10) => new File([new Uint8Array(bytes)], 'logo.png', { type: 'image/png' })

// owner (2026-12-10): the institution uploads its own logo on the website settings page through POST /admin/theme/logo
describe('Institution logo upload', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('bn'); useUiStore.setState({ toasts: [] })
    useInstitutionStore.setState({ institution: { id: 1, name: 'নমুনা স্কুল' }, theme: { logo_url: null } })
  })

  it('shows the first letter without a logo, uploads one and shows it at once', async () => {
    api.post.mockResolvedValue({ data: { data: { logo_url: '/storage/institutions/1/branding/logo-x.png' } } })
    render(<InstitutionLogoCard />)
    expect(screen.getByTestId('institution-logo')).toHaveTextContent('ন')
    expect(screen.getByText('লোগো যোগ করুন')).toBeInTheDocument()
    fireEvent.change(screen.getByTestId('logo-input'), { target: { files: [png()] } })
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/theme/logo', expect.any(FormData), { onUploadProgress: expect.any(Function) }))
    expect(api.post.mock.calls[0][1].get('logo')).toBeInstanceOf(File)
    expect(await screen.findByTestId('institution-logo-img')).toHaveAttribute('src', '/storage/institutions/1/branding/logo-x.png')
    expect(useInstitutionStore.getState().theme.logo_url).toBe('/storage/institutions/1/branding/logo-x.png')
    expect(screen.getByText('লোগো বদলান')).toBeInTheDocument()
  })

  it('refuses a file over 1 MB or of another type before sending, and shows a server refusal', async () => {
    render(<InstitutionLogoCard />)
    fireEvent.change(screen.getByTestId('logo-input'), { target: { files: [png(1024 * 1024 + 1)] } })
    fireEvent.change(screen.getByTestId('logo-input'), { target: { files: [new File(['<svg/>'], 'x.svg', { type: 'image/svg+xml' })] } })
    expect(api.post).not.toHaveBeenCalled()
    expect(useUiStore.getState().toasts.map(x => x.message)).toEqual(['শুধু PNG, JPG বা WebP ছবি, সর্বোচ্চ ১ MB', 'শুধু PNG, JPG বা WebP ছবি, সর্বোচ্চ ১ MB'])
    api.post.mockRejectedValue({ response: { status: 422, data: { errors: { logo: ['The logo is not a picture.'] } } } })
    fireEvent.change(screen.getByTestId('logo-input'), { target: { files: [png()] } })
    await waitFor(() => expect(useUiStore.getState().toasts.map(x => x.message)).toContain('The logo is not a picture.'))
  })
})
