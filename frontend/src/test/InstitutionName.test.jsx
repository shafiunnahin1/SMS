import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useTabTitle } from '../features/brand/institutionName'
import BrandLogo from '../layouts/parts/BrandLogo'
import GeneralSettings from '../pages/admin/settings/GeneralSettings'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const general = { name: 'নমুনা স্কুল', name_en: 'Sample School', alt_name_locale: null, name_log: [{ id: 1, at: '2026-12-20T10:00:00Z', by: 'Admin', old: { name: 'পুরোনো' }, new: { name: 'নমুনা স্কুল' } }],
  fee_proration: 'none', use_gpa: true, student_portal: true, use_programs: true, roll_scope: 'section', fees: { block_admit_card: false, block_result: false, block_threshold: { mode: 'amount', value: '1000' }, block_message: null }, location: {}, contact: {} }
const Title = () => { useTabTitle(); return null }

// CONT.1 (owner, 2026-12-27): one place for the institution's name, and every page takes it from there. Synthetic data.
describe('institution name', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('en'); document.title = 'Education Management'
    useAuthStore.setState({ user: { role: 'admin' } })
    useInstitutionStore.setState({ institution: { name: 'নমুনা স্কুল', name_en: 'Sample School' }, modules: [], roles: ['admin'], settings: {} })
    api.get.mockImplementation(u => Promise.resolve({ data: { data: u === '/bootstrap' ? { institution: { name: 'নতুন স্কুল', name_en: 'Sample School' } } : general } }))
    api.put.mockResolvedValue({ data: { data: general } })
  })

  it('the admin changes the Bangla name; the English one is sent as it is, and the page header follows', async () => {
    at(<GeneralSettings />)
    await waitFor(() => expect(screen.getByLabelText('Name (Bangla)')).toHaveValue('নমুনা স্কুল'))
    expect(screen.getByLabelText('Name (English)')).toHaveValue('Sample School')
    expect(screen.queryByLabelText('Name (Arabic)')).toBeNull()
    expect(screen.getByTestId('institution-name-log')).toHaveTextContent('Admin')
    fireEvent.change(screen.getByLabelText('Name (Bangla)'), { target: { value: ' নতুন স্কুল ' } })
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/admin/settings/general', expect.objectContaining({ name: 'নতুন স্কুল', name_en: 'Sample School' })))
    await waitFor(() => expect(useInstitutionStore.getState().institution.name).toBe('নতুন স্কুল'))
  })

  it('an empty name shows the message of the server under the field', async () => {
    api.put.mockRejectedValue({ response: { data: { errors: { name: ['cannot be empty'] } } } })
    at(<GeneralSettings />)
    await waitFor(() => expect(screen.getByLabelText('Name (Bangla)')).toHaveValue('নমুনা স্কুল'))
    fireEvent.change(screen.getByLabelText('Name (Bangla)'), { target: { value: '' } })
    fireEvent.click(screen.getByText('Save'))
    expect(await screen.findByText('cannot be empty')).toBeInTheDocument()
  })

  it('a person who works here by a tick sees the names, cannot type them and never sends them', async () => {
    useAuthStore.setState({ user: { role: 'teacher' } })
    at(<GeneralSettings />)
    await waitFor(() => expect(screen.getByLabelText('Name (Bangla)')).toHaveValue('নমুনা স্কুল'))
    expect(screen.getByLabelText('Name (Bangla)')).toBeDisabled()
    expect(screen.getByLabelText('Name (English)')).toBeDisabled()
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.put).toHaveBeenCalled())
    expect(Object.keys(api.put.mock.calls[0][1]).filter(k => k.startsWith('name'))).toEqual([])
  })

  it('the header shows the name of the language, the main one when there is no English name', async () => {
    const i = { name: 'নমুনা স্কুল', name_en: 'Sample School' }
    const { rerender } = at(<BrandLogo institution={i} />)
    expect(screen.getByText('Sample School')).toBeInTheDocument()
    rerender(<BrandLogo institution={{ ...i, name_en: null }} />)
    expect(screen.getByText('নমুনা স্কুল')).toBeInTheDocument()
    i18n.changeLanguage('bn')
    rerender(<BrandLogo institution={i} />)
    expect(screen.getByText('নমুনা স্কুল')).toBeInTheDocument()
  })

  it('the browser tab takes the name and follows a change; a title the server wrote stays', async () => {
    i18n.changeLanguage('bn')
    const { unmount } = at(<Title />)
    await waitFor(() => expect(document.title).toBe('নমুনা স্কুল'))
    useInstitutionStore.setState({ institution: { name: 'নতুন স্কুল' } })
    await waitFor(() => expect(document.title).toBe('নতুন স্কুল'))
    unmount()
    document.title = 'Own search title'
    at(<Title />)
    expect(document.title).toBe('Own search title')
  })
})
