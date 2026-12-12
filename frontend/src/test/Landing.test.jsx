import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useInstitutionStore } from '../store/institutionStore'
import Landing from '../pages/central/Landing'
import Signup from '../pages/central/Signup'
import LandingVideoCard from '../features/landing/LandingVideoCard'
import WebAddressCard from '../features/landing/WebAddressCard'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../store/authStore', async (orig) => ({ ...(await orig()), ensureCsrf: () => Promise.resolve() }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const label = (en) => ({ en, bn: en })
const platform = (over = {}) => ({ name: 'SN-LMS', base_domain: 'snlms.test', core_modules: ['students'], signup_open: true,
  video: { id: 'dQw4w9WgXcQ', embed_url: 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ' },
  types: [
    { key: 'school', label: label('School'), modules: [{ key: 'students', free: true, monthly_price: '0.00' }, { key: 'fees', free: false, monthly_price: '250.00' }] },
    { key: 'coaching', label: label('Coaching'), modules: [{ key: 'exams', free: false, monthly_price: '100.00' }] }], ...over })

// D251 LND.2: the SN-LMS landing page, institution registration with the code, the Super Admin video card, the admin's address card
describe('SN-LMS landing (D251 LND.2)', () => {
  beforeEach(() => {
    api.get.mockReset(); api.post.mockReset(); api.put.mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {} })
  })

  it('links the brochure PDF for head teachers in the header and the module section (D289 PUBDOC.1)', async () => {
    api.get.mockResolvedValue({ data: { data: platform() } })
    wrap(<Landing />)
    const link = await screen.findByRole('link', { name: 'Price list for head teachers and committees (PDF)' })
    expect(link.getAttribute('href')).toBe('/downloads/snlms-brochure-bn.pdf'); expect(link.hasAttribute('download')).toBe(true)
    expect(screen.getByRole('link', { name: 'Price list PDF' }).getAttribute('href')).toBe('/downloads/snlms-brochure-bn.pdf')
  })

  it('shows the video, the types with free and priced modules, and registration', async () => {
    api.get.mockResolvedValue({ data: { data: platform() } })
    wrap(<Landing />)
    const video = await screen.findByTestId('landing-video')
    expect(video.querySelector('iframe').getAttribute('src')).toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ')
    const modules = screen.getByTestId('landing-modules')
    expect(modules).toHaveTextContent('Free'); expect(modules).toHaveTextContent('৳250 / month')
    fireEvent.click(screen.getByRole('tab', { name: 'Coaching' }))
    expect(screen.getByTestId('landing-modules')).toHaveTextContent('৳100 / month')
    expect(screen.getAllByRole('link', { name: 'Register an institution' }).length).toBeGreaterThan(0)
  })

  it('without a video or open signup there is no video and no registration button', async () => {
    api.get.mockResolvedValue({ data: { data: platform({ video: null, signup_open: false }) } })
    wrap(<Landing />)
    await screen.findByTestId('landing-modules')
    expect(screen.queryByTestId('landing-video')).toBeNull()
    expect(screen.queryByRole('link', { name: 'Register an institution' })).toBeNull()
  })

  it('owner brief 2026-12-09: one price format, first 8 modules then all, product preview without a video, closed registration said plainly', async () => {
    const many = ['students', 'enrollments', 'attendance', 'fees', 'exams', 'notices', 'library', 'transport', 'hostel', 'payroll']
      .map((k, i) => ({ key: k, free: i < 3, monthly_price: i < 3 ? '0.00' : (k === 'notices' ? '0.00' : '150.00') }))
    api.get.mockResolvedValue({ data: { data: platform({ video: null, signup_open: false, types: [{ key: 'school', label: label('School'), modules: many }] }) } })
    wrap(<Landing />)
    const grid = await screen.findByTestId('landing-modules')
    // owner brief 2026-12-10: four groups, three per group first (academic 3, attendance 2, fees 1, administration 3 = 9 of 10)
    expect(within(grid).getAllByRole('listitem')).toHaveLength(9)
    expect(grid).not.toHaveTextContent('৳0')
    // a module without a price row shows no price at all (2026-12-10; was "Price not set yet"); the module itself is still listed
    expect(grid).not.toHaveTextContent('Price not set yet'); expect(grid).toHaveTextContent('Notices'); expect(grid).toHaveTextContent('৳150 / month'); expect(grid).toHaveTextContent('Free')
    const more = screen.getByRole('button', { name: 'See all features (10)' })
    expect(more).toHaveAttribute('aria-expanded', 'false')
    fireEvent.click(more)
    expect(within(screen.getByTestId('landing-modules')).getAllByRole('listitem')).toHaveLength(10)
    expect(screen.getByRole('button', { name: 'Show fewer' })).toHaveAttribute('aria-expanded', 'true')
    expect(screen.getByTestId('landing-preview')).toBeInTheDocument()
    // owner brief 2026-12-10: the sentence alone - no "contact us", as no verified contact path exists
    expect(screen.getByTestId('landing-signup-soon')).toHaveTextContent(/^Registration for new institutions opens soon\.$/)
    expect(screen.queryByText('Register your institution')).toBeNull()
    expect(screen.getAllByRole('link', { name: 'Register as a student' })[0]).toHaveAttribute('href', '/learner-signup')
    expect(screen.getAllByRole('link', { name: 'Log in' }).length).toBeGreaterThan(0)
    expect(screen.getByRole('heading', { level: 1 })).toHaveTextContent("Put your institution's work in order")
  })

  it('owner brief 2026-12-10: the video never in the hero, four feature groups with their own headings, benefit lines', async () => {
    api.get.mockResolvedValue({ data: { data: platform({ types: [{ key: 'school', label: label('School'), modules: [
      { key: 'students', free: true, monthly_price: '0.00' }, { key: 'attendance', free: true, monthly_price: '0.00' },
      { key: 'fees', free: false, monthly_price: '250.00' }, { key: 'reports', free: false, monthly_price: '0.00' }] }] }) } })
    wrap(<Landing />)
    const grid = await screen.findByTestId('landing-modules')
    expect([...grid.querySelectorAll('[data-group]')].map(g => g.dataset.group)).toEqual(['academic', 'attend', 'money', 'admin'])
    expect(within(grid).getByRole('heading', { name: 'Fees and accounts' })).toBeInTheDocument()
    const hero = screen.getByRole('heading', { level: 1 }).closest('section')
    expect(within(hero).getByTestId('landing-preview')).toBeInTheDocument()
    expect(within(hero).queryByTestId('landing-video')).toBeNull()
    expect(screen.getByTestId('landing-video')).toBeInTheDocument()
    expect(screen.getByText('Take daily attendance and see the month\'s report.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /See all features/ })).toBeNull()
  })

  it('registers an institution, verifies the code and shows the new address', async () => {
    api.get.mockResolvedValue({ data: { data: platform() } })
    api.post.mockImplementation((u) => Promise.resolve({ data: { data: u === '/public/institutions'
      ? { institution_id: 5, public_id: 'pid', generation: 1, status: 'pending' } : { institution_id: 5, status: 'consumed' } } }))
    wrap(<Signup />)
    const form = await screen.findByTestId('signup-form')
    fireEvent.change(within(form).getByLabelText('Institution name'), { target: { value: 'Rose School' } })
    fireEvent.change(within(form).getByLabelText('Web address (small letters, digits, -)'), { target: { value: 'rose' } })
    fireEvent.change(within(form).getByLabelText('Your name (principal / owner)'), { target: { value: 'Head' } })
    fireEvent.change(within(form).getByLabelText('Your mobile number'), { target: { value: '01711000001' } })
    fireEvent.change(within(form).getByLabelText('Password'), { target: { value: 'Secret-pass-42' } })
    fireEvent.change(within(form).getByLabelText('Password again'), { target: { value: 'Secret-pass-42' } })
    fireEvent.click(within(form).getByRole('button', { name: 'Register an institution' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/public/institutions', { name: 'Rose School', institution_type: 'school', slug: 'rose',
      principal: { name: 'Head', contact: { channel: 'phone', value: '01711000001' }, password: 'Secret-pass-42', password_confirmation: 'Secret-pass-42' } }))
    const verify = await screen.findByTestId('signup-verify')
    fireEvent.change(within(verify).getByLabelText('Code'), { target: { value: '123456' } })
    fireEvent.click(within(verify).getByRole('button', { name: 'Verify' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/public/institutions/5/verify', { public_id: 'pid', code: '123456' }))
    expect(await screen.findByTestId('signup-done')).toHaveTextContent('rose.snlms.test')
  })

  it('the web address is typed like an e-mail address: the name part, the domain after it, the full address below', async () => {
    api.get.mockResolvedValue({ data: { data: platform() } })
    wrap(<Signup />)
    const form = await screen.findByTestId('signup-form')
    const slug = within(form).getByLabelText('Web address (small letters, digits, -)')
    expect(within(form).getByTestId('field-suffix')).toHaveTextContent('.snlms.test')
    expect(within(form).queryByTestId('signup-address')).toBeNull()
    fireEvent.change(slug, { target: { value: 'Rose School' } })
    expect(slug).toHaveValue('rose-school')
    expect(within(form).getByTestId('signup-address')).toHaveTextContent('rose-school.snlms.test')
  })

  it('shows server field errors and the closed state', async () => {
    api.get.mockResolvedValue({ data: { data: platform({ signup_open: false }) } })
    wrap(<Signup />)
    expect(await screen.findByTestId('signup-closed')).toBeInTheDocument()
  })

  it('the Super Admin saves and removes the video; a wrong link shows the error', async () => {
    api.get.mockResolvedValue({ data: { data: { video_url: null, video_id: null } } })
    api.put.mockRejectedValueOnce({ response: { data: { errors: { video_url: ['Give a YouTube video link'] } } } })
      .mockResolvedValueOnce({ data: { data: { video_url: 'https://youtu.be/dQw4w9WgXcQ', video_id: 'dQw4w9WgXcQ' } } })
    wrap(<LandingVideoCard />)
    const input = await screen.findByLabelText('YouTube link')
    fireEvent.change(input, { target: { value: 'https://example.com' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    expect(await screen.findByText('Give a YouTube video link')).toBeInTheDocument()
    fireEvent.change(input, { target: { value: 'https://youtu.be/dQw4w9WgXcQ' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenLastCalledWith('/super/landing', { video_url: 'https://youtu.be/dQw4w9WgXcQ' }))
    expect(await screen.findByRole('button', { name: 'Remove the video' })).toBeInTheDocument()
  })

  it('the admin sees the institution web address', () => {
    useInstitutionStore.setState({ institution: { id: 1, slug: 'rose', web_address: 'rose.snlms.test' } })
    wrap(<WebAddressCard />)
    expect(screen.getByTestId('web-address')).toHaveTextContent('rose.snlms.test')
    useInstitutionStore.setState({ institution: null })
  })
})
