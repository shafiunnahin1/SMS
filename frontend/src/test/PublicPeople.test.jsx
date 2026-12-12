import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import { PublicTeachers, PublicFormerStaff, PublicAchievers, PublicTestimonials } from '../pages/public/PublicPeople'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const site = { name: 'Dhanmondi School', logo_url: null, settings: { contact: {} }, programs: [], notices: [] }
const at = (C) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><C /></MemoryRouter></QueryClientProvider>)
const serve = (data) => api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/public/site' ? site : data(u) } }))

// D286 WEB.2: the public people pages show what the server sends; a card without a photo gets the blank picture for its gender
describe('public people pages (D286)', () => {
  beforeEach(() => {
    api.get.mockReset(); i18n.changeLanguage('en')
    useInstitutionStore.setState({ modules: ['public_site'], settings: { public_site: { enabled: true } }, institution: { name: 'Dhanmondi School' } })
  })

  it('teacher cards: the turned-on fields, a blank picture by gender when there is no photo', async () => {
    serve(() => [{ id: 1, name: 'Amina', designation: 'Senior teacher', subjects: ['Maths'], email: 'a@example.test', photo_url: null, gender: 'female', qualification: null, bio: 'Loves maths', phone: null }])
    at(PublicTeachers)
    const list = await screen.findByTestId('public-teachers')
    expect(list).toHaveTextContent('Amina')
    expect(list).toHaveTextContent('Maths')
    expect(list).toHaveTextContent('a@example.test')
    expect(list.querySelector('[data-blank-avatar="female"]')).not.toBeNull()
    expect(screen.getAllByRole('link', { name: 'Our teachers' }).length).toBeGreaterThan(0)
  })

  it('former staff ask the server for their own kind only', async () => {
    serve(() => [{ id: 3, kind: 'former_staff', name: 'Old Head', position: 'Head teacher', year_from: 1990, year_to: 2010, bio: null, photo_url: null }])
    at(PublicFormerStaff)
    expect(await screen.findByTestId('public-people-former_staff')).toHaveTextContent('1990 - 2010')
    expect(api.get).toHaveBeenCalledWith('/public/people', { params: { kind: 'former_staff' } })
  })

  it('successful students: name, achievement and year', async () => {
    serve(() => [{ id: 4, name: 'Rafi', achievement: 'GPA 5', year: 2026, photo_url: null }])
    at(PublicAchievers)
    expect(await screen.findByTestId('public-achievers')).toHaveTextContent('RafiGPA 52026')
  })

  it('parent comments name only the class', async () => {
    serve(() => [{ id: 5, class_label: 'Class Seven', comment: 'Very good school' }])
    at(PublicTestimonials)
    expect(await screen.findByTestId('public-testimonials')).toHaveTextContent('Guardian, Class Seven')
  })

  it('says nothing is published when the list is empty or the site is off', async () => {
    api.get.mockImplementation((u) => (u === '/public/site' ? Promise.resolve({ data: { data: site } }) : Promise.reject({ response: { status: 404 } })))
    at(PublicAchievers)
    expect(await screen.findByText('Nothing has been published yet')).toBeInTheDocument()
  })
})
