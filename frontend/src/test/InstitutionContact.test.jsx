import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import GeneralSettings from '../pages/admin/settings/GeneralSettings'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const general = { fee_proration: 'none', use_gpa: true, student_portal: true, use_programs: true, roll_scope: 'section', fees: { block_admit_card: false, block_result: false, block_threshold: { mode: 'amount', value: '1000' }, block_message: null },
  contact: { address_bn: 'নমুনাপুর', address_en: null, phones: ['01700000001'], email: null } }

// D328 CONT.1: the institution's address (bn / en), up to three phones and an email are kept in the general settings. Synthetic data.
describe('institution contact (D328)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en'); useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} }) })

  it('shows and saves the address, phones and email', async () => {
    api.get.mockResolvedValue({ data: { data: general } })
    api.put.mockResolvedValue({ data: { data: general } })
    at(<GeneralSettings />)
    await waitFor(() => expect(screen.getByLabelText('Address (Bangla)')).toHaveValue('নমুনাপুর'))
    expect(screen.getByLabelText('Phone number 1')).toHaveValue('01700000001')
    fireEvent.change(screen.getByLabelText('Address (English)'), { target: { value: 'Samplepur' } })
    fireEvent.change(screen.getByLabelText('Phone number 3'), { target: { value: ' 01800000002 ' } })
    fireEvent.change(screen.getByLabelText('Email'), { target: { value: 'info@example.test' } })
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/admin/settings/general', expect.objectContaining({
      contact: { address_bn: 'নমুনাপুর', address_en: 'Samplepur', email: 'info@example.test', phones: ['01700000001', '01800000002'] } })))
  })
})
