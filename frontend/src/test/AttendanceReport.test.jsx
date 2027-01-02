import { beforeEach, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import AttendanceReport, { thisMonth } from '../features/attendance/AttendanceReport'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))

const row = { student_id: 1, roll: 4, name: 'Rafi', marks: { 1: 'P', 2: 'A' }, present: 1, absent: 1, late: 0, leave: 0, total_days: 2, percentage: 50 }
const blank = { ...row, student_id: 2, roll: 5, name: 'Mina', marks: {}, present: 0, absent: 0, total_days: 0, percentage: 0 }
const section = (id, title, rows) => ({ id, title, teacher: 'Karim', count: rows.length, taken: 2, rows })
const grid = (sections) => ({ days: [{ day: 1, weekday: 1, off: null }, { day: 2, weekday: 2, off: null }, { day: 3, weekday: 3, off: 'Sports Day' }], holidays: ['3 Sports Day'], sections })

beforeEach(async () => {
  await i18n.changeLanguage('en'); api.get.mockReset(); URL.createObjectURL = vi.fn(() => 'blob:x'); URL.revokeObjectURL = vi.fn()
  api.get.mockImplementation((url, { params }) => Promise.resolve(params.format ? { data: new Blob(['%PDF'], { type: 'application/pdf' }) }
    : { data: { data: { rows: [], grid: grid([section(7, 'Six A', [row, blank]), ...(params.whole ? [section(8, 'Six B', [])] : [])]) } } }))
})

const show = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><AttendanceReport batchId={7} /></QueryClientProvider>)

// D403 ATS.2
it('shows each day of the section with the totals, and every section of the class by choice', async () => {
  show()
  const line = (name) => within(screen.getByRole('rowheader', { name }).closest('tr')).getAllByRole('cell').map(c => c.textContent)
  await screen.findByRole('rowheader', { name: 'Rafi' })
  expect(line('Rafi')).toEqual(['4', 'P', 'A', '', '1', '1', '0', '0', '50%'])
  expect(line('Mina').at(-1)).toBe('—')   // nothing taken: no rate, not 0%
  expect(screen.getByTitle('Sports Day')).toBeInTheDocument()
  expect(screen.getAllByTestId('attendance-report')).toHaveLength(1)
  fireEvent.click(screen.getByLabelText(/The whole/))
  await waitFor(() => expect(screen.getAllByTestId('attendance-report')).toHaveLength(2))
  expect(screen.getByText('No student here.')).toBeInTheDocument()
  fireEvent.click(screen.getByRole('button', { name: 'Download PDF' }))
  await waitFor(() => expect(api.get).toHaveBeenLastCalledWith('/attendance/report', { params: { batch_id: 7, month: thisMonth(), whole: 1, format: 'pdf' }, responseType: 'blob' }))
})
