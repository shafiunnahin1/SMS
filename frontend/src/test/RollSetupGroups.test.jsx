import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import RollSetup from '../pages/academic/RollSetup'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))

const SETUP = { program_id: 10, group_id: 3, weights: [], applied_at: null, exam_groups: [],
  rows: [{ id: 1, student: { id: 5, student_id: 'B-1', name: 'Karim' }, score: null, old_roll: null, current_roll: null, roll_no: 1 }] }

// D351 RPG.1: a class with groups picks a group first; every call carries it; a duplicate roll shows the server's message
describe('roll setup per group (D351)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ openConfirm: (c) => c.onConfirm(), toasts: [] })
  })

  it('asks for a group, sends it, and shows a duplicate roll error', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? [{ id: 9, name: '2027', start_date: '2099-01-01', end_date: '2099-12-31', is_current: false }]
      : u === '/programs' ? [{ id: 10, name: 'Ten', has_groups: true }] : u === '/academic-groups' ? [{ id: 2, name: 'Science' }, { id: 3, name: 'Business Studies' }] : SETUP } }))
    api.post.mockRejectedValue({ response: { status: 422, data: { message: 'This roll is already taken in this class and group.' } } })
    const addToast = vi.fn(); useUiStore.setState({ addToast })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><RollSetup /></MemoryRouter></QueryClientProvider>)
    const cls = (await screen.findAllByRole('combobox'))[1]
    await screen.findByRole('option', { name: 'Ten' })
    fireEvent.change(cls, { target: { value: '10' } })
    expect(await screen.findByText('Pick a group.')).toBeInTheDocument()
    await screen.findByRole('option', { name: 'Business Studies' })
    fireEvent.change(screen.getByLabelText('Group'), { target: { value: '3' } })
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/academic/years/9/roll-setup', { params: { program_id: 10, group_id: 3 } }))
    fireEvent.change(await screen.findByLabelText('Roll by hand Karim'), { target: { value: '1' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save hand rolls' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/roll-setup/manual', { program_id: 10, group_id: 3, rows: [{ id: 1, roll_no: 1 }] }))
    await waitFor(() => expect(addToast).toHaveBeenCalledWith('This roll is already taken in this class and group.', 'error'))
  })

  it('shows publish once every shown roll is saved and publishes that group', async () => {
    const saved = { ...SETUP, rows: [{ ...SETUP.rows[0], current_roll: 1, manual: true, roll_no: 1 }] }
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? [{ id: 9, name: '2027', start_date: '2099-01-01', end_date: '2099-12-31', is_current: false }]
      : u === '/programs' ? [{ id: 10, name: 'Ten', has_groups: true }] : u === '/academic-groups' ? [{ id: 3, name: 'Business Studies' }] : saved } }))
    api.post.mockResolvedValue({ data: { data: { students: 1, notified: 0, sms: 0 } } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><RollSetup /></MemoryRouter></QueryClientProvider>)
    fireEvent.change((await screen.findAllByRole('combobox'))[1], { target: { value: '10' } })
    await screen.findByRole('option', { name: 'Business Studies' })
    fireEvent.change(screen.getByLabelText('Group'), { target: { value: '3' } })
    fireEvent.click(await screen.findByRole('button', { name: /Publish/ }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/roll-list/publish', { program_id: 10, group_id: 3 }))
  })
})
