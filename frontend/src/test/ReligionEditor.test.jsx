import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import i18n from '../i18n'
import api from '../api/axios'
import ReligionEditor from '../features/academic/ReligionEditor'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const members = [
  { student_id: 21, roll_no: 1, name: 'Rafi', religion: null },
  { student_id: 22, roll_no: 2, name: 'Ayesha', religion: 'islam' },
  { student_id: 23, roll_no: 3, name: 'Joy', religion: 'Hindu text' },
]

// D316: a whole section's religion; "give to all" then one exception; only changed rows are saved
describe('religion editor (D316)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en') })

  it('gives Islam to all, one Hindu, and saves only the changes', async () => {
    api.put.mockResolvedValue({ data: { success: true } })
    const done = vi.fn()
    render(<ReligionEditor members={members} onDone={done} onCancel={() => {}} />)
    fireEvent.change(screen.getByLabelText('Religion for all'), { target: { value: 'islam' } })
    fireEvent.click(screen.getByText('Give to all'))
    fireEvent.change(screen.getByLabelText('Joy'), { target: { value: 'hindu' } })
    expect(screen.getByText('2 religions will change')).toBeTruthy()
    fireEvent.click(screen.getByText('Save religions'))
    await waitFor(() => expect(done).toHaveBeenCalled())
    expect(api.put.mock.calls).toEqual([['/students/21', { religion: 'islam' }], ['/students/23', { religion: 'hindu' }]])
  })

  it('shows only those without religion and stops at an error', async () => {
    api.put.mockRejectedValue({ response: { data: { errors: { religion: ['bad'] } } } })
    render(<ReligionEditor members={members} onDone={() => {}} onCancel={() => {}} />)
    fireEvent.click(screen.getByLabelText('Only those without religion'))
    expect(screen.queryByLabelText('Ayesha')).toBeNull()
    expect(screen.getByLabelText('Joy')).toBeTruthy()
    fireEvent.change(screen.getByLabelText('Rafi'), { target: { value: 'christian' } })
    fireEvent.click(screen.getByText('Save religions'))
    expect(await screen.findByRole('alert')).toHaveProperty('textContent', "Could not save Rafi's religion: bad")
  })
})
