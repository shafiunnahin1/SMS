import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import YearSections from '../pages/academic/YearSections'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))

const INFO = { rolls_set: true, students: 2, unassigned: 2, sections: [{ id: 11, name: 'A', students: 0 }, { id: 12, name: 'B', students: 0 }] }
const PLACES = [{ id: 1, student: { id: 5, name: 'Rahim', student_id: 'S-1' }, roll_no: 1, batch: null, group: null }]

// D306 AY.4: make sections after the rolls, divide odd / even, move by hand
describe('dividing a coming year into sections (D306)', () => {
  beforeEach(() => { api.get.mockReset(); api.post.mockReset(); i18n.changeLanguage('en') })

  const show = async (info = INFO) => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? [{ id: 9, name: '2027', start_date: '2099-01-01', end_date: '2099-12-31', is_current: false }]
      : u === '/programs' ? [{ id: 7, name: 'Seven', has_groups: false }] : u.endsWith('/sections') ? info : PLACES } }))
    api.post.mockResolvedValue({ data: { data: info } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><YearSections /></MemoryRouter></QueryClientProvider>)
    const cls = (await screen.findAllByRole('combobox'))[1]
    await screen.findByRole('option', { name: 'Seven' })
    fireEvent.change(cls, { target: { value: '7' } })
  }

  it('asks for the rolls first', async () => {
    await show({ ...INFO, rolls_set: false, sections: [] })
    expect(await screen.findByText(/Set this class's rolls first/)).toBeInTheDocument()
  })

  it('creates, divides and moves', async () => {
    await show()
    fireEvent.change(await screen.findByLabelText(/New section names/), { target: { value: 'C, D' } })
    fireEvent.click(screen.getByRole('button', { name: 'Create sections' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/sections', { program_id: 7, group_id: undefined, names: ['C', 'D'] }))
    fireEvent.change(screen.getByLabelText('How to divide'), { target: { value: 'odd_even' } })
    fireEvent.change(screen.getByLabelText('Odd rolls'), { target: { value: '11' } })
    fireEvent.change(screen.getByLabelText('Even rolls'), { target: { value: '12' } })
    fireEvent.click(screen.getByRole('button', { name: 'Divide' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/sections/divide', { program_id: 7, group_id: undefined, method: 'odd_even', odd_batch_id: 11, even_batch_id: 12 }))
    fireEvent.click(await screen.findByRole('checkbox'))
    fireEvent.change(screen.getByLabelText('To section'), { target: { value: '12' } })
    fireEvent.click(screen.getByRole('button', { name: 'Move 1' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/sections/transfer', { student_ids: [5], batch_id: 12 }))
  })
})
