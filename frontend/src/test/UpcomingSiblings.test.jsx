import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import UpcomingSiblings from '../features/students/UpcomingSiblings'
import StudentAdd from '../pages/admin/students/StudentAdd'
import StudentForm from '../features/students/StudentForm'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const at = (el, url = '/') => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[url]}>{el}</MemoryRouter></QueryClientProvider>)
const sent = (body) => Object.fromEntries(body.entries())
const ROWS = [
  { kind: 'upcoming', elder_id: 7, elder_student_id: 'S-7', elder_name: 'Rahim', index: 0, name: 'Mitu', dob: '2022-01-01', age: 4, class: null, institution: null,
    prefill: { name: 'Mitu', date_of_birth: '2022-01-01', father_name: 'Karim', guardian_phone: '01711000111' } },
  { kind: 'class6', elder_id: 7, elder_student_id: 'S-7', elder_name: 'Rahim', index: 1, name: 'Rina', dob: null, age: null, class: '5', institution: 'Other', prefill: { name: 'Rina' } },
]

// D318 UPC.1: younger-sibling reminders on every institution user's dashboard; "Admit" opens the admission with the family's details
describe('upcoming siblings (D318 UPC.1)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put']) api[f].mockReset()
    i18n.changeLanguage('en')
    useInstitutionStore.setState({ modules: ['students'], institution: { institution_type: 'school' } })
  })

  it('a teacher sees both reminder lists without an admit link; the head and a person who may edit students get the link', async () => {
    api.get.mockResolvedValue({ data: { data: ROWS } })
    useAuthStore.setState({ role: 'teacher', user: { role: 'teacher', admin_pages: ['students'], admin_page_access: { students: 'view' } } })   // D353: students page ticked "view"
    const { unmount } = at(<UpcomingSiblings />)
    const box = await screen.findByTestId('upcoming-siblings')
    expect(box.querySelector('[data-kind="upcoming"]')).toHaveTextContent('Mitu · age 4')
    expect(box.querySelector('[data-kind="class6"]')).toHaveTextContent('Rina · class 5')
    expect(box).toHaveTextContent('sibling of Rahim')
    expect(screen.queryByText('Admit')).toBeNull()
    unmount()
    const edit = role => ({ role, user: { role, admin_pages: ['students'], admin_page_access: { students: 'edit' } } })   // D353 (3): the admin's whole page
    for (const who of [{ role: 'admin', user: { role: 'admin' } }, edit('teacher'), edit('accountant'), edit('institution_staff')]) {
      useAuthStore.setState(who)
      const { unmount: close } = at(<UpcomingSiblings />)
      expect((await screen.findAllByText('Admit'))[0], who.role).toHaveAttribute('href', '/admin/students/new?sibling_of=7&sib=0')
      close()
    }
  })

  it('a teacher without the students page ticked sends no request (D353 ONEP.1: the server would refuse it)', async () => {
    api.get.mockResolvedValue({ data: { data: ROWS } })
    useAuthStore.setState({ role: 'teacher', user: { role: 'teacher', admin_pages: ['attendance'] } })
    at(<><UpcomingSiblings /><p>end</p></>)
    await screen.findByText('end')
    expect(api.get).not.toHaveBeenCalledWith('/students/upcoming-siblings')
    expect(screen.queryByTestId('upcoming-siblings')).toBeNull()
  })

  it('shows nothing when there is no reminder', async () => {
    api.get.mockResolvedValue({ data: { data: [] } })
    useAuthStore.setState({ role: 'accountant', user: { role: 'accountant', admin_pages: ['students'] } })
    at(<><UpcomingSiblings /><p>end</p></>)
    await screen.findByText('end')
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/students/upcoming-siblings'))
    expect(screen.queryByTestId('upcoming-siblings')).toBeNull()
  })

  it('admitting a sibling starts with the family details and names the elder row', async () => {
    useAuthStore.setState({ role: 'admin', user: { role: 'admin' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/students/upcoming-siblings' ? ROWS : [] } }))
    api.post.mockResolvedValue({ data: { data: { id: 9, student_id: 'S-9' } } })
    at(<StudentAdd />, '/admin/students/new?sibling_of=7&sib=0')
    await waitFor(() => expect(screen.getByLabelText('Name')).toHaveValue('Mitu'))
    fireEvent.change(screen.getByLabelText('Gender'), { target: { value: 'female' } })
    fireEvent.change(screen.getByLabelText('Religion'), { target: { value: 'islam' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    expect(sent(api.post.mock.calls[0][1])).toMatchObject({ name: 'Mitu', guardian_phone: '01711000111', father_name: 'Karim', sibling_of: '7', sibling_index: '0' })
  })

  it('a younger sibling row takes a birth date and class', async () => {
    const save = vi.fn()
    useAuthStore.setState({ role: 'admin', user: { role: 'admin' } })
    at(<StudentForm student={{ id: 1, name: 'A', gender: 'male', religion: 'islam', siblings: { elder: [], younger: [{ name: 'Mitu' }] } }} onSubmit={save} />)
    fireEvent.change(screen.getByLabelText('Date of birth', { selector: '[name="younger.0.dob"]' }), { target: { value: '2022-01-01' } })
    fireEvent.change(screen.getByLabelText('Class now'), { target: { value: '5' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(save).toHaveBeenCalled())
    expect(save.mock.calls[0][0].siblings.younger).toEqual([{ name: 'Mitu', dob: '2022-01-01', class: '5' }])
  })
})
