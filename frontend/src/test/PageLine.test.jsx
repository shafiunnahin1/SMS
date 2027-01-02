import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import '../i18n'
import api from '../api/axios'
import PageHeader from '../components/PageHeader'
import { HeaderSlots } from '../features/nav/headerSlots'
import PageTabs from '../features/nav/PageTabs'
import { GuideHost } from '../features/guide/PageGuide'
import PagePrintBar from '../features/print/PagePrintBar'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))

const guide = { key: 'admin/teachers', title: 'Teachers', steps: ['one'], mistakes: [], version: 'v1' }
const shell = (page) => {
  api.get.mockImplementation((url) => Promise.resolve({ data: { data: url === '/guide-dismissals' ? { 'admin/teachers': 'v1' } : guide } }))
  return render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={['/admin/teachers']}>
    <HeaderSlots><div data-print-root><PagePrintBar /><PageTabs tabs={[{ path: '/admin/teachers', label: 'All' }, { path: '/admin/other', label: 'Other' }]} /><GuideHost /><div data-print-area>{page}</div></div></HeaderSlots>
  </MemoryRouter></QueryClientProvider>)
}

// owner 2026-12-29: title, tabs and guide on one line, on every page
describe('the first line of a page', () => {
  afterEach(() => vi.clearAllMocks())

  it('holds the title, the group tabs, the page\'s own tabs, the guide and the print buttons', async () => {
    shell(<><PageHeader title="Teachers" tabs={<p>own tabs</p>} /><table><tbody><tr><td>x</td></tr></tbody></table></>)
    const guideButton = await screen.findByText('নির্দেশিকা')
    const head = within(screen.getByTestId('page-header'))
    expect(head.getByRole('heading', { name: 'Teachers' })).toBeTruthy()
    expect(head.getByText('own tabs')).toBeTruthy()
    expect(head.getByTestId('page-tabs')).toBeTruthy()
    expect(screen.getByTestId('page-header').contains(guideButton)).toBe(true)
    expect(head.getByTestId('page-print-bar')).toBeTruthy()
    expect(screen.getAllByTestId('page-tabs').length).toBe(1)
    fireEvent.click(guideButton)
    expect(await screen.findByTestId('page-guide')).toBeTruthy()
  })

  it('stands above a page without a header', async () => {
    shell(<p>plain page</p>)
    expect(await screen.findByText('নির্দেশিকা')).toBeTruthy()
    expect(screen.getByTestId('page-tabs')).toBeTruthy()
    expect(screen.queryByTestId('page-header')).toBe(null)
  })
})
