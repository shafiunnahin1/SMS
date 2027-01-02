import { beforeEach, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import i18n from '../i18n'
import api from '../api/axios'
import AttendanceSheetPrint, { addMonths } from '../features/attendance/AttendanceSheetPrint'
import { thisMonth } from '../features/attendance/AttendanceReport'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))

beforeEach(async () => { await i18n.changeLanguage('en'); api.get.mockReset(); URL.createObjectURL = vi.fn(() => 'blob:x'); URL.revokeObjectURL = vi.fn() })

// D403 ATS.1
it('prints the empty sheet of this section first, and by choice the saved days of every section', async () => {
  api.get.mockResolvedValue({ data: new Blob(['%PDF'], { type: 'application/pdf' }) })
  render(<AttendanceSheetPrint batchId={7} />)
  const print = () => fireEvent.click(screen.getByRole('button', { name: /Download sheet/ }))
  print()
  await waitFor(() => expect(api.get).toHaveBeenLastCalledWith('/attendance/sheet', { params: { batch_id: 7, month: thisMonth(), filled: 0, whole: 0 }, responseType: 'blob' }))
  fireEvent.click(screen.getByLabelText(/With saved attendance/))
  fireEvent.click(screen.getByLabelText(/The whole/))
  await waitFor(() => expect(screen.getByRole('button', { name: /Download sheet/ })).toBeEnabled())
  print()
  await waitFor(() => expect(api.get).toHaveBeenLastCalledWith('/attendance/sheet', { params: { batch_id: 7, month: thisMonth(), filled: 1, whole: 1 }, responseType: 'blob' }))
})

it('offers the last, this and the next month only', () => {
  render(<AttendanceSheetPrint batchId={7} />)
  fireEvent.change(screen.getByLabelText('Month'), { target: { value: addMonths(thisMonth(), 2) } })
  expect(screen.queryByRole('button', { name: /Download sheet/ })).toBeNull()
  expect(screen.getByRole('alert')).toHaveTextContent('Choose the last, this or the next month.')
  expect([addMonths('2027-01', -1), addMonths('2026-12', 1)]).toEqual(['2026-12', '2027-01'])
})
