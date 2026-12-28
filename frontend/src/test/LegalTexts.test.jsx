import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { readFileSync } from 'node:fs'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useInstitutionStore } from '../store/institutionStore'
import LegalTextsCard from '../features/legal/LegalTextsCard'
import LegalPage from '../pages/legal/LegalPage'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../ui/I18nProvider', () => ({ useLocale: () => ({ locale: 'bn', enabled: ['bn', 'en'], setLocale: () => {} }) }))
const at = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const empty = { bn: null, en: null, published_at: null, published_by: null, changed: false }

// D379 LGL.1: the texts are written in the general settings, published, and read by the public pages. Synthetic data.
describe('privacy policy and terms (D379)', () => {
  beforeEach(() => {
    vi.clearAllMocks(); i18n.changeLanguage('bn')
    useInstitutionStore.setState({ institution: { id: 5, name: 'নমুনা স্কুল', phone: '01700000001', email: null } })
    vi.stubGlobal('fetch', vi.fn(async (u) => ({ ok: true, headers: new Headers({ 'content-type': 'text/markdown' }), text: async () => readFileSync(`public${u}`, 'utf8') })))
  })
  afterEach(() => vi.unstubAllGlobals())

  it('starts with the platform text; save keeps a draft, publish sends both languages', async () => {
    api.get.mockResolvedValue({ data: { data: { privacy: { ...empty }, terms: { ...empty } } } })
    api.put.mockResolvedValue({}); api.post.mockResolvedValue({})
    at(<LegalTextsCard />)
    const box = within(await screen.findByTestId('legal-edit-privacy'))
    const bn = box.getByLabelText('বাংলা লেখা')
    expect(bn.value).toMatch(/^# গোপনীয়তা নীতি/)
    expect(bn.value).not.toContain('<!--')
    fireEvent.change(bn, { target: { value: '# আমাদের নীতি' } })
    fireEvent.change(box.getByLabelText('ইংরেজি লেখা'), { target: { value: ' ' } })
    fireEvent.click(box.getByText('খসড়া রাখুন'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/admin/settings/legal/privacy', { bn: '# আমাদের নীতি', en: null }))
    expect(api.post).not.toHaveBeenCalled()
    await waitFor(() => expect(box.getByText('প্রকাশ করুন')).toBeEnabled())
    fireEvent.click(box.getByText('প্রকাশ করুন'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admin/settings/legal/privacy/publish', { bn: '# আমাদের নীতি', en: null }))
  })

  it('a written text is shown as it was left, an empty English one included, and the preview fills in the name', async () => {
    api.get.mockResolvedValue({ data: { data: { privacy: { ...empty, bn: '# {{institution_name}} নীতি', published_at: '2026-12-28T04:00:00Z', published_by: 'অ্যাডমিন', changed: true }, terms: { ...empty } } } })
    at(<LegalTextsCard />)
    const box = within(await screen.findByTestId('legal-edit-privacy'))
    expect(box.getByLabelText('ইংরেজি লেখা')).toHaveValue('')
    expect(box.getByText(/শেষ প্রকাশ/)).toHaveTextContent('অ্যাডমিন')
    fireEvent.click(box.getByText('কেমন দেখাবে'))
    expect(box.getByText('নমুনা স্কুল নীতি')).toBeInTheDocument()
  })

  it('the page shows the published text without the draft note and never as HTML', async () => {
    api.get.mockResolvedValue({ data: { data: { text: '# নীতি\n{{institution_name}} <b>x</b> {{contact}}', locale: 'bn', published_at: '2026-12-28T04:00:00Z' } } })
    at(<LegalPage doc="privacy" />)
    expect(await screen.findByText('নমুনা স্কুল <b>x</b> 01700000001')).toBeInTheDocument()
    expect(screen.queryByTestId('legal-draft')).toBeNull()
    expect(screen.getByTestId('legal-date')).toBeInTheDocument()
  })

  it('before the first publish: the platform text with the draft note, naming SN-LMS, nothing meant for developers', async () => {
    api.get.mockResolvedValue({ data: { data: null } })
    at(<LegalPage doc="terms" />)
    expect(await screen.findByTestId('legal-draft')).toBeInTheDocument()
    expect(screen.getByTestId('legal-terms')).toHaveTextContent('SN-LMS')
    for (const f of ['privacy.bn', 'privacy.en', 'terms.bn', 'terms.en']) expect(readFileSync(`public/legal/${f}.md`, 'utf8')).not.toMatch(/docs\/|আইনজীবী|lawyer|§/)
  })
})
