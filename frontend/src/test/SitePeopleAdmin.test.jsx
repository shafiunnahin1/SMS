import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import SitePeopleAdmin from '../pages/admin/settings/SitePeopleAdmin'
import ParentTestimonial from '../pages/parent/Testimonial'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)

// D286 WEB.3: the admin's website people tabs and the parent's comment page
describe('website people admin (D286)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en') })

  it('a successful student is not sent without the guardian consent and name', async () => {
    api.get.mockResolvedValue({ data: { data: [] } })
    at(<SitePeopleAdmin tab="achievers" />)
    await screen.findByTestId('site-achievers-admin')
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Rafi' } })
    fireEvent.change(screen.getByLabelText('Achievement'), { target: { value: 'GPA 5' } })
    fireEvent.click(screen.getByRole('button', { name: 'Add' }))
    expect(await screen.findByRole('alert')).toHaveTextContent("The guardian's written consent and name are needed")
    expect(api.post).not.toHaveBeenCalled()

    api.post.mockResolvedValue({ data: { data: {} } })
    fireEvent.change(screen.getByLabelText('Written consent given by (guardian\'s name)'), { target: { value: 'Father' } })
    fireEvent.click(screen.getByLabelText("I hold the guardian's written photo and publishing consent"))
    fireEvent.click(screen.getByRole('button', { name: 'Add' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1))
    const [url, body] = api.post.mock.calls[0]
    expect(url).toBe('/admin/site/achievers')
    expect([body.get('name'), body.get('consent_confirmed'), body.get('consent_guardian')]).toEqual(['Rafi', '1', 'Father'])
  })

  it('approves a pending parent comment', async () => {
    api.get.mockResolvedValue({ data: { data: [{ id: 7, parent_name: 'Karim', class_label: 'Class Seven', comment: 'Good school', status: 'pending' }] } })
    api.patch.mockResolvedValue({ data: {} })
    at(<SitePeopleAdmin tab="testimonials" />)
    expect(await screen.findByText('Karim · Guardian, Class Seven')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Approve' }))
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/admin/site/testimonials/7', { status: 'approved' }))
  })

  it('lists a teacher on the site with a gender for the blank picture', async () => {
    api.get.mockResolvedValue({ data: { data: [{ id: 3, name: 'Amina', designation: 'Teacher', show_public: false, gender: null, public_bio: null }] } })
    api.put.mockResolvedValue({ data: {} })
    at(<SitePeopleAdmin tab="teachers" />)
    await screen.findByText('Amina · Teacher')
    fireEvent.click(screen.getByLabelText("Show on the website (with the teacher's consent)"))
    fireEvent.change(screen.getByLabelText('Gender (for the blank picture without a photo)'), { target: { value: 'female' } })
    fireEvent.click(screen.getByRole('button', { name: /save/i }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/teachers/3', { show_public: true, gender: 'female', public_bio: null }))
  })

  it('a parent sends a comment for their child', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/parent/children' ? [{ id: 11, name: 'Child' }] : [] } }))
    api.post.mockResolvedValue({ data: { data: { id: 1, status: 'pending' } } })
    at(<ParentTestimonial />)
    await screen.findByTestId('testimonial-form')
    await screen.findByText('No comments sent yet')
    fireEvent.change(screen.getByLabelText('Your comment'), { target: { value: 'A very good school indeed' } })
    fireEvent.click(screen.getByRole('button', { name: 'Send' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/parent/testimonials', { student_id: 11, comment: 'A very good school indeed' }))
  })
})
