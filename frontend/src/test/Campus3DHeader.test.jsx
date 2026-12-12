import { describe, it, expect, vi } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import { I18nProvider } from '../ui/I18nProvider'
import Campus3D from '../features/landing/Campus3D'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(() => Promise.resolve({ data: { data: {} } })) }, bindAuthStore: () => {} }))
vi.mock('three', () => { throw new Error('no WebGL in tests') })

// owner (2026-12-11, phone screenshot): on phones the 3D campus's top-bar buttons show only an icon (their name stays the
// accessible label), and the "next destination" label sits below the bar instead of over it.
describe('3D campus top bar', () => {
  it('names every button for screen readers and hides the words on phones only', () => {
    i18n.changeLanguage('en')
    render(<QueryClientProvider client={new QueryClient()}><I18nProvider><MemoryRouter>
      <Campus3D data={{ signup_open: true, modules: [], types: [], features: [], free: {} }} onPlain={() => {}} />
    </MemoryRouter></I18nProvider></QueryClientProvider>)
    const bar = screen.getByTestId('campus-3d').querySelector('header')
    for (const name of [i18n.t('lnd3d.normal_view'), i18n.t('central.login'), i18n.t('lnd.register')]) {
      const el = [...bar.querySelectorAll('a, button')].find(e => e.getAttribute('aria-label') === name)
      expect(el, name).toBeTruthy()
      expect(el.querySelector('svg')).toHaveClass('sm:hidden')
      expect(el.querySelector('span')).toHaveClass('hidden', 'sm:inline')
      expect(el.querySelector('span')).toHaveTextContent(name)
    }
  })
})
