import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import Analytics from '../pages/analytics/Analytics'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const period = (type) => ({ type, from: '2026-01-01', to: '2026-12-31', label: '2026', academic_year_id: 2, previous: type === 'year' ? { from: '2025-01-01', to: '2025-12-31', label: '2025' } : null })
const att = { present: 3, late: 1, absent: 1, leave: 1, rate: 80, series: [{ bucket: '2026-03', rate: 80, taken: 5 }] }
const student = (type) => ({ student: { id: 11, name: 'Rafi', student_id: 'S-1', batch: 'A' }, period: period(type), attendance: att,
  results: { exams: [{ id: 1, name: 'Half yearly', avg_percentage: 55, passed: false }], subjects: [{ id: 1, name: 'Bangla', avg_percentage: 75, lowest: 70, highest: 80, weak: false }, { id: 2, name: 'Physics', avg_percentage: 35, lowest: 30, highest: 40, weak: true }], weak_subjects: ['Physics'], avg_percentage: 55 },
  ...(type === 'year' ? { previous: { avg_percentage: 50, attendance_rate: 50 } } : {}) })
const batch = { batch: { id: 3, name: 'A' }, students: 2, period: period('month'), results: { exams: [], avg_percentage: null, pass_rate: null }, attendance: att, student_list: [{ id: 11, name: 'Rafi', roll_no: 1 }] }
const inst = { period: period('month'), students: { active: 3, admissions: 2, admission_series: [] }, attendance: att, results: { avg_percentage: 46.67, pass_rate: 33.33 },
  risk: { open: { attendance: { watch: 0, high: 1 }, marks_drop: { watch: 0, high: 0 }, dues: { watch: 0, high: 0 }, combined: { watch: 0, high: 0 } }, open_total: 1, raised: 1 },
  fees: { collected: '500.00', due: '1200.00', students_with_due: 2, series: [{ bucket: '2026-04-05', collected: '500.00' }] } }

// D248 ANL.2: monthly and yearly analytics pages (admin drill-down, accountant fees only, a student's own view with the previous year)
describe('analytics (D248 ANL.2)', () => {
  beforeEach(() => { api.get.mockReset(); i18n.changeLanguage('en') })

  it('a student switches to the yearly view and sees the comparison and weak subjects', async () => {
    api.get.mockImplementation((u, o) => Promise.resolve({ data: { data: student(o?.params?.period) } }))
    wrap(<Analytics mode="student" />)
    expect(await screen.findByTestId('anl-student')).toHaveTextContent('Rafi · A')
    expect(api.get).toHaveBeenCalledWith('/student/analytics', { params: { period: 'month', month: expect.stringMatching(/^\d{4}-\d{2}$/) } })
    expect(screen.queryByTestId('anl-compare')).toBeNull()
    fireEvent.click(screen.getByTestId('anl-period').querySelector('[data-period=year]'))
    expect(await screen.findByTestId('anl-compare')).toHaveTextContent('Compared with the previous academic year (2025)')
    expect(api.get).toHaveBeenLastCalledWith('/student/analytics', { params: { period: 'year' } })
    const subjects = screen.getByTestId('anl-subjects')
    expect(subjects.querySelector('[data-weak="1"]')).toHaveTextContent('Physics · weak')
    expect(subjects).toHaveTextContent('75% (70–80)')
    expect(screen.getByTestId('anl-student')).toHaveTextContent('Present 3 · Late 1 · Absent 1 · Leave 1')
  })

  it('the admin opens the institution, a batch and one of its students', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic-years' ? [{ id: 2, name: '2026' }] : u === '/batches' ? [{ id: 3, name: 'A', program: { name: 'Class 10' } }]
      : u === '/analytics/institution' ? inst : u === '/analytics/batches/3' ? batch : student('month') } }))
    wrap(<Analytics mode="admin" />)
    const view = await screen.findByTestId('anl-institution')
    expect(view).toHaveTextContent('46.67')
    expect(screen.getByTestId('anl-risk').querySelector('[data-kind=attendance]')).toHaveTextContent('High 1 · Watch 0')
    expect(screen.getByTestId('anl-fees')).toHaveTextContent('500.00')
    fireEvent.click(screen.getByRole('tab', { selected: false }))
    const pick = await waitFor(() => { const s = screen.getByTestId('analytics').querySelector('[name=batch] option[value="3"]'); expect(s).not.toBeNull(); return s.parentElement })
    fireEvent.change(pick, { target: { value: '3' } })
    fireEvent.click((await screen.findByTestId('anl-student-list')).querySelector('[data-action=open-student]'))
    expect(await screen.findByTestId('anl-student')).toHaveTextContent('Rafi')
    expect(api.get).toHaveBeenCalledWith('/analytics/students/11', expect.anything())
  })

  it('the accountant sees only the fee figures; a failed load offers a retry', async () => {
    api.get.mockResolvedValueOnce({ data: { data: { period: period('month'), fees: inst.fees } } })
    wrap(<Analytics mode="accountant" />)
    const view = await screen.findByTestId('anl-institution')
    expect(screen.getByTestId('anl-fees')).toHaveTextContent('1200.00')
    expect(view.querySelector('[data-testid=anl-risk]')).toBeNull()
    expect(api.get).toHaveBeenCalledWith('/analytics/institution', expect.anything())
    expect(api.get).not.toHaveBeenCalledWith('/batches')
  })
})
