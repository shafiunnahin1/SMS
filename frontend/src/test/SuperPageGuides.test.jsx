import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import PageGuides from '../pages/super/PageGuides'
import { buildNav } from '../nav/menu'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const ROW = { page_key: 'admin/students', title_bn: 'ছাত্রছাত্রী', title_en: 'Students', steps_bn: 'এক', steps_en: 'One', mistakes_bn: 'ভুল', mistakes_en: 'Mistake', version: 3, updated_at: '2026-12-16T10:00:00Z', updated_by: 'Super' }

// D350 GDE.2: the Super Admin's page guides - every institution menu page (written or empty), search, the bn / en edit form
describe('super admin page guides (D350)', () => {
  beforeEach(() => { api.get.mockReset(); api.put.mockReset(); i18n.changeLanguage('en'); api.get.mockResolvedValue({ data: { data: [ROW] } }) })

  it('lists menu pages, written or empty, and filters by search and empty only', async () => {
    at(<PageGuides />)
    const list = await screen.findByTestId('page-guide-list')
    const students = list.querySelector('[data-page="admin/students"]')
    expect(students).toHaveTextContent('Students')
    expect(students).toHaveTextContent('Written')
    expect(students).toHaveTextContent('Version 3')
    expect(list.querySelector('[data-page="teacher/marks"]')).toHaveTextContent('Empty')
    expect(list.querySelector('[data-page="parent/results"]')).toHaveTextContent('Guardian')
    fireEvent.change(screen.getByLabelText('Find a page'), { target: { value: 'teacher/marks' } })
    expect(screen.getByTestId('page-guide-list').querySelectorAll('li').length).toBe(1)
    fireEvent.change(screen.getByLabelText('Find a page'), { target: { value: '' } })
    fireEvent.change(screen.getByLabelText('Empty only'), { target: { value: 'empty' } })
    expect(screen.getByTestId('page-guide-list').querySelector('[data-page="admin/students"]')).toBeNull()
  })

  it('edits bn and en side by side and saves to the platform', async () => {
    api.put.mockResolvedValue({ data: { data: { ...ROW, version: 4 } } })
    at(<PageGuides />)
    const row = (await screen.findByTestId('page-guide-list')).querySelector('[data-page="admin/students"]')
    fireEvent.click(within(row).getByRole('button', { name: 'Edit' }))
    const form = screen.getByTestId('page-guide-form')
    expect(form.querySelector('[name="title_bn"]')).toHaveValue('ছাত্রছাত্রী')
    fireEvent.change(form.querySelector('[name="steps_en"]'), { target: { value: 'One\nTwo' } })
    fireEvent.click(within(form).getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/platform/page-guides/admin/students', expect.objectContaining({ steps_en: 'One\nTwo', title_en: 'Students', mistakes_bn: 'ভুল' })))
    await waitFor(() => expect(screen.queryByTestId('page-guide-form')).toBeNull())
  })

  it('shows the server errors on the form', async () => {
    api.put.mockRejectedValue({ response: { data: { errors: { title_en: ['The title en field is required.'] } } } })
    at(<PageGuides />)
    const row = (await screen.findByTestId('page-guide-list')).querySelector('[data-page="teacher/marks"]')
    fireEvent.click(within(row).getByRole('button', { name: 'Edit' }))
    fireEvent.click(within(screen.getByTestId('page-guide-form')).getByRole('button', { name: 'Save' }))
    expect(await screen.findByText('The title en field is required.')).toBeInTheDocument()
  })

  it('the Super Admin menu has the page', () => {
    const keys = buildNav('super_admin', { release: 'R3' }).flatMap(i => i.children ?? [i]).map(i => i.key)
    expect(keys).toContain('page-guides')
  })
})
