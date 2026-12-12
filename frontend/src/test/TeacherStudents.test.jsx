import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { TeacherStudents, TeacherStudentProfile } from '../pages/teacher/TeacherStudents'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))

const student = (batchId) => ({ id: 5, student_id: '2026000005', name: 'Rahim', guardian_phone: '01711000001', date_of_birth: '2012-03-04',
  address: 'Dhaka', photo_url: null, batch: { id: batchId, name: 'A' }, enrollments: [{ id: 9, batch: { id: batchId, name: 'A' }, program: { id: 1, name: 'Class 8' } }] })

const at = (path) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter initialEntries={[path]}><Routes>
    <Route path="/teacher/students" element={<TeacherStudents />} />
    <Route path="/teacher/students/:id" element={<TeacherStudentProfile />} />
  </Routes></MemoryRouter></QueryClientProvider>)

// D287 TSA.1: the list opens on own classes (mine=1) and can show everyone; D294 SAF.1: any student can be edited
describe('teacher student view (D287 TSA.1)', () => {
  beforeEach(() => { api.get.mockReset(); api.post.mockReset(); i18n.changeLanguage('en') })

  it('opens on own classes, shows class / section / year and the total, pages, and the filter can be cleared', async () => {
    const row = { ...student(2), program: { id: 1, name: 'Class 8' }, batch: { id: 2, name: 'A', academic_year: '2026' } }
    api.get.mockImplementation((url) => Promise.resolve({ data: url === '/students'
      ? { data: [row], meta: { current_page: 1, last_page: 19, total: 912 } } : { data: [] } }))
    at('/teacher/students')
    expect((await screen.findAllByText('Rahim')).length).toBeGreaterThan(0)
    const params = { q: undefined, mine: 1, program_id: undefined, batch_id: undefined, page: 1, per_page: 50 }
    expect(api.get).toHaveBeenCalledWith('/students', { params })
    expect(screen.getAllByText('Class 8').length).toBeGreaterThan(0)
    expect(screen.getAllByText('2026').length).toBeGreaterThan(0)
    expect(screen.getByTestId('student-total')).toHaveTextContent('912')
    fireEvent.click(screen.getByLabelText('Next'))
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/students', { params: { ...params, page: 2 } }))
    fireEvent.click(screen.getByLabelText('Only my classes'))
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/students', { params: { ...params, mine: undefined, page: 1 } }))
  })

  // D294 SAF.1 replaces TSA.1's own-class rule: any student, the profile fields and the admission form
  it('edits the profile fields of any student, another class too', async () => {
    api.get.mockImplementation(() => Promise.resolve({ data: { data: student(3) } }))
    api.post.mockResolvedValue({ data: {} })
    at('/teacher/students/5')
    await screen.findByTestId('teacher-student-profile')
    fireEvent.click(document.querySelector('[data-action="edit"]'))
    fireEvent.change(screen.getByLabelText('Address'), { target: { value: 'Khulna' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    const [url, fd] = api.post.mock.calls[0]
    expect(url).toBe('/students/5')
    expect(fd.get('address')).toBe('Khulna')
    expect(fd.get('_method')).toBe('PUT')
    expect([...fd.keys()].sort()).toEqual(['_method', 'address', 'date_of_birth', 'guardian_phone', 'name'])
  })

  it('fills the admission form; empty fields go as null and the siblings list is kept', async () => {
    api.get.mockImplementation(() => Promise.resolve({ data: { data: student(3) } }))
    api.put.mockResolvedValue({ data: { data: student(3) } })
    at('/teacher/students/5')
    await screen.findByTestId('admission-form')
    fireEvent.click(document.querySelector('[data-action="edit-admission-form"]'))
    fireEvent.change(screen.getByLabelText("Father's occupation"), { target: { value: 'Farmer' } })
    fireEvent.change(screen.getByLabelText("Father's monthly income"), { target: { value: '15000' } })
    fireEvent.change(screen.getAllByLabelText('District')[0], { target: { value: 'Cumilla' } })
    fireEvent.click(document.querySelector('[data-action="add-elder"]'))
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Rafi' } })
    fireEvent.click(document.querySelector('[data-action="save-admission-form"]'))
    await waitFor(() => expect(api.put).toHaveBeenCalled())
    const [url, body] = api.put.mock.calls[0]
    expect(url).toBe('/students/5')
    expect(body.father_occupation).toBe('Farmer')
    expect(body.father_monthly_income).toBe('15000')
    expect(body.mother_occupation).toBeNull()
    expect(body.permanent_address).toEqual({ district: 'Cumilla' })
    expect(body.present_address).toBeNull()
    expect(body.siblings).toEqual({ elder: [{ name: 'Rafi' }], younger: [] })
  })
})
