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

  // D318 ACH.1/ACH.2: the guardian's consent is no longer required (owner's decision); an optional consent name is still recorded
  it('a successful student is sent without a guardian consent; a consent name, when typed, is recorded', async () => {
    api.get.mockResolvedValue({ data: { data: [] } })
    api.post.mockResolvedValue({ data: { data: {} } })
    at(<SitePeopleAdmin tab="achievers" />)
    await screen.findByTestId('site-achievers-admin')
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Rafi' } })
    fireEvent.change(screen.getByLabelText('Achievement'), { target: { value: 'GPA 5' } })
    fireEvent.click(screen.getByRole('button', { name: 'Add' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1))
    let [url, body] = api.post.mock.calls[0]
    expect(url).toBe('/admin/site/achievers')
    expect([body.get('name'), body.get('achievement'), body.get('consent_confirmed'), body.get('consent_guardian')]).toEqual(['Rafi', 'GPA 5', null, null])

    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Mitu' } })
    fireEvent.change(screen.getByLabelText('Achievement'), { target: { value: 'Debate' } })
    fireEvent.change(screen.getByLabelText("Guardian's written consent, if any: their name (optional)"), { target: { value: 'Father' } })
    fireEvent.click(screen.getByRole('button', { name: 'Add' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(2));
    [, body] = api.post.mock.calls[1]
    expect([body.get('consent_confirmed'), body.get('consent_guardian')]).toEqual(['1', 'Father'])
  })

  it('a scholarship takes a typed kind and an SSC result takes GPA and grade (D318)', async () => {
    api.get.mockResolvedValue({ data: { data: [] } })
    api.post.mockResolvedValue({ data: { data: {} } })
    at(<SitePeopleAdmin tab="achievers" />)
    await screen.findByTestId('site-achievers-admin')
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Rafi' } })
    fireEvent.change(screen.getByLabelText('Type'), { target: { value: 'scholarship_class5' } })
    expect(screen.queryByLabelText('Achievement')).toBeNull()
    fireEvent.change(screen.getByLabelText('Scholarship kind'), { target: { value: 'other' } })
    fireEvent.change(screen.getByLabelText('Type the scholarship kind'), { target: { value: 'Upazila' } })
    fireEvent.click(screen.getByRole('button', { name: 'Add' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1))
    let body = api.post.mock.calls[0][1]
    expect([body.get('exam'), body.get('scholarship_kind'), body.get('gpa'), body.get('achievement')]).toEqual(['scholarship_class5', 'Upazila', null, null])

    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Mitu' } })
    fireEvent.change(screen.getByLabelText('Type'), { target: { value: 'ssc' } })
    fireEvent.change(screen.getByLabelText('GPA (point)'), { target: { value: '5.00' } })
    fireEvent.change(screen.getByLabelText('Grade'), { target: { value: 'A+' } })
    fireEvent.click(screen.getByRole('button', { name: 'Add' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(2))
    body = api.post.mock.calls[1][1]
    expect([body.get('exam'), body.get('gpa'), body.get('grade'), body.get('scholarship_kind')]).toEqual(['ssc', '5.00', 'A+', null])
  })

  it('hides a published achiever and shows the result line', async () => {
    api.get.mockResolvedValue({ data: { data: [{ id: 9, name: 'Rafi', exam: 'hsc', gpa: '4.50', grade: 'A', year: 2026, is_public: true }] } })
    api.post.mockResolvedValue({ data: { data: {} } })
    at(<SitePeopleAdmin tab="achievers" />)
    expect(await screen.findByText(/HSC · GPA 4.50 \(A\)/, { selector: 'p' })).toBeInTheDocument()
    expect(screen.getByTestId('print-table')).toHaveTextContent('HSC · GPA 4.50 (A)')   // D360 MENU.23: the same row on paper
    fireEvent.click(screen.getByRole('button', { name: 'Hide' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledTimes(1))
    const [url, body] = api.post.mock.calls[0]
    expect([url, body.get('is_public')]).toEqual(['/admin/site/achievers/9', '0'])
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
