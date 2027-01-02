import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import i18n from '../i18n'
import api from '../api/axios'
import RollEditor from '../features/academic/RollEditor'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const members = [
  { enrollment_id: 1, roll_no: 5, name: 'Rafi', code: 'S1' },
  { enrollment_id: 2, roll_no: 7, name: 'Ayesha', code: 'S2' },
]

// D295 (4): whole-section roll edit with preview, duplicate marks and a by-name fill that does not save
describe('roll editor (D295)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en') })

  it('swaps two rolls in one save and previews the change', async () => {
    api.put.mockResolvedValue({ data: { data: { changed: 2 } } })
    const done = vi.fn()
    render(<RollEditor batchId={9} members={members} onDone={done} onCancel={() => {}} />)
    fireEvent.change(screen.getByLabelText('Rafi'), { target: { value: '7' } })
    expect(screen.getByRole('alert')).toHaveTextContent('Roll 7 appears more than once')
    expect(screen.getByRole('button', { name: 'Save rolls' })).toBeDisabled()
    fireEvent.change(screen.getByLabelText('Ayesha'), { target: { value: '5' } })
    expect(screen.getByText('Rafi: 5 → 7')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Save rolls' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/batches/9/rolls', { rolls: [{ enrollment_id: 1, roll_no: 7 }, { enrollment_id: 2, roll_no: 5 }] }))
    expect(done).toHaveBeenCalled()
  })

  it('numbers by name without saving and shows a server error', async () => {
    api.put.mockRejectedValue({ response: { status: 422, data: { errors: { rolls: ['Roll 1 already belongs to X'] } } } })
    render(<RollEditor batchId={9} members={members} onDone={() => {}} onCancel={() => {}} />)
    fireEvent.click(screen.getByRole('button', { name: 'Number rolls by name' }))
    expect(screen.getByLabelText('Ayesha')).toHaveValue('1')
    expect(screen.getByLabelText('Rafi')).toHaveValue('2')
    expect(api.put).not.toHaveBeenCalled()
    fireEvent.click(screen.getByRole('button', { name: 'Save rolls' }))
    expect(await screen.findByText('Roll 1 already belongs to X')).toBeInTheDocument()
  })
})
