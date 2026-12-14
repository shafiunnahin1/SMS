import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import StudentAdd from '../pages/admin/students/StudentAdd'
import PromotionTc from '../pages/documents/PromotionTc'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const sent = (body) => (body instanceof FormData ? Object.fromEntries(body.entries()) : body)
const BATCHES = [{ id: 1, name: 'A', program: { name: 'Class 10' } }, { id: 2, name: 'A', program: { name: 'Class 11' } }]
const AMOUNTS = { all: '900.00', male: '900.00', female: '850.00' }
const get = (u, o) => Promise.resolve({ data: u === '/batches/2' ? { data: BATCHES[1], monthly_amounts: AMOUNTS }
  : { data: u === '/batches' ? BATCHES : u === '/students' && o?.params?.batch_id ? [{ id: 11, name: 'Rafi', student_id: 'S-1', gender: 'male' }, { id: 12, name: 'Mim', student_id: 'S-2', gender: 'female' }] : [], meta: {} } })

// D324 FEE.3: "মাসিক বেতন" on the admission and promotion forms starts as the class amount (boys / girls); a changed amount is the
// student's own fee (fee_override), the class amount itself is not sent. Synthetic data only.
describe('own monthly fee at admission and promotion (D324 FEE.3)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: vi.fn() })
    useInstitutionStore.setState({ modules: ['fees', 'students'] })
    useAuthStore.setState({ user: { role: 'admin' } })
    api.get.mockImplementation(get)
  })

  it('admission: the girls amount is filled and a changed amount is sent as the own fee', async () => {
    api.post.mockResolvedValue({ data: { data: { student_id: 'S-9' } } })
    at(<StudentAdd />)
    const unit = await screen.findByRole('combobox', { name: /batch|section|class/i })
    await waitFor(() => expect(unit.querySelector('option[value="2"]')).not.toBeNull())
    fireEvent.change(unit, { target: { value: '2' } })
    fireEvent.change(screen.getByLabelText('Gender'), { target: { value: 'female' } })
    const box = await screen.findByTestId('own-fee')
    expect(screen.getByLabelText('Monthly fee')).toBe(box)   // the label is translated
    await waitFor(() => expect(box).toHaveValue('850.00'))
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Mim' } })
    fireEvent.change(screen.getByLabelText('Religion'), { target: { value: 'islam' } })
    fireEvent.change(box, { target: { value: '700' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    expect(sent(api.post.mock.calls[0][1])).toMatchObject({ batch_id: '2', fee_override: '700' })
  })

  it('admission: the class amount left as it is sends no own fee', async () => {
    api.post.mockResolvedValue({ data: { data: { student_id: 'S-9' } } })
    at(<StudentAdd />)
    const unit = await screen.findByRole('combobox', { name: /batch|section|class/i })
    await waitFor(() => expect(unit.querySelector('option[value="2"]')).not.toBeNull())
    fireEvent.change(unit, { target: { value: '2' } })
    fireEvent.change(screen.getByLabelText('Gender'), { target: { value: 'male' } })
    await waitFor(() => expect(screen.getByTestId('own-fee')).toHaveValue('900.00'))
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Rafi' } })
    fireEvent.change(screen.getByLabelText('Religion'), { target: { value: 'islam' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    expect(sent(api.post.mock.calls[0][1]).fee_override).toBeUndefined()
  })

  it('promotion: each chosen student shows the class amount; only a changed one is sent', async () => {
    api.post.mockResolvedValue({ data: { data: { promoted: 2, skipped: [] } } })
    at(<PromotionTc />)
    const from = await screen.findByLabelText('From batch', { exact: false })
    await waitFor(() => expect(from.querySelector('option[value="1"]')).not.toBeNull())
    fireEvent.change(from, { target: { value: '1' } })
    fireEvent.change(screen.getByLabelText('To batch', { exact: false }), { target: { value: '2' } })
    fireEvent.click(await screen.findByText('Rafi'))
    fireEvent.click(screen.getByText('Mim'))
    await waitFor(() => expect(screen.getAllByTestId('own-fee')).toHaveLength(2))
    const [rafi, mim] = screen.getAllByTestId('own-fee')
    expect(rafi).toHaveValue('900.00'); expect(mim).toHaveValue('850.00')
    fireEvent.change(rafi, { target: { value: '650.50' } })
    fireEvent.click(screen.getByText('Promote 2'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/students/promote', { student_ids: [11, 12], to_batch_id: 2, fee_overrides: { 11: '650.50' } }))
  })
})
