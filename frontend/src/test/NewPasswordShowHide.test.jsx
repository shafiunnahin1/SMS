import { render, screen, fireEvent, cleanup } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter } from 'react-router-dom'
import { afterEach, expect, it } from 'vitest'
import i18n from '../i18n'
import ResetPassword from '../pages/auth/ResetPassword'
import ChangePassword from '../pages/auth/ChangePassword'

// D266 (4): every password field of the new-password pages has its own show/hide button
afterEach(cleanup)

it.each([['reset', ResetPassword, 2], ['change', ChangePassword, 3]])('the %s page can show and hide each password', (_, Page, count) => {
  const { container } = render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { enabled: false } } })}><MemoryRouter><Page /></MemoryRouter></QueryClientProvider>)
  const fields = [...container.querySelectorAll('input[type="password"]')]
  const buttons = screen.getAllByRole('button', { name: i18n.t('auth.show_password') })
  expect(fields).toHaveLength(count)
  expect(buttons).toHaveLength(count)
  fields.forEach((f, i) => {
    fireEvent.change(f, { target: { value: 'Nabin@2026' } })
    fireEvent.click(buttons[i])
    expect([f.type, f.value]).toEqual(['text', 'Nabin@2026'])
    expect(container.querySelectorAll('input[type="password"]')).toHaveLength(count - 1)
    fireEvent.click(buttons[i])
    expect(f.type).toBe('password')
  })
})
