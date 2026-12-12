import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { TeacherStudents, TeacherStudentProfile } from '../pages/teacher/TeacherStudents'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))

const student = (batchId) => ({ id: 5, student_id: '2026000005', name: 'Rahim', guardian_phone: '01711000001', date_of_birth: '2012-03-04',
  address: 'Dhaka', photo_url: null, batch: { id: batchId, name: 'A' }, enrollments: [{ id: 9, batch: { id: batchId, name: 'A' }, program: { id: 1, name: 'Class 8' } }] })

const at = (path) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
  <MemoryRouter initialEntries={[path]}><Routes>
    <Route path="/teacher/students" element={<TeacherStudents />} />
    <Route path="/teacher/students/:id" element={<TeacherStudentProfile />} />
  </Routes></MemoryRouter></QueryClientProvider>)

// D287 TSA.1: the list opens on own classes (mine=1) and can show everyone; the edit form appears only for an own-class student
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

  it('edits the five fields for an own-class student only', async () => {
    api.get.mockImplementation((url) => Promise.resolve({ data: { data: url === '/teacher/batches' ? [{ id: 2 }] : student(2) } }))
    api.post.mockResolvedValue({ data: {} })
    at('/teacher/students/5')
    fireEvent.click(await screen.findByRole('button', { name: 'Edit' }))
    fireEvent.change(screen.getByLabelText('Address'), { target: { value: 'Khulna' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    const [url, fd] = api.post.mock.calls[0]
    expect(url).toBe('/students/5')
    expect(fd.get('address')).toBe('Khulna')
    expect(fd.get('_method')).toBe('PUT')
    expect([...fd.keys()].sort()).toEqual(['_method', 'address', 'date_of_birth', 'guardian_phone', 'name'])
  })

  it('shows no edit button for another class', async () => {
    api.get.mockImplementation((url) => Promise.resolve({ data: { data: url === '/teacher/batches' ? [{ id: 2 }] : student(3) } }))
    at('/teacher/students/5')
    await screen.findByTestId('teacher-student-profile')
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/teacher/batches'))
    expect(screen.queryByRole('button', { name: 'Edit' })).toBeNull()
  })
})
