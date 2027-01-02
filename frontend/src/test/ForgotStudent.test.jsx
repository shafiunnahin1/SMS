import { render, screen, fireEvent } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { beforeEach, expect, it, vi } from 'vitest'
import i18n from '../i18n'
import api from '../api/axios'
import ForgotPassword from '../pages/auth/ForgotPassword'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(() => Promise.resolve({ data: { data: {} } })), post: vi.fn() }, bindAuthStore: () => {} }))

// D381 (6) STPW.2: a student types the student ID; the page says where the code goes, never whether the ID exists
beforeEach(() => i18n.changeLanguage('bn'))

it('tells where a student code goes and what to do when none comes', async () => {
  api.post.mockResolvedValue({ data: { success: true } })
  render(<QueryClientProvider client={new QueryClient()}><MemoryRouter><ForgotPassword /></MemoryRouter></QueryClientProvider>)
  expect(screen.getByText(i18n.t('auth.forgot_student_hint'))).toBeInTheDocument()
  fireEvent.change(screen.getByRole('textbox'), { target: { value: '2612270001' } })
  fireEvent.click(screen.getByRole('button', { name: i18n.t('auth.send_reset') }))
  expect(await screen.findByText(i18n.t('auth.forgot_student_none'))).toBeInTheDocument()
  expect(api.post).toHaveBeenCalledWith('/auth/forgot-password', { login: '2612270001' })
  expect(screen.getByRole('link', { name: i18n.t('auth.have_code') })).toHaveAttribute('href', '/reset-password?login=2612270001')
})
