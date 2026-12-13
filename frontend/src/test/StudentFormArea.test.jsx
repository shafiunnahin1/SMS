import { describe, it, expect, vi } from 'vitest'
import { render, screen, waitFor } from '@testing-library/react'
import i18n from '../i18n'
import StudentForm from '../features/students/StudentForm'
import { useAuthStore } from '../store/authStore'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('@tanstack/react-query', async (orig) => ({ ...(await orig()),
  useQuery: ({ enabled }) => ({ data: enabled ? { location: { upazila: 'বাঞ্ছারামপুর', district: 'ব্রাহ্মণবাড়িয়া' } } : undefined }) }))

// owner 2026-12-13 (SF.2): a new admission's present address starts with the institution's upazila and district; an edit does not
describe('the home area from the general settings', () => {
  it('fills a new admission only', async () => {
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: { role: 'admin' } })
    const { unmount } = render(<StudentForm onSubmit={() => {}} />)
    await waitFor(() => expect(screen.getAllByLabelText('Upazila')[0]).toHaveValue('বাঞ্ছারামপুর'))
    expect(screen.getAllByLabelText('District')[0]).toHaveValue('ব্রাহ্মণবাড়িয়া')
    unmount()
    render(<StudentForm onSubmit={() => {}} student={{ id: 1, name: 'Rahim', present_address: { district: 'Dhaka' } }} />)
    expect(screen.getAllByLabelText('Upazila')[0]).toHaveValue('')
    expect(screen.getAllByLabelText('District')[0]).toHaveValue('Dhaka')
  })
})
