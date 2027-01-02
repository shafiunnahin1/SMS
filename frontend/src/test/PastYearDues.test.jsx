import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import PastYearDues from '../features/fees/PastYearDues'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))

const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><PastYearDues /></MemoryRouter></QueryClientProvider>)
const NAMES = { id: 4, name: '2026', on: false, students: 1, total: '6000.00', rows: [{ id: 9, student_id: 'S-1', name: 'Rahim', batch: 'Five A', items: [{ name: 'Tuition', count: 12 }], amount: '6000.00' }] }

describe('unpaid fees of an earlier academic year (D399 YR.3)', () => {
  let years
  let names
  beforeEach(() => {
    years = [{ id: 4, name: '2026', on: false }]; names = NAMES
    for (const f of ['get', 'put']) api[f].mockReset()
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u.endsWith('/4') ? names : { years } } }))
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: { role: 'admin' } })
    useUiStore.setState({ addToast: vi.fn() })
  })

  it('names and total first, then on with exactly those numbers', async () => {
    api.put.mockRejectedValueOnce({ response: { data: { message: 'The dues changed meanwhile.' } } }).mockResolvedValueOnce({ data: { data: { years: [{ id: 4, name: '2026', on: true }] } } })
    at()
    expect(await screen.findByText('Not in the list of dues now.')).toBeInTheDocument()
    fireEvent.click(screen.getByText('See names and amounts'))
    const box = await screen.findByTestId('first-stage')
    expect(box).toHaveTextContent('Rahim')
    expect(box).toHaveTextContent('6,000')
    expect(box).toHaveTextContent('Do not switch it on then.')
    fireEvent.click(within(box).getByText('Put in the list of dues'))
    expect(await screen.findByRole('alert')).toHaveTextContent('The dues changed meanwhile.')
    fireEvent.click(await screen.findByText('Put in the list of dues'))
    await waitFor(() => expect(api.put).toHaveBeenLastCalledWith('/fees/past-years/4', { on: true, students: 1, total: '6000.00' }))
    await waitFor(() => expect(screen.queryByTestId('first-stage')).toBeNull())
    expect(screen.getByText('In the list of dues, until paid or waived.')).toBeInTheDocument()
  })

  it('a year that is on can be taken off', async () => {
    years = [{ id: 4, name: '2026', on: true }]; names = { ...NAMES, on: true }
    api.put.mockResolvedValue({ data: { data: { years: [{ id: 4, name: '2026', on: false }] } } })
    at()
    fireEvent.click(await screen.findByText('See names and amounts'))
    fireEvent.click(await screen.findByText('Take out of the list'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/fees/past-years/4', { on: false }))
  })

  it('others see the state only, and nothing where no year has ended', async () => {
    useAuthStore.setState({ user: { role: 'accountant' } })
    const { unmount } = at()
    await screen.findByTestId('past-year-dues')
    expect(screen.queryByText('See names and amounts')).toBeNull()
    unmount()
    years = []; api.get.mockClear()
    at()
    await waitFor(() => expect(api.get).toHaveBeenCalled())
    expect(screen.queryByTestId('past-year-dues')).toBeNull()
  })
})
