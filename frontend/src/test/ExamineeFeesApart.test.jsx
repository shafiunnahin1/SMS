import { it, expect, vi } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import ExamineeFees from '../features/fees/ExamineeFees'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))

// D402 BRD.5: the SSC and the HSC examinees each have their own switches, side by side
it('switches a fee and the older dues for one exam only', async () => {
  const view = { students: 5, first_stage: true, exams: [{ exam: 'ssc', students: 3, first_stage: false }, { exam: 'hsc', students: 2, first_stage: true }],
    heads: [{ id: 3, name: 'Bus', frequency: 'monthly', on: true, since: { ssc: null, hsc: '2027-02-01' } }] }
  i18n.changeLanguage('en')
  useAuthStore.setState({ user: { role: 'admin' } })
  useUiStore.setState({ addToast: vi.fn() })
  api.get.mockImplementation((u) => Promise.resolve({ data: { data: u.includes('first-stage') ? { on: true, students: 0, total: '0.00', rows: [] } : view } }))
  api.put.mockResolvedValue({ data: { data: view } })
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><ExamineeFees /></MemoryRouter></QueryClientProvider>)
  const ssc = await screen.findByRole('checkbox', { name: 'Bus: SSC examinees' })
  const hsc = screen.getByRole('checkbox', { name: 'Bus: HSC examinees' })
  expect([ssc.checked, hsc.checked]).toEqual([false, true])
  fireEvent.click(hsc)
  await waitFor(() => expect(api.put).toHaveBeenCalledWith('/fees/examinees/heads/3', { on: false, exam: 'hsc' }))
  expect(screen.getByText('Unpaid fees of class 9 (SSC examinees)')).toBeInTheDocument()
  await waitFor(() => expect(hsc).not.toBeDisabled())
  fireEvent.click(screen.getAllByText('See names and amounts')[1])
  fireEvent.click(await screen.findByText('Take out of the list'))
  await waitFor(() => expect(api.put).toHaveBeenLastCalledWith('/fees/examinees/first-stage', { on: false, exam: 'hsc' }))
})
