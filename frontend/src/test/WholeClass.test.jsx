import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useInstitutionStore } from '../store/institutionStore'
import BatchForm from '../features/academic/BatchForm'
import YearSections from '../pages/academic/YearSections'
import { sectionPlan } from '../features/academic/sectionPlan'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))

const A = { id: 11, name: 'A', students: 1, own_rolls: false, teacher: 'Karim' }
const B = { id: 12, name: 'B', students: 1, own_rolls: true, teacher: null }
const M = [[1, 1, 11, 1, 'male', 50], [2, 2, 12, 1, null, 90], [3, 3, null, 3, null, 70]]
const INFO = { rolls_set: true, students: 3, unassigned: 1, group_rolls: false, sections: [A, B],
  members: M.map(([student_id, roll_no, batch_id, section_roll, gender, score]) => ({ student_id, roll_no, batch_id, section_roll, gender, score })) }
const PLACES = [...M, [4, 4, null]].map(([id, roll_no, batch]) => ({ id: id + 100, student: { id, name: `Student ${id}`, student_id: `S-${id}` }, roll_no, batch: batch ? { id: batch } : null, group: null }))

// D399 YR.2: every student of every section in one list; sections made from it
describe('the whole class and its sections (D399)', () => {
  beforeEach(() => { api.get.mockReset(); api.post.mockReset(); i18n.changeLanguage('en'); useUiStore.setState({ confirmModal: null }) })
  const show = async (info = INFO) => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? [{ id: 8, name: '2100', start_date: '2100-01-01', end_date: '2100-12-31', is_current: false }, { id: 9, name: '2099', start_date: '2099-01-01', end_date: '2099-12-31', is_current: true }]
      : u === '/programs' ? [{ id: 7, name: 'Seven', has_groups: false }] : u.endsWith('/sections') ? info : PLACES } }))
    api.post.mockImplementation((u) => Promise.resolve({ data: { data: u.endsWith('/sections') ? { ...info, sections: [...info.sections, { id: 13, name: 'C' }] } : {} } }))
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><YearSections /></MemoryRouter></QueryClientProvider>)
    await screen.findByRole('option', { name: 'Seven' })
    fireEvent.change(screen.getAllByRole('combobox')[1], { target: { value: '7' } })
    return within(await screen.findByTestId('whole-class'))
  }

  it('lists everybody of the running year by main roll, with the section and a section roll that differs', async () => {
    const list = await show()
    expect(api.get).toHaveBeenCalledWith('/academic/years/9/sections', expect.anything())
    expect(list.getAllByRole('row').slice(1).map(r => r.textContent)).toEqual(['1Student 1BoyA', '2Student 2BSection roll: 1', '3Student 3No section'])   // 4 has left the class
    expect(screen.getByText('no class teacher yet')).toBeInTheDocument()
    fireEvent.change(screen.getByLabelText('Show'), { target: { value: 'none' } })
    expect(list.getAllByRole('checkbox')).toHaveLength(1)
  })

  it('makes a new section from the picked students, takes one out and changes the section rolls', async () => {
    await show()
    fireEvent.click(screen.getByRole('button', { name: 'Odd roll numbers' }))
    fireEvent.change(screen.getByLabelText('To section'), { target: { value: 'new' } })
    fireEvent.change(screen.getByLabelText('Name of the new section'), { target: { value: 'C' } })
    fireEvent.click(screen.getByRole('button', { name: 'Move 2' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/sections/transfer', { student_ids: [1, 3], batch_id: 13 }))
    expect(api.post).toHaveBeenCalledWith('/academic/years/9/sections', { program_id: 7, group_id: undefined, names: ['C'] })
    fireEvent.click(await screen.findByRole('checkbox', { name: 'Student 2' }))
    fireEvent.change(screen.getByLabelText('To section'), { target: { value: 'none' } })
    fireEvent.click(screen.getByRole('button', { name: 'Move 1' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/sections/transfer', { student_ids: [2], batch_id: null }))
    await waitFor(() => expect(screen.getByLabelText('Rolls of section B')).not.toBeDisabled())
    fireEvent.change(screen.getByLabelText('Rolls of section B'), { target: { value: 'main' } })
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/sections/rolls', { batch_id: 12, own: false }))
  })

  it('shows a division by result first and asks before it changes a section', async () => {
    const list = await show()
    fireEvent.change(screen.getByLabelText('How to divide'), { target: { value: 'merit' } })
    expect(list.getAllByRole('row').slice(1).map(r => r.textContent)).toEqual(['1Student 1Boy · 50%A → B', '2Student 290%B → ASection roll: 1', '3Student 370%No section → A'])
    fireEvent.click(screen.getByRole('button', { name: 'Divide' }))
    expect(api.post).not.toHaveBeenCalled()
    await useUiStore.getState().confirmModal.onConfirm()
    expect(api.post).toHaveBeenCalledWith('/academic/years/9/sections/divide', { program_id: 7, group_id: undefined, method: 'merit', parts: [{ batch_id: 11, count: 2 }, { batch_id: 12, count: 1 }] })
  })

  it('fills boy or girl for those who miss it', async () => {
    await show()
    fireEvent.click(screen.getByRole('button', { name: 'Set boy / girl' }))
    fireEvent.click(await screen.findByRole('button', { name: 'Student 2: Girl' }))
    fireEvent.click(screen.getByRole('button', { name: 'All the rest are boys' }))
    fireEvent.click(screen.getByRole('button', { name: 'Save 2' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/academic/years/9/sections/genders', { male: [3], female: [2] }))
  })

  it('a new section of a class with students is made from the whole class; an empty class keeps the form', async () => {
    useInstitutionStore.setState({ modules: [], roles: [], settings: {} })
    api.get.mockImplementation((u, o) => Promise.resolve({ data: { data: u === '/programs' ? [{ id: 7, name: 'Seven' }, { id: 8, name: 'Eight' }] : u === '/academic/years' ? [{ id: 9, name: '2099' }]
      : u === '/batches' && o?.params?.program_id === '7' ? [{ id: 1, students_count: 3 }] : [] } }))
    const open = vi.fn()
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><BatchForm yearId="9" onWhole={open} onDone={() => {}} onCancel={() => {}} /></MemoryRouter></QueryClientProvider>)
    await screen.findByRole('option', { name: 'Eight' }); await screen.findByRole('option', { name: '2099' })
    fireEvent.change(document.querySelector('[name=academic_year_id]'), { target: { value: '9' } })
    fireEvent.change(document.querySelector('[name=program_id]'), { target: { value: '8' } })
    expect(screen.getByRole('button', { name: 'Save' })).toBeInTheDocument()
    fireEvent.change(document.querySelector('[name=program_id]'), { target: { value: '7' } })
    fireEvent.click(await screen.findByRole('button', { name: 'Open the whole class' }))
    expect(open).toHaveBeenCalledWith('7', '9')
    expect(screen.queryByRole('button', { name: 'Save' })).toBeNull()
  })

  it('spreads the levels equally', () => {
    const rows = [[1, 50], [2, 60], [3, 90], [4, 80], [5, 70], [6, null]].map(([id, score]) => ({ id, roll: id, score }))
    expect(sectionPlan('balanced', {}, [{ id: 'a' }, { id: 'b' }], rows)).toEqual({ 3: 'a', 4: 'b', 5: 'b', 2: 'a', 1: 'a', 6: 'b' })
  })
})
