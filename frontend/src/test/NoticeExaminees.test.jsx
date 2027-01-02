import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import AdminNotices from '../pages/notices/AdminNotices'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))

const program = { id: 7, name: 'Class 10' }
const show = async (batches) => {
  api.get.mockImplementation((url) => Promise.resolve({ data: { data: String(url).includes('program') ? [program] : String(url).includes('batch') ? batches : [] } }))
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><AdminNotices /></MemoryRouter></QueryClientProvider>)
  fireEvent.click(await screen.findByText('New notice'))
  await screen.findByRole('option', { name: 'Class 10' })
}

// D397 (3) BRD.3: one choice for all SSC / HSC examinees, only where a section of them exists
describe('a notice for all examinees', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en'); useInstitutionStore.setState({ modules: ['notices'] }) })

  it('offers the SSC examinees beside the classes and sends no class', async () => {
    api.post.mockResolvedValue({ data: { data: { id: 1 } } })
    await show([{ id: 3, name: 'A', program, mark: { year: '2026', exam: 'ssc' } }])
    fireEvent.change(screen.getByLabelText('Title'), { target: { value: 'Form fill-up' } })
    fireEvent.change(screen.getByLabelText('Notice'), { target: { value: 'Today' } })
    const pick = await screen.findByRole('option', { name: 'SSC examinees' })
    expect(screen.queryByRole('option', { name: 'HSC examinees' })).toBeNull()
    expect(screen.queryByRole('option', { name: 'All SSC / HSC examinees' })).toBeNull()
    fireEvent.change(pick.closest('select'), { target: { value: 'ssc' } })
    expect(await screen.findByText('One notice is made for each section the examinees are in.')).toBeInTheDocument()
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/notices', expect.objectContaining({ examinees: 'ssc' })))
    expect(api.post.mock.calls[0][1]).not.toHaveProperty('program_id')
  })

  it('keeps SSC and HSC apart, with both together last', async () => {
    await show([{ id: 3, name: 'A', program, mark: { year: '2026', exam: 'ssc' } }, { id: 5, name: 'H', program, mark: { year: '2026', exam: 'hsc' } }])
    const pick = await screen.findByRole('option', { name: 'HSC examinees' })
    expect([...pick.closest('select').options].map(o => o.value).slice(-3)).toEqual(['ssc', 'hsc', 'all'])
  })

  it('is not offered without examinees', async () => {
    await show([{ id: 4, name: 'B', program }])
    expect(screen.queryByRole('option', { name: /examinees/ })).toBeNull()
  })
})
