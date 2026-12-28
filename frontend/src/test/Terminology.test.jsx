import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { I18nProvider } from '../ui/I18nProvider'
import { useInstitutionStore } from '../store/institutionStore'
import Terminology from '../pages/admin/settings/Terminology'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const defaults = { program: { bn: 'স্তর', en: 'Level', ar: 'الصف' }, batch: { bn: 'দল', en: 'Group', ar: 'الشعبة' } }
const answer = (overrides) => ({ defaults, overrides, effective: defaults })

// D374 TERM.1
describe('terminology settings (D374 TERM.1)', () => {
  const load = vi.fn()
  beforeEach(async () => {
    Object.values(api).forEach(f => f.mockReset()); load.mockReset()
    await i18n.changeLanguage('en')
    useInstitutionStore.setState({ locales: { default: 'en', enabled: ['bn', 'en'] }, loadBootstrap: load })
    api.get.mockResolvedValue({ data: { data: answer({ program: { bn: 'জামাত', ar: 'جماعة' } }) } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><I18nProvider><Terminology /></I18nProvider></MemoryRouter></QueryClientProvider>)
  })
  const field = (key, l) => document.querySelector(`input[name="${key}.${l}"]`)

  it('shows own words, the default beside them, and only the languages in use', async () => {
    await screen.findByTestId('terms-form')
    expect(field('program', 'bn')).toHaveValue('জামাত'); expect(field('program', 'en')).toHaveValue('')
    expect(document.querySelector('[data-term=batch]')).toHaveTextContent('Default: Group')
    expect(field('program', 'ar')).toBeNull()
  })

  it('saves, keeps the language that is not shown, and reads the words of every page again', async () => {
    const form = await screen.findByTestId('terms-form')
    fireEvent.change(field('batch', 'en'), { target: { value: 'Team' } })
    api.put.mockResolvedValue({ data: { data: answer({ batch: { en: 'Team' } }) } })
    fireEvent.submit(form)
    await waitFor(() => expect(load).toHaveBeenCalled())
    expect(api.put).toHaveBeenCalledWith('/admin/settings/terminology', { terminology: { program: { bn: 'জামাত', ar: 'جماعة' }, batch: { en: 'Team' } } })
    expect(field('batch', 'en')).toHaveValue('Team'); expect(field('program', 'bn')).toHaveValue('')
  })

  it('clears to the defaults, and shows a refused word at its field', async () => {
    const form = await screen.findByTestId('terms-form')
    fireEvent.click(within(form).getByRole('button', { name: 'Back to all defaults' }))
    expect(field('program', 'bn')).toHaveValue('')
    api.put.mockRejectedValue({ response: { data: { errors: { 'terminology.program.bn': ['Too long'] } } } })
    fireEvent.submit(form)
    expect(await within(form).findByText('Too long')).toBeInTheDocument()
    expect(load).not.toHaveBeenCalled()
  })
})
