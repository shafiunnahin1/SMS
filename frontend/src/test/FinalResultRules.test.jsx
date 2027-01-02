import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import ResultSheets from '../pages/exams/ResultSheets'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const sheet = { id: 7, name: 'Annual', version: 1, status: 'draft', program_id: 1, program: 'Class 10', rule: { components: [{ exam_group_id: 21, weight: 100 }], absent_policy: 'zero', missing_subject_policy: 'error', pass_rule: 'every_subject', pass_percent: 33 } }
const routes = (sheets) => (url) => Promise.resolve({ data: { data: {
  '/programs': [{ id: 1, name: 'Class 10' }, { id: 2, name: 'Class 9' }],
  '/exams': [],
  '/exam-groups': [{ id: 21, name: 'Half yearly', kind: 'main', programs: [{ id: 1 }] }, { id: 22, name: 'Annual', kind: 'main', programs: [{ id: 1 }] }, { id: 23, name: 'Class test 1', kind: 'continuous', programs: [{ id: 1 }] }],
  '/result-sheets': sheets,
}[url] ?? [] } })

// D343 FRR.1: parts by exam group and continuous groups, max failed subjects, the tie rule, and copying a sheet to another class
describe('final result rules (D343 FRR.1)', () => {
  beforeEach(() => { for (const f of ['get', 'post', 'put', 'delete']) api[f].mockReset(); i18n.changeLanguage('en') })

  it('saves exam-group parts, a continuous part of weight 0, max failed subjects and the tie rule', async () => {
    api.get.mockImplementation(routes([]))
    api.post.mockResolvedValue({ data: { data: {} } })
    at(<ResultSheets />)
    fireEvent.click(await screen.findByText('New result sheet'))
    await screen.findByRole('option', { name: 'Class 10' })
    fireEvent.change(screen.getAllByRole('combobox')[0], { target: { value: '1' } })
    fireEvent.change(screen.getByLabelText('Sheet name'), { target: { value: 'Annual' } })
    fireEvent.click(screen.getByText('Add exam group'))
    fireEvent.click(screen.getByText('Add exam group'))
    fireEvent.click(screen.getByText('Add continuous assessment'))
    fireEvent.click(screen.getAllByLabelText('Delete')[0])                      // drop the blank exam part
    const groupSelects = screen.getAllByLabelText('Exam group')
    fireEvent.change(groupSelects[0], { target: { value: '21' } })
    fireEvent.change(groupSelects[1], { target: { value: '22' } })
    const weights = screen.getAllByLabelText('Weight (%)')
    fireEvent.change(weights[0], { target: { value: '40' } })
    fireEvent.change(weights[1], { target: { value: '60' } })
    expect(screen.getByRole('option', { name: 'Class test 1' })).toBeInTheDocument()
    expect(screen.queryAllByRole('option', { name: 'Half yearly' })).toHaveLength(2)   // main groups only in the group selects
    fireEvent.change(screen.getByLabelText('Pass even with this many failed subjects'), { target: { value: '1' } })
    fireEvent.change(screen.getByLabelText('On equal marks'), { target: { value: 'last_main_then_roll' } })
    fireEvent.click(screen.getByText('Save'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/result-sheets', expect.objectContaining({
      rule: expect.objectContaining({ components: [{ exam_group_id: 21, weight: 40 }, { exam_group_id: 22, weight: 60 }, { groups: [], weight: 0 }], max_fail_subjects: 1, tie_rule: 'last_main_then_roll' }) })))
  })

  it('copies a sheet to another class', async () => {
    api.get.mockImplementation(routes([sheet]))
    api.post.mockResolvedValue({ data: { data: {} } })
    at(<ResultSheets />)
    fireEvent.click(await screen.findByText('Copy to another class'))
    const box = await screen.findByTestId('sheet-copy')
    fireEvent.change(screen.getByLabelText('Copy to'), { target: { value: '2' } })
    expect(box).not.toHaveTextContent('Class 10')
    fireEvent.click(screen.getAllByText('Copy to another class')[1])
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/result-sheets/7/copy', { program_id: 2 }))
  })
})
