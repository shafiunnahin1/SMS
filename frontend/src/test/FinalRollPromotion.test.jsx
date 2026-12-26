import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import NextYear from '../pages/admin/academic/NextYear'
import RollSetup from '../pages/academic/RollSetup'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const years = [{ id: 8, name: '2099', is_current: false, start_date: '2099-01-01', end_date: '2099-12-31' }, { id: 7, name: '2026', is_current: true, end_date: '2098-12-31' }]
const sheet = { id: 31, name: 'Annual', version: 1, program_id: 1, program: 'Six', results: [{ student_id: 5, is_pass: true, total_percentage: '80.00', position: 1 }, { student_id: 6, is_pass: false, total_percentage: '30.00', position: null }] }

// D345 FRR.2: the promotion list pre-ticks the passed of the picked published sheet; the roll page sets rolls from a sheet
describe('promotion and rolls from the final result (D345 FRR.2)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put', 'delete']) api[f].mockReset()
    i18n.changeLanguage('en')
    useInstitutionStore.setState({ modules: [], roles: ['admin'], settings: {} }); useAuthStore.setState({ user: { role: 'admin' } })
    useUiStore.setState({ openConfirm: (c) => c.onConfirm() })
  })

  it('pre-ticks the passed students and marks the failed', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data:
      u === '/academic/years' ? years : u === '/programs' ? [{ id: 2, name: 'Seven', has_groups: false }] : u === '/academic/years/8/result-sheets' ? [sheet]
        : u === '/batches' ? [{ id: 4, name: 'A', program: { id: 1, name: 'Six' } }] : u === '/batches/4/students' ? [{ student_id: 5, name: 'Rahim', roll_no: 3 }, { student_id: 6, name: 'Karim', roll_no: 4 }] : [] } }))
    api.post.mockResolvedValue({ data: { data: { promoted: 1, skipped: [] } } })
    wrap(<NextYear />)
    expect(await screen.findByLabelText('Academic year')).toHaveValue('8')
    fireEvent.change(screen.getAllByRole('combobox')[1], { target: { value: '2' } })
    fireEvent.click(await screen.findByRole('button', { name: /Promote$/ }))
    const from = await screen.findByLabelText(/Current year/)
    await waitFor(() => expect(from.querySelectorAll('option').length).toBeGreaterThan(1))
    fireEvent.change(from, { target: { value: '4' } })
    await screen.findByText('Karim')
    fireEvent.change(await screen.findByLabelText(/Final result/), { target: { value: '31' } })
    expect(await screen.findByTestId('failed-mark')).toHaveTextContent('Failed')
    fireEvent.click(screen.getByRole('button', { name: 'Promote 1' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/8/promote', { program_id: 2, group_id: null, student_ids: [5] }))
  })

  it('sets the rolls from a picked result sheet', async () => {
    const setup = { program_id: 7, weights: [], applied_at: null, result_sheet_id: null, exam_groups: [], rows: [] }
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? [{ id: 9, name: '2027', start_date: '2099-01-01', end_date: '2099-12-31', is_current: false }]
      : u === '/programs' ? [{ id: 7, name: 'Seven' }] : u === '/academic/years/9/result-sheets' ? [sheet] : setup } }))
    api.put.mockResolvedValue({ data: { data: { ...setup, result_sheet_id: 31 } } })
    wrap(<RollSetup />)
    const cls = (await screen.findAllByRole('combobox'))[1]
    await screen.findByRole('option', { name: 'Seven' })
    fireEvent.change(cls, { target: { value: '7' } })
    expect(screen.queryByRole('option', { name: /Annual/ }) ?? await screen.findByRole('option', { name: /Annual/ })).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Set rolls' })).toBeDisabled()
    fireEvent.change(screen.getByLabelText('Rolls from the result sheet'), { target: { value: '31' } })
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/academic/years/9/roll-setup', { program_id: 7, weights: [], result_sheet_id: 31 }))
    await waitFor(() => expect(screen.getByRole('button', { name: 'Set rolls' })).toBeEnabled())
  })
})
