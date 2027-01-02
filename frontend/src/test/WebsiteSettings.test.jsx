import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import WebsiteSettings from '../pages/admin/settings/WebsiteSettings'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))

const data = { enabled: false, headline: 'Dhanmondi', tagline: '', about: 'A good school', show_programs: true, show_notices: true, admission_open: true, admission_message: '',
  contact: { phone: '', email: '', address: '', map_url: '', map_place: '', facebook_url: '', whatsapp: '' }, seo: { title: '', description: '' }, alert_sms: false, hero_url: null, site_url: 'https://dhanmondi.example.test' }
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><WebsiteSettings /></MemoryRouter></QueryClientProvider>)
// the fields stand a moment before the data is put into them; what is typed in between is lost, so wait for the data first
const filled = () => screen.findByDisplayValue('Dhanmondi')

// D202 PUB.3: the admin's website screen - counts, the Google preview, saving (switching the site on updates the app at once),
// and the server's link error shown on its field.
describe('website settings (D202 PUB.3)', () => {
  beforeEach(() => {
    api.get.mockReset(); api.put.mockReset(); i18n.changeLanguage('en')
    api.get.mockResolvedValue({ data: { data } })
    useInstitutionStore.setState({ settings: { public_site: { enabled: false } } })
  })

  it('previews, saves and switches the site on', async () => {
    api.put.mockImplementation((url, body) => Promise.resolve({ data: { data: { ...data, ...body } } }))
    at()
    expect(await screen.findByText('9/150 characters')).toBeInTheDocument()
    expect(screen.getByTestId('seo-preview')).toHaveTextContent('Dhanmondi')
    expect(screen.getByTestId('seo-preview')).toHaveTextContent('A good school')
    fireEvent.click(screen.getByLabelText('Public website on'))
    fireEvent.change(screen.getByLabelText(/^Headline/), { target: { value: 'Admission 2031' } })
    expect(screen.getByTestId('seo-preview')).toHaveTextContent('Admission 2031')
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/admin/settings/website', expect.objectContaining({ enabled: true, headline: 'Admission 2031', tagline: null })))
    await waitFor(() => expect(useInstitutionStore.getState().settings.public_site.enabled).toBe(true))
  })

  it('shows the server error on the link field', async () => {
    api.put.mockRejectedValue({ response: { data: { errors: { 'contact.map_url': ['The map link must start with https://'] } } } })
    at()
    await filled()
    fireEvent.change(await screen.findByLabelText('Map link'), { target: { value: 'http://x' } })
    fireEvent.click(screen.getByText('Save'))
    expect(await screen.findByText('The map link must start with https://')).toBeInTheDocument()
  })

  // D370 WEBD.8 (4)
  it('says which Facebook link the home page can show', async () => {
    at()
    await filled()
    const field = await screen.findByLabelText(/^Facebook page link/)
    expect(field.closest('div')).toHaveTextContent('Give the address of a public Facebook page')
    expect(field.closest('div')).toHaveTextContent('A profile, group, share or post link shows no posts.')
  })

  // D371 WEBD.9 (4): the place for the map - what to write, a look at it on Google Maps before saving, and the server's refusal of a link
  it('takes the place for the map, and shows it on Google Maps before saving', async () => {
    api.put.mockImplementation((url, body) => Promise.resolve({ data: { data: { ...data, ...body } } }))
    at()
    await filled()
    const field = await screen.findByLabelText('Place on the map')
    expect(field.closest('div')).toHaveTextContent(/its name with the upazila, or its coordinates/)
    expect(field.closest('div')).toHaveTextContent(/If empty, the map looks for the address/)
    expect(field.closest('div')).toHaveTextContent(/The address text on the site stays the same/)
    expect(field).toHaveAttribute('maxlength', '200')
    expect(screen.queryByTestId('map-place-look')).toBeNull()            // nothing to look at yet
    fireEvent.change(field, { target: { value: '২৩.৭২৭৫, ৯০.৪০৪২' } })
    const look = screen.getByTestId('map-place-look')
    expect(look).toHaveAttribute('href', 'https://www.google.com/maps/search/?api=1&query=23.7275%2C%2090.4042')
    expect(look).toHaveAttribute('target', '_blank')
    expect(look).toHaveAttribute('rel', 'noopener noreferrer')
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/admin/settings/website', expect.objectContaining({ contact: expect.objectContaining({ map_place: '২৩.৭২৭৫, ৯০.৪০৪২', map_url: null }) })))
  })

  it('shows the refusal of a web link on the place field', async () => {
    api.put.mockRejectedValue({ response: { data: { errors: { 'contact.map_place': ['Not a web link here'] } } } })
    at()
    await filled()
    const field = await screen.findByLabelText('Place on the map')
    fireEvent.change(field, { target: { value: 'https://maps.app.goo.gl/x' } })
    fireEvent.click(screen.getByText('Save'))
    expect(await screen.findByText('Not a web link here')).toBeInTheDocument()
    expect(field).toHaveAttribute('aria-invalid', 'true')
  })
})
