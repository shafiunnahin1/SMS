import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import RollSetup from '../pages/academic/RollSetup'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))

const SETUP = { program_id: 7, weights: [], applied_at: null, exam_groups: [{ id: 1, name: 'Half-yearly', academic_year: 2026 }, { id: 2, name: 'Annual', academic_year: 2026 }],
  rows: [{ id: 1, student: { id: 5, student_id: 'S-1', name: 'Rahim' }, score: null, old_roll: 3, current_roll: null, roll_no: 1 }] }

// D300 (5) AY.3: exam groups with percentages (sum 100), then set the rolls
describe('roll setup (D300 AY.3)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ openConfirm: (c) => c.onConfirm() })
  })

  it('saves exams with percentages and sets the rolls', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? [{ id: 9, name: '2027', start_date: '2099-01-01', end_date: '2099-12-31', is_current: false }]
      : u === '/programs' ? [{ id: 7, name: 'Seven' }] : SETUP } }))
    api.put.mockResolvedValue({ data: { data: { ...SETUP, weights: [{ exam_group_id: 1, percent: 30 }, { exam_group_id: 2, percent: 70 }] } } })
    api.post.mockResolvedValue({ data: { data: { ...SETUP, weights: [{ exam_group_id: 1, percent: 100 }], applied_at: 'x' } } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><RollSetup /></MemoryRouter></QueryClientProvider>)
    const cls = (await screen.findAllByRole('combobox'))[1]
    await screen.findByRole('option', { name: 'Seven' })
    fireEvent.change(cls, { target: { value: '7' } })
    expect((await screen.findAllByText('Newcomer')).length).toBeGreaterThan(0)
    fireEvent.click(screen.getByRole('button', { name: 'Add exam' }))
    fireEvent.click(screen.getByRole('button', { name: 'Add exam' }))
    const exams = screen.getAllByLabelText('Exam'); const pcts = screen.getAllByLabelText('Percent')
    fireEvent.change(exams[0], { target: { value: '1' } }); fireEvent.change(pcts[0], { target: { value: '30' } })
    fireEvent.change(exams[1], { target: { value: '2' } }); fireEvent.change(pcts[1], { target: { value: '60' } })
    expect(screen.getByRole('button', { name: 'Save setup' })).toBeDisabled()
    fireEvent.change(pcts[1], { target: { value: '70' } })
    expect(screen.getByTestId('percent-sum')).toHaveTextContent('Total 100%')
    fireEvent.click(screen.getByRole('button', { name: 'Save setup' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/academic/years/9/roll-setup', { program_id: 7, weights: [{ exam_group_id: 1, percent: 30 }, { exam_group_id: 2, percent: 70 }] }))
    await waitFor(() => expect(screen.getByRole('button', { name: 'Set rolls' })).toBeEnabled())
    fireEvent.click(screen.getByRole('button', { name: 'Set rolls' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/roll-setup/apply', { program_id: 7 }))
  })
  it('publishes an applied roll list', async () => {
    const applied = { ...SETUP, weights: [{ exam_group_id: 1, percent: 100 }], applied_at: '2026-11-10T10:00:00Z' }
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? [{ id: 9, name: '2027', start_date: '2099-01-01', end_date: '2099-12-31', is_current: false }]
      : u === '/programs' ? [{ id: 7, name: 'Seven' }] : applied } }))
    api.post.mockResolvedValue({ data: { data: { students: 1, notified: 2, sms: 1 } } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><RollSetup /></MemoryRouter></QueryClientProvider>)
    const cls = (await screen.findAllByRole('combobox'))[1]
    await screen.findByRole('option', { name: 'Seven' })
    fireEvent.change(cls, { target: { value: '7' } })
    expect(await screen.findByRole('button', { name: 'PDF' })).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Publish (app and SMS)' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/roll-list/publish', { program_id: 7 }))
  })

  // D317 RSU.1: rule selects, the rule sentence, a hand roll, finalise and unlock
  it('saves rules and hand rolls, then finalises and unlocks', async () => {
    const applied = { ...SETUP, weights: [{ exam_group_id: 1, percent: 100 }], applied_at: '2026-11-10T10:00:00Z', absent_rule: 'zero', tie_rule: 'old_roll', locked_at: null,
      rows: [{ id: 1, student: { id: 5, student_id: 'S-1', name: 'Rahim' }, score: 40, missed: true, newcomer: false, manual: false, old_roll: 3, current_roll: 1, roll_no: 1 }] }
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? [{ id: 9, name: '2027', start_date: '2099-01-01', end_date: '2099-12-31', is_current: false }]
      : u === '/programs' ? [{ id: 7, name: 'Seven' }] : applied } }))
    api.put.mockResolvedValue({ data: { data: { ...applied, absent_rule: 'last' } } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><RollSetup /></MemoryRouter></QueryClientProvider>)
    const cls = (await screen.findAllByRole('combobox'))[1]
    await screen.findByRole('option', { name: 'Seven' })
    fireEvent.change(cls, { target: { value: '7' } })
    expect(await screen.findByTestId('rules-now')).toHaveTextContent('missed exam - Count it as 0; equal scores - Old roll decides')
    expect(screen.getAllByText('(Missed an exam)').length).toBeGreaterThan(0)
    fireEvent.change(screen.getByLabelText('If an exam was missed'), { target: { value: 'last' } })
    expect(screen.getByRole('button', { name: 'Set rolls' })).toBeDisabled()
    fireEvent.click(screen.getByRole('button', { name: 'Save setup' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/academic/years/9/roll-setup', { program_id: 7, weights: [{ exam_group_id: 1, percent: 100 }], absent_rule: 'last', tie_rule: 'old_roll' }))
    expect(await screen.findByTestId('rules-now')).toHaveTextContent('Put the student after the ranked ones')
    api.post.mockResolvedValueOnce({ data: { data: { ...applied, rows: [{ ...applied.rows[0], manual: true, roll_no: 4, current_roll: 4 }] } } })
    fireEvent.change(screen.getAllByLabelText('Roll by hand Rahim')[0], { target: { value: '4' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save hand rolls' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/roll-setup/manual', { program_id: 7, rows: [{ id: 1, roll_no: 4 }] }))
    expect((await screen.findAllByText('(Set by hand)')).length).toBeGreaterThan(0)
    api.post.mockResolvedValueOnce({ data: { data: { ...applied, locked_at: '2026-11-11T10:00:00Z' } } })
    fireEvent.click(screen.getByRole('button', { name: 'Finalise' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/roll-setup/lock', { program_id: 7 }))
    expect(await screen.findByText('Rolls are final. Unlock to change them.')).toBeInTheDocument()
    expect(screen.getByRole('button', { name: 'Save setup' })).toBeDisabled()
    expect(screen.getAllByLabelText('Roll by hand Rahim')[0]).toBeDisabled()
    api.post.mockResolvedValueOnce({ data: { data: applied } })
    fireEvent.click(screen.getByRole('button', { name: 'Unlock' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/roll-setup/unlock', { program_id: 7 }))
  })
})
