import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within, act } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useInstitutionStore } from '../store/institutionStore'
import Appearance from '../pages/admin/settings/Appearance'
import { tooLight } from '../theme/palettes'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const tokens = { font_family: 'inter', radius: 'md', density: 'comfortable', card_style: 'bordered', sidebar_style: 'light', table_style: 'plain', login_template: 'centered', dashboard_variant: 'cards' }
const look = { layout_key: 'mobile-compact', ui_pack: 'mobile', primary_color: '#7C3AED', secondary_color: '#4C1D95', accent_color: '#F97316', theme_mode: 'light', tokens }
const layouts = ['sidebar-classic', 'sidebar-mini', 'topnav', 'mobile-compact']
const answer = (theme, overrides) => ({ data: { data: { theme: { preset_key: 'tutor', ...look, ...theme }, overrides: { layout_key: null, ui_pack: null, tokens: {}, ...overrides }, layouts,
  presets: [{ key: 'tutor', name: 'Tutor', is_premium: false, ...look }, { key: 'royal', name: 'Royal', is_premium: true, ...look }],
  available_packs: [{ key: 'classic', label: { bn: 'ক্লাসিক', en: 'Classic' }, layouts }, { key: 'mobile', label: { bn: 'মোবাইল', en: 'Mobile' }, layouts: ['mobile-compact'] }],
  token_values: { radius: ['md', 'xl'], density: ['comfortable'], card_style: ['bordered'], sidebar_style: ['light'], table_style: ['plain'], login_template: ['centered'] } } } })

// D374 THM.1
describe('theme and look (D374 THM.1)', () => {
  const load = vi.fn()
  const open = async (...a) => {
    api.get.mockResolvedValue(answer(...a))
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><Appearance /></MemoryRouter></QueryClientProvider>)
    return within(await screen.findByTestId('look-form'))
  }
  beforeEach(async () => { Object.values(api).forEach(f => f.mockReset()); load.mockReset(); await i18n.changeLanguage('en'); useInstitutionStore.setState({ loadBootstrap: load }) })

  it('shows the change in the sample first, then saves only what changed; the pack goes with the menu style', async () => {
    const form = await open()
    expect(form.getByRole('button', { name: 'Save' })).toBeDisabled()
    expect(form.queryByRole('button', { name: 'Back to the preset' })).toBeNull()
    fireEvent.change(form.getByLabelText('Menu style'), { target: { value: 'topnav' } })
    fireEvent.change(form.getByLabelText('Rounded corners'), { target: { value: 'xl' } })
    fireEvent.click(form.getByRole('button', { name: 'Navy' }))
    expect(form.getByTestId('theme-preview')).toHaveAttribute('data-menu', 'topnav')
    api.put.mockResolvedValue({ data: {} })
    fireEvent.submit(screen.getByTestId('look-form'))
    await waitFor(() => expect(load).toHaveBeenCalled())
    expect(api.put.mock.calls).toEqual([
      ['/admin/theme', { primary_color: '#1E3A8A', secondary_color: '#0F172A', accent_color: '#DC2626' }],
      ['/admin/theme/layout', { layout_key: 'topnav', ui_pack: 'classic' }],
      ['/admin/theme/tokens', { tokens: { radius: 'xl' } }],
    ])
  })

  it('shows a refused value at its field and keeps what was typed', async () => {
    const form = await open()
    fireEvent.change(form.getByRole('textbox', { name: 'Main colour' }), { target: { value: '#12' } })
    api.put.mockRejectedValue({ response: { data: { errors: { primary_color: ['Not a colour'] } } } })
    fireEvent.submit(screen.getByTestId('look-form'))
    expect(await form.findByText('Not a colour')).toBeInTheDocument()
    expect(form.getByRole('textbox', { name: 'Main colour' })).toHaveValue('#12')
    expect(load).not.toHaveBeenCalled()
  })

  it('goes back to the preset, and takes another one, after a confirmation', async () => {
    const form = await open({ primary_color: '#0F766E' })
    api.post.mockResolvedValue({ data: {} })
    fireEvent.click(form.getByRole('button', { name: 'Back to the preset' }))
    expect(api.post).not.toHaveBeenCalled()
    await act(() => useUiStore.getState().confirmModal.onConfirm())
    expect(api.post).toHaveBeenLastCalledWith('/admin/theme/preset', { preset_key: 'tutor' })
    const royal = within(document.querySelector('[data-preset=royal]'))
    expect(royal.getByText('Premium')).toBeInTheDocument()
    expect(within(document.querySelector('[data-preset=tutor]')).getByText('In use now')).toBeInTheDocument()
    fireEvent.click(royal.getByRole('button', { name: 'Use this' }))
    await act(() => useUiStore.getState().confirmModal.onConfirm())
    expect(api.post).toHaveBeenLastCalledWith('/admin/theme/preset', { preset_key: 'royal' })
  })

  it('warns about a main colour that is too light', async () => {
    expect([tooLight('#FDE68A'), tooLight('#185FA5'), tooLight('#1')]).toEqual([true, false, false])
    const form = await open({ primary_color: '#FDE68A' })
    expect(form.getByRole('note')).toHaveTextContent('very light')
  })
})
