import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import ThemePresets from '../pages/super/ThemePresets'
import { onColor } from '../theme/onColor'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const tokens = { font_family: 'inter', radius: 'md', density: 'comfortable', card_style: 'bordered', sidebar_style: 'light', table_style: 'plain', login_template: 'centered', dashboard_variant: 'cards' }
const preset = (over) => ({ id: 1, key: 'classic-blue', name: 'Classic Blue', description: null, layout_key: 'sidebar-classic', ui_pack: 'classic', primary_color: '#185FA5', secondary_color: '#0F6E56', accent_color: '#E67E22',
  theme_mode: 'light', allowed_types: null, is_premium: false, is_active: true, sort_order: 1, tokens, institutions_count: 2, ...over })
const both = ['sidebar-classic', 'sidebar-mini', 'topnav', 'mobile-compact']
const meta = { layouts: both, types: ['school', 'coaching'], default_tokens: tokens,
  packs: [{ key: 'classic', label: { bn: 'ক্লাসিক', en: 'Classic' }, layouts: both }, { key: 'mobile', label: { bn: 'মোবাইল', en: 'Mobile' }, layouts: ['mobile-compact'] }],
  tokens: { font_family: ['inter'], radius: ['md', 'lg'], density: ['comfortable'], card_style: ['bordered', 'shadow'], sidebar_style: ['light', 'dark'], table_style: ['plain'], login_template: ['centered'], dashboard_variant: ['cards'] } }

// D260 SAP.2
describe('Super Admin theme presets (D260 SAP.2)', () => {
  beforeEach(() => {
    Object.values(api).forEach(f => f.mockReset())
    i18n.changeLanguage('en')
    api.get.mockResolvedValue({ data: { data: [preset(), preset({ id: 2, key: 'mint', name: 'Mint', ui_pack: 'fresh', institutions_count: 0, is_active: false, is_premium: true, allowed_types: ['coaching'] })], meta } })
    render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><ThemePresets /></MemoryRouter></QueryClientProvider>)
  })
  const cards = async () => { await screen.findByText('Classic Blue'); return within(screen.getByRole('list')).getAllByRole('listitem') }

  it('shows each preset with its use; only an unused one can be deleted', async () => {
    const [blue, mint] = await cards()
    expect(blue).toHaveTextContent('Used by 2 institutions'); expect(blue).toHaveTextContent('Every type of institution')
    expect(within(blue).queryByRole('button', { name: 'Delete' })).toBeNull()
    expect(mint).toHaveTextContent('Off'); expect(mint).toHaveTextContent('Premium')
    fireEvent.click(within(mint).getByRole('button', { name: 'Delete' }))
    api.delete.mockResolvedValue({ data: {} })
    await useUiStore.getState().confirmModal.onConfirm()
    expect(api.delete).toHaveBeenCalledWith('/super/theme-presets/2')
  })

  it('edits a preset: warns who is affected, keeps what the form does not show, never sends the key', async () => {
    const [blue] = await cards()
    fireEvent.click(within(blue).getByRole('button', { name: 'Edit' }))
    const form = screen.getByTestId('preset-form')
    expect(within(form).getByRole('note')).toHaveTextContent('2 institutions use this')
    expect(within(form).getByLabelText('Key name')).toBeDisabled()
    fireEvent.change(within(form).getByLabelText('Menu style'), { target: { value: 'topnav' } })
    expect(within(form).getByTestId('theme-preview')).toHaveAttribute('data-menu', 'topnav')
    fireEvent.change(within(form).getByLabelText('Rounded corners'), { target: { value: 'lg' } })
    api.put.mockResolvedValue({ data: {} })
    fireEvent.submit(form)
    await waitFor(() => expect(api.put).toHaveBeenCalled())
    const [url, body] = api.put.mock.calls[0]
    expect(url).toBe('/super/theme-presets/1')
    expect(body).toMatchObject({ layout_key: 'topnav', ui_pack: 'classic', tokens: { ...tokens, radius: 'lg' }, sort_order: 1 })
    expect(body).not.toHaveProperty('key'); expect(body).not.toHaveProperty('institutions_count')
    await waitFor(() => expect(screen.queryByTestId('preset-form')).toBeNull())
  })

  it('adds a preset and shows the server errors at the fields', async () => {
    await cards()
    fireEvent.click(screen.getByRole('button', { name: 'New preset' }))
    const form = screen.getByTestId('preset-form')
    const packs = () => within(within(form).getByLabelText('Page structure')).getAllByRole('option').map(o => o.textContent)
    expect(packs()).toEqual(['Classic'])
    fireEvent.change(within(form).getByLabelText('Menu style'), { target: { value: 'mobile-compact' } })
    expect(packs()).toEqual(['Classic', 'Mobile'])
    fireEvent.change(within(form).getByLabelText('Page structure'), { target: { value: 'mobile' } })
    fireEvent.change(within(form).getByLabelText('Menu style'), { target: { value: 'topnav' } })
    expect(within(form).getByLabelText('Page structure')).toHaveValue('classic')          // a pack that does not fit is not kept
    fireEvent.change(within(form).getByLabelText('Key name'), { target: { value: 'mint' } })
    api.post.mockRejectedValue({ response: { data: { errors: { key: ['Already taken'] } } } })
    fireEvent.submit(form)
    expect(await within(form).findByText('Already taken')).toBeInTheDocument()
    expect(api.post.mock.calls[0][1]).toMatchObject({ key: 'mint', layout_key: 'topnav' })
  })

  it('a pack that is not built yet stays on the preset that has it', async () => {
    const [, mint] = await cards()
    fireEvent.click(within(mint).getByRole('button', { name: 'Edit' }))
    expect(screen.getByLabelText('Page structure')).toHaveValue('fresh')
  })

  it('picks a readable text colour as the server does', () => {
    expect([onColor('#185FA5'), onColor('#FBE98A'), onColor('bad')]).toEqual(['#FFFFFF', '#111827', '#FFFFFF'])
  })
})
