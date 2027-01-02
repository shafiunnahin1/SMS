import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import YearEnd from '../pages/academic/YearEnd'
import { buildNav } from '../nav/menu'
import { panelNav, allowedPath } from '../features/admin-panel/adminPanel'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn() }, bindAuthStore: () => {} }))

const YEARS = [{ id: 1, name: '2026', is_current: true, end_date: '2099-12-31' }, { id: 2, name: '2027', is_current: false, end_date: '2099-12-31' }]
const SUM = { academic_year: { id: 2, name: '2027' }, current_year: { id: 1, name: '2026' }, rows: [
  { program: { id: 6, name: 'Six' }, marks: { done: 1, total: 2 }, result: { done: 0, total: 1, sheets: 0 }, promotion: { done: 2, total: 3 },
    rolls: { done: 0, total: 2 }, sections: { done: 0, total: 2 }, fee: { done: 2, total: 2 } }] }

function mount(path = '/admin/academic/year-end') {
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[path]}><YearEnd /></MemoryRouter></QueryClientProvider>)
}

// D348 YE.3: one year-end page - a summary row per class, step cards with Open links, warnings only; one menu item
describe('year-end page (D348)', () => {
  beforeEach(() => {
    api.get.mockReset()
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: { role: 'admin' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? YEARS : u.endsWith('/year-end') ? SUM : [] } }))
  })

  it('shows the summary and the steps of a class with warnings and links', async () => {
    mount()
    const table = await screen.findByTestId('year-end-table')
    expect(within(table).getByText('1/2')).toBeInTheDocument()
    expect(api.get).toHaveBeenCalledWith('/academic/years/2/year-end')
    fireEvent.click(screen.getByTestId('year-end-class-6'))
    const cards = screen.getByTestId('year-end-steps')
    expect(within(cards).getAllByTestId('year-end-warning').length).toBeGreaterThan(0)
    expect(screen.getByTestId('year-end-open-rolls')).toHaveAttribute('href', '/admin/academic/roll-setup')
    expect(screen.getByTestId('year-end-open-marks')).toHaveAttribute('href', '/admin/exams')
    // owner 2026-12-16: the steps open in a pop-up named after the class, and close again
    expect(within(screen.getByRole('dialog')).getByText('Six: steps')).toBeInTheDocument()
    fireEvent.click(within(screen.getByRole('dialog')).getByRole('button', { name: 'Close' }))
    expect(screen.queryByRole('dialog')).toBeNull()
  })

  it('the admin creates the next year here when none exists (D349, moved from the sections page)', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? [YEARS[0]] : [] } }))
    mount()
    expect(await screen.findByRole('button', { name: /Create next academic year/ })).toBeInTheDocument()
  })

  it('shows the SSC session of a class (D349)', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/academic/years' ? YEARS : u.endsWith('/year-end')
      ? { ...SUM, rows: [{ ...SUM.rows[0], program: { id: 6, name: 'Six', board_stage: 'ssc_first' }, sessions: ['2026-27'] }] } : [] } }))
    mount()
    expect(await screen.findByTestId('year-end-session-6')).toHaveTextContent('SSC 2026-27')
  })

  it('teachers get their own step pages', async () => {
    mount('/teacher/year-end')
    fireEvent.click(await screen.findByTestId('year-end-class-6'))
    expect(screen.getByTestId('year-end-open-sections')).toHaveAttribute('href', '/teacher/year-sections')
  })

  it('the menu has one year-end item; the three old items are hidden but their grants open the year-end page', () => {
    const keys = (nav) => nav.flatMap(i => i.children ?? [i]).map(i => i.key)
    const admin = keys(buildNav('admin', { institutionType: 'school', release: 'R3' }))
    expect(admin).toContain('year-end')
    for (const k of ['next-year', 'roll-setup']) expect(admin).not.toContain(k)
    expect(admin).toContain('year-sections')   // D399 YR.2: the whole class is always in the menu
    expect(keys(buildNav('teacher', { institutionType: 'school', release: 'R3' }))).toContain('year-end')
    expect(allowedPath(['roll-setup'], '/admin/academic/year-end')).toBe(true)
    expect(allowedPath(['roll-setup'], '/admin/academic/roll-setup')).toBe(true)
    expect(keys(panelNav(buildNav('admin', { institutionType: 'school', release: 'R3' }), ['roll-setup']))).toEqual(['year-end'])
  })
})
