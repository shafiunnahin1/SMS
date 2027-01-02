import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render as draw, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import i18n from '../i18n'
import StudentForm from '../features/students/StudentForm'
import { toFormData } from '../features/students/formData'
import { useInstitutionStore } from '../store/institutionStore'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(() => Promise.resolve({ data: { data: {} } })) }, bindAuthStore: () => {} }))
vi.mock('@tanstack/react-query', async (orig) => ({ ...(await orig()), useQuery: () => ({ data: undefined }) }))

const render = (el) => draw(el, { wrapper: MemoryRouter })
const fill = (label, value) => fireEvent.change(screen.getByLabelText(label), { target: { value } })

// D315 SF.2: the one student form - required name/gender/religion, the guardian phone optional (owner 2026-12-13), the present
// address first with "permanent is the same", nationality Bangladeshi or another box, and `studying_at` only for coaching / batches.
describe('the one student form (D315 SF.2)', () => {
  beforeEach(() => { i18n.changeLanguage('en'); useInstitutionStore.setState({ institution: { institution_type: 'school' } }) })

  it('does not save without name, gender and religion; the phone is not required', async () => {
    const onSubmit = vi.fn()
    render(<StudentForm onSubmit={onSubmit} />)
    expect(screen.getByLabelText('Gender')).toHaveAttribute('aria-required', 'true')
    expect(screen.getByLabelText('Religion')).toHaveAttribute('aria-required', 'true')
    expect(screen.getByLabelText('Guardian phone')).not.toHaveAttribute('aria-required')
    expect(screen.queryByLabelText('Studies at (school/college)')).toBeNull()   // a school: not shown
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    expect(await screen.findAllByText('This box must be filled')).toHaveLength(3)
    expect(onSubmit).not.toHaveBeenCalled()
    fill('Name', 'রহিম'); fill('Gender', 'male'); fill('Religion', 'islam')
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(onSubmit).toHaveBeenCalled())
    const body = onSubmit.mock.calls[0][0]
    expect(body).toMatchObject({ name: 'রহিম', gender: 'male', religion: 'islam', guardian_phone: null, nationality: 'Bangladeshi' })
    expect(body).not.toHaveProperty('studying_at')   // a hidden box is not sent, so nothing stored is lost
  })

  it('copies the present address while "the same" is ticked, and opens a box for another nationality', async () => {
    useInstitutionStore.setState({ institution: { institution_type: 'coaching' } })
    const onSubmit = vi.fn()
    render(<StudentForm onSubmit={onSubmit} student={{ id: 1, name: 'Rahim', gender: 'male', religion: 'islam', nationality: 'Indian' }} />)
    expect(screen.getByLabelText('Studies at (school/college)')).toBeInTheDocument()
    expect(screen.getByLabelText('Country')).toHaveValue('Indian')
    const village = screen.getAllByLabelText('Village')
    expect(village).toHaveLength(2)                                   // present, then permanent
    fireEvent.change(village[0], { target: { value: 'Rampur' } })
    fireEvent.click(screen.getByLabelText('Permanent address is the same as the present address'))
    expect(screen.getAllByLabelText('Village')).toHaveLength(1)
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(onSubmit).toHaveBeenCalled())
    const body = onSubmit.mock.calls[0][0]
    expect(body.present_address).toEqual({ village: 'Rampur' })
    expect(body.permanent_address).toEqual({ village: 'Rampur' })
    expect(body.permanent_same).toBe(true)
    expect(body.nationality).toBe('Indian')
  })

  it('sends an address as key[part] and an edit sends a cleared box empty', () => {
    const fd = toFormData({ present_address: { village: 'Rampur' }, siblings: { elder: [{ name: 'Karim' }] }, phone: null }, 'put', { keepEmpty: true })
    expect(Object.fromEntries(fd.entries())).toEqual({ 'present_address[village]': 'Rampur', 'siblings[elder][0][name]': 'Karim', phone: '', _method: 'PUT' })
  })

  // D318 (1): no class 5 / 8 board boxes; SSC only for a college; a stored old value still shows and goes back unchanged
  it('shows the board boxes by institution type and keeps a stored one', async () => {
    const { unmount } = render(<StudentForm onSubmit={() => {}} />)   // a school
    expect(screen.queryByLabelText(/class 5|class 8|SSC/i)).toBeNull()
    unmount()
    useInstitutionStore.setState({ institution: { institution_type: 'college' } })
    const { unmount: u2 } = render(<StudentForm onSubmit={() => {}} />)
    expect(screen.getByLabelText(/SSC/)).toBeInTheDocument()
    expect(screen.queryByLabelText(/class 5|class 8/i)).toBeNull()
    u2()
    useInstitutionStore.setState({ institution: { institution_type: 'school' } })
    const onSubmit = vi.fn()
    render(<StudentForm onSubmit={onSubmit} student={{ id: 1, name: 'Rahim', gender: 'male', religion: 'islam', board_results: { class5: 'A+' } }} />)
    expect(screen.getByLabelText(/class 5/i)).toHaveValue('A+')
    expect(screen.queryByLabelText(/SSC/)).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(onSubmit).toHaveBeenCalled())
    expect(onSubmit.mock.calls[0][0].board_results).toEqual({ class5: 'A+' })
  })
})
