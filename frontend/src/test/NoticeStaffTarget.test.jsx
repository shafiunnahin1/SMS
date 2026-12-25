import { it, expect, vi } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import AdminNotices from '../pages/notices/AdminNotices'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))

// D365 BELL.1: a notice can be for the accountants and staff; it is for the whole institution, so no class is asked or sent
it('writes a notice for the staff without a class', async () => {
  i18n.changeLanguage('en')
  useInstitutionStore.setState({ modules: ['notices'] })
  api.get.mockImplementation((url) => Promise.resolve({ data: { data: String(url).includes('program') ? [{ id: 7, name: 'Class 6', batches: [] }] : [] } }))
  api.post.mockResolvedValue({ data: { data: { id: 1 } } })
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><AdminNotices /></MemoryRouter></QueryClientProvider>)
  fireEvent.click(await screen.findByText('New notice'))
  fireEvent.change(screen.getByLabelText('Title'), { target: { value: 'Meeting' } })
  fireEvent.change(screen.getByLabelText('Notice'), { target: { value: 'At four' } })
  const picks = () => screen.getAllByRole('combobox').length
  const before = picks()
  const target = screen.getAllByRole('combobox').find((s) => [...s.options].some((o) => o.value === 'staff'))
  fireEvent.change(target, { target: { value: 'staff' } })
  expect(screen.getByRole('option', { name: 'Accountants and staff' }).selected).toBe(true)
  expect(picks()).toBeLessThan(before)
  fireEvent.click(screen.getByText('Save'))
  await waitFor(() => expect(api.post).toHaveBeenCalledWith('/notices', expect.objectContaining({ target: 'staff' })))
  const sent = api.post.mock.calls[0][1]
  expect([sent.program_id ?? null, sent.batch_id ?? null]).toEqual([null, null])
})
