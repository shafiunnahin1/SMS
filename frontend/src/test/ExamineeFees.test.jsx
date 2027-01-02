import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import ExamineeFees from '../features/fees/ExamineeFees'
import { batchLabel, batchName } from '../lib/batchLabel'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))

const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><ExamineeFees /></MemoryRouter></QueryClientProvider>)
const VIEW = { students: 2, first_stage: false, exams: [{ exam: 'ssc', students: 2, first_stage: false }], heads: [{ id: 3, name: 'Lab', frequency: 'monthly', on: false, since: { ssc: null, hsc: null } }, { id: 4, name: 'Session', frequency: 'yearly', on: true, since: { ssc: '2027-02-01', hsc: null } }] }
const FIRST = { on: false, students: 1, total: '6000.00', rows: [{ id: 9, student_id: 'S-1', name: 'Rahim', batch: 'Nine A', items: [{ name: 'Tuition', count: 12 }], amount: '6000.00' }] }

describe('fees of the SSC / HSC examinees (D397 BRD.1)', () => {
  let view
  beforeEach(() => {
    view = VIEW
    for (const f of ['get', 'put']) api[f].mockReset()
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u.includes('first-stage') ? FIRST : view } }))
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: { role: 'admin' } })
    useUiStore.setState({ addToast: vi.fn() })
  })

  it('one switch for each fee', async () => {
    api.put.mockResolvedValue({ data: { data: { ...VIEW, heads: [{ ...VIEW.heads[0], on: true, since: { ssc: '2027-03-10', hsc: null } }, VIEW.heads[1]] } } })
    at()
    const lab = await screen.findByRole('checkbox', { name: /Lab/ })
    expect(lab).not.toBeChecked()
    expect(screen.getByRole('checkbox', { name: /Session/ })).toBeChecked()
    fireEvent.click(lab)
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/fees/examinees/heads/3', { on: true, exam: 'ssc' }))
    await waitFor(() => expect(screen.getByRole('checkbox', { name: /Lab/ })).toBeChecked())
  })

  it('class 9 dues: names and total first, then on with exactly those numbers', async () => {
    api.put.mockRejectedValueOnce({ response: { data: { message: 'The dues changed meanwhile.' } } }).mockResolvedValueOnce({ data: { data: { ...VIEW, first_stage: true, exams: [{ ...VIEW.exams[0], first_stage: true }] } } })
    at()
    fireEvent.click(await screen.findByText('See names and amounts'))
    const box = await screen.findByTestId('first-stage')
    expect(box).toHaveTextContent('Rahim')
    expect(box).toHaveTextContent('6,000')
    fireEvent.click(within(box).getByText('Put in the list of dues'))
    expect(await screen.findByRole('alert')).toHaveTextContent('The dues changed meanwhile.')
    await waitFor(() => expect(api.get.mock.calls.filter(c => c[0].endsWith('first-stage?exam=ssc'))).toHaveLength(2))
    fireEvent.click(await screen.findByText('Put in the list of dues'))
    await waitFor(() => expect(api.put).toHaveBeenLastCalledWith('/fees/examinees/first-stage', { on: true, students: 1, total: '6000.00', exam: 'ssc' }))
    await waitFor(() => expect(screen.queryByTestId('first-stage')).toBeNull())
    expect(screen.getByText('In the list of dues.')).toBeInTheDocument()
  })

  it('whoever only has the page sees it but changes nothing', async () => {
    useAuthStore.setState({ user: { role: 'accountant' } })
    at()
    expect(await screen.findByRole('checkbox', { name: /Lab/ })).toBeDisabled()
    expect(screen.queryByText('See names and amounts')).toBeNull()
  })

  it('nothing is shown where there is no examinee', async () => {
    view = { students: 0, first_stage: false, exams: [], heads: [VIEW.heads[0]] }
    at()
    await waitFor(() => expect(api.get).toHaveBeenCalled())
    expect(screen.queryByTestId('examinee-fees')).toBeNull()
  })

  it('a section of an earlier year says so in the pickers', () => {
    const old = { name: 'A', label: 'Ten — A', mark: { year: '2026', exam: 'ssc' } }
    expect(batchLabel(old)).toBe('Ten — A (2026 · SSC examinees)')
    expect(batchName({ name: 'A', mark: { year: '2025', exam: null } })).toBe('A (2025)')
    expect(batchName({ name: 'A', mark: null })).toBe('A')
    i18n.changeLanguage('bn')
    expect(batchName(old)).toBe('A (২০২৬ · SSC পরীক্ষার্থী)')
  })
})
