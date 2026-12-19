import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import FourthSubjectEditor, { fourthOptions } from '../features/academic/FourthSubjectEditor'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>{el}</QueryClientProvider>)
const subjects = [
  { id: 1, name: 'Bangla', is_optional: false, group_ids: [] },
  { id: 2, name: 'Higher Math', is_optional: true, group_ids: [7] },
  { id: 3, name: 'Agriculture', is_optional: true, group_ids: [] },
  { id: 4, name: 'Finance', is_optional: true, group_ids: [8] },
]
const members = [
  { enrollment_id: 11, roll_no: 1, name: 'Rafi', optional_subject_id: 2 },
  { enrollment_id: 12, roll_no: 2, name: 'Ayesha', optional_subject_id: null },
]

// D310: a whole section's 4th subjects; only optional subjects of the section's group; only changed rows are saved
describe('4th subject editor (D310)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en') })

  it('lists only optional subjects common or of the group', () => {
    expect(fourthOptions(subjects, 7).map(s => s.id)).toEqual([2, 3])
    expect(fourthOptions(subjects, null).map(s => s.id)).toEqual([3])
  })

  it('gives one subject to all and saves only the changed rows', async () => {
    api.get.mockResolvedValue({ data: { data: subjects } })
    api.put.mockResolvedValue({ data: { data: {} } })
    const done = vi.fn()
    at(<FourthSubjectEditor batch={{ id: 9, program_id: 1, group_id: 7 }} members={members} onDone={done} onCancel={() => {}} />)
    const all = await screen.findByLabelText('One subject for everyone')
    expect([...all.options].map(o => o.textContent)).toEqual(['No 4th subject', 'Higher Math', 'Agriculture'])
    fireEvent.change(all, { target: { value: '2' } })
    fireEvent.click(screen.getByRole('button', { name: 'Give to all' }))
    expect(screen.getByText("1 students' 4th subject will change")).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Save 4th subjects' }))
    await waitFor(() => expect(done).toHaveBeenCalled())
    expect(api.put).toHaveBeenCalledTimes(1)
    expect(api.put).toHaveBeenCalledWith('/enrollments/12', { optional_subject_id: 2 })
  })

  it('stops and names the student when the server refuses', async () => {
    api.get.mockResolvedValue({ data: { data: subjects } })
    api.put.mockRejectedValue({ response: { data: { errors: { optional_subject_id: ['Not allowed'] } } } })
    const done = vi.fn()
    at(<FourthSubjectEditor batch={{ id: 9, program_id: 1, group_id: 7 }} members={members} onDone={done} onCancel={() => {}} />)
    fireEvent.change(await screen.findByLabelText('Ayesha'), { target: { value: '3' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save 4th subjects' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Could not save the 4th subject of Ayesha: Not allowed')
    expect(done).not.toHaveBeenCalled()
  })

  it('says when no subject is marked optional', async () => {
    api.get.mockResolvedValue({ data: { data: [subjects[0]] } })
    at(<FourthSubjectEditor batch={{ id: 9, program_id: 1, group_id: null }} members={members} onDone={() => {}} onCancel={() => {}} />)
    expect(await screen.findByText(/Tick it on the subjects page first/)).toBeInTheDocument()
  })
})
