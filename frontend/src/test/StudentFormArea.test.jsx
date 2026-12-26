import { describe, it, expect, vi } from 'vitest'
import { render as draw, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import i18n from '../i18n'
import StudentForm from '../features/students/StudentForm'
import { useAuthStore } from '../store/authStore'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(() => Promise.resolve({ data: { data: {} } })) }, bindAuthStore: () => {} }))
vi.mock('@tanstack/react-query', async (orig) => ({ ...(await orig()), useQuery: () => ({ data: undefined }) }))

const render = (el) => draw(el, { wrapper: MemoryRouter })
const location = { upazila: 'বাঞ্ছারামপুর', district: 'ব্রাহ্মণবাড়িয়া' }

// owner 2026-12-13 (SF.2): a new admission's present address starts with the institution's upazila and district, whoever admits
// (the signed-in user carries it); an edit is not prefilled
describe('the institution location in a new admission', () => {
  it.each(['admin', 'teacher', 'institution_staff'])('fills a new admission only (%s)', async (role) => {
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: { role, institution_location: location } })
    const { unmount } = render(<StudentForm onSubmit={() => {}} />)
    await waitFor(() => expect(screen.getAllByLabelText('Upazila')[0]).toHaveValue('বাঞ্ছারামপুর'))
    expect(screen.getAllByLabelText('District')[0]).toHaveValue('ব্রাহ্মণবাড়িয়া')
    unmount()
    render(<StudentForm onSubmit={() => {}} student={{ id: 1, name: 'Rahim', present_address: { district: 'Dhaka' } }} />)
    expect(screen.getAllByLabelText('Upazila')[0]).toHaveValue('')
    expect(screen.getAllByLabelText('District')[0]).toHaveValue('Dhaka')
  })

  // D336 LOC.1: the union comes too, and a new admission starts unmarried; an edit is not touched
  it('fills the union and starts unmarried in a new admission only', async () => {
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: { role: 'admin', institution_location: { union: 'Test Union', ...location } } })
    const { unmount } = render(<StudentForm onSubmit={() => {}} />)
    await waitFor(() => expect(screen.getAllByLabelText('Union')[0]).toHaveValue('Test Union'))
    expect(screen.getByLabelText('Marital status')).toHaveValue('unmarried')
    unmount()
    render(<StudentForm onSubmit={() => {}} student={{ id: 1, name: 'Rahim' }} />)
    expect(screen.getAllByLabelText('Union')[0]).toHaveValue('')
    expect(screen.getByLabelText('Marital status')).toHaveValue('')
  })
})
