import { describe, it, expect, beforeEach, vi } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter, Routes, Route } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import i18n from '../i18n'
import api from '../api/axios'
import PageGuide, { GUIDES, TOPICS, GuideHost } from '../features/guide/PageGuide'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
// D350: the texts come from the server (seeded from this file); the mock answers in the current language like GET /page-guides/{page}
const TEXTS = JSON.parse(readFileSync(resolve(__dirname, '../../../api/database/seeders/data/page-guides.json'), 'utf8'))
const answer = (key, version = '1') => {
  const g = TEXTS[key]; const l = i18n.language === 'en' ? 'en' : 'bn'
  return g ? { page_key: key, title: g[`title_${l}`], steps: g[`steps_${l}`], mistakes: g[`mistakes_${l}`], version } : null
}
let dismissed = {}
let version = '1'
const serve = () => api.get.mockImplementation(u => Promise.resolve({ data: { data: u === '/guide-dismissals' ? dismissed : answer(u.replace('/page-guides/', ''), version) } }))
const at = (path, el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[path]}><Routes>
  <Route path="*" element={el} />
</Routes></MemoryRouter></QueryClientProvider>)

// D317 (G) GDE.1, changed by D350 (5): the guide now opens by itself as a pop-up (the opening step changed; every assert kept) -
// steps, the page before and after (links work in the user's area), common mistakes, bn and en
describe('page guide (D317 GDE.1, D350)', () => {
  beforeEach(() => { i18n.changeLanguage('en'); dismissed = {}; version = '1'; for (const f of ['get', 'put', 'delete']) api[f].mockReset(); serve(); api.put.mockResolvedValue({ data: {} }); api.delete.mockResolvedValue({ data: {} }) })

  it('opens with steps, mistakes and working links to the previous and next page', async () => {
    at('/admin/academic/roll-setup', <PageGuide page="roll_setup" />)
    expect(screen.queryByTestId('page-guide')).toBeNull()
    await screen.findByTestId('page-guide')   // D350: opens by itself
    expect(screen.getByText('Choose the rules for a missed exam and for equal scores.')).toBeInTheDocument()
    expect(screen.getByText('Two students cannot have the same hand roll.')).toBeInTheDocument()
    expect(await screen.findByRole('link', { name: /Before this: Next year/ })).toHaveAttribute('href', '/admin/academic/next-year')
    expect(await screen.findByRole('link', { name: /Next: Year sections/ })).toHaveAttribute('href', '/admin/academic/year-sections')
    fireEvent.click(screen.getByRole('button', { name: 'Hide the guide' }))
    expect(screen.queryByTestId('page-guide')).toBeNull()
  })
  it('links follow the teacher area and show plain text where the page is not there', async () => {
    at('/teacher/roll-setup', <PageGuide page="roll_setup" />)
    expect(await screen.findByRole('link', { name: /Next: Year sections/ })).toHaveAttribute('href', '/teacher/year-sections')
    expect(await screen.findByText(/Before this: Next year/)).toBeInTheDocument()
    expect(screen.queryByRole('link', { name: /Before this/ })).toBeNull()
  })
  it('every guide has its text in bn and en, and every neighbour is a guide', () => {
    for (const [page, g] of Object.entries(GUIDES)) {
      for (const [area, path] of Object.entries(TOPICS[page])) {
        const t = TEXTS[`${area}/${path}`]
        expect(t.title_bn).toBeTruthy(); expect(t.title_en).toBeTruthy()
        expect(t.steps_bn.length).toBeGreaterThan(0); expect(t.steps_en.length).toBe(t.steps_bn.length)
        expect(t.mistakes_bn.length).toBeGreaterThan(0); expect(t.mistakes_en.length).toBe(t.mistakes_bn.length)
      }
      for (const n of [g.prev, g.next].filter(Boolean)) expect(GUIDES[n]).toBeTruthy()
    }
  })
  it('shows in Bangla', async () => {
    i18n.changeLanguage('bn')
    at('/admin/exams', <PageGuide page="exams" />)
    expect(await screen.findByRole('link', { name: /এরপর: নম্বর দেওয়া/ })).toHaveAttribute('href', '/admin/exams')
  })

  // D350 GDE.2: shown by default; the tick keeps it closed on the server; the Guide button opens it once; a new version shows it again
  it('a turned-off guide stays closed, the button opens it once, a new text version opens it again', async () => {
    const first = at('/admin/students', <GuideHost />)
    await screen.findByTestId('page-guide')
    fireEvent.click(screen.getByLabelText('Do not show this page automatically'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/guide-dismissals/admin/students', { text_version: '1' }))
    fireEvent.click(screen.getByRole('button', { name: 'Hide the guide' }))
    first.unmount()

    dismissed = { 'admin/students': '1' }
    const second = at('/admin/students', <GuideHost />)
    await screen.findByRole('button', { name: 'Guide' })
    await waitFor(() => expect(api.get).toHaveBeenCalledWith('/guide-dismissals'))
    expect(screen.queryByTestId('page-guide')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Guide' }))
    expect(screen.getByLabelText('Do not show this page automatically')).toBeChecked()
    fireEvent.click(screen.getByLabelText('Do not show this page automatically'))   // untick: automatic again
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/guide-dismissals/admin/students'))
    second.unmount()

    version = '2'
    at('/admin/students', <GuideHost />)
    expect(await screen.findByTestId('page-guide')).toHaveTextContent('Students')
  })
  it('a page without a text and a page outside the menu show nothing', async () => {
    at('/admin/students/7', <><GuideHost /><p>page</p></>)
    await screen.findByText('page')
    expect(api.get).not.toHaveBeenCalled()
    at('/admin/settings/sms', <><GuideHost /><p>empty</p></>)
    await waitFor(() => expect(api.get).toHaveBeenCalled())
    expect(screen.queryByRole('button', { name: 'Guide' })).toBeNull()
  })
})
