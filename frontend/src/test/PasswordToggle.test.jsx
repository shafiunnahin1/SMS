import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import LoginForm from '../pages/auth/LoginForm'
import Signup from '../pages/central/Signup'
import LearnerSignup from '../pages/central/LearnerSignup'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../store/authStore', async (orig) => ({ ...(await orig()), ensureCsrf: () => Promise.resolve() }))

const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const platform = { base_domain: 'snlms.test', signup_open: true, modules: [], video: null,
  types: [{ key: 'school', label: { en: 'School', bn: 'স্কুল' } }, { key: 'private_batch', label: { en: 'Private batch', bn: 'প্রাইভেট ব্যাচ' } }] }

// D266 (4) REG.2: every password field of login, institution registration and learner signup has a labelled show/hide button
describe('password show/hide (D266)', () => {
  afterEach(() => vi.clearAllMocks())

  it('login: the eye button shows and hides the password and it is hidden again after submit', async () => {
    await i18n.changeLanguage('en')
    api.post.mockRejectedValue({ response: { data: { message: 'Wrong login' } } })
    wrap(<LoginForm />)
    const field = screen.getByLabelText('Password')
    expect(field).toHaveAttribute('type', 'password')
    const toggle = screen.getByRole('button', { name: 'Show password' })
    expect(toggle).toHaveAttribute('type', 'button')
    expect(toggle).toHaveAttribute('aria-pressed', 'false')
    fireEvent.click(toggle)
    expect(field).toHaveAttribute('type', 'text')
    expect(screen.getByRole('button', { name: 'Hide password' })).toHaveAttribute('aria-pressed', 'true')
    fireEvent.click(screen.getByRole('button', { name: 'Hide password' }))
    expect(field).toHaveAttribute('type', 'password')
    fireEvent.click(screen.getByRole('button', { name: 'Show password' }))
    fireEvent.change(screen.getByLabelText('Email / phone / ID'), { target: { value: '01700000001' } })
    fireEvent.change(field, { target: { value: 'Fixture-pass-1' } })
    fireEvent.submit(field.form)
    await waitFor(() => expect(field).toHaveAttribute('type', 'password'))
    expect(screen.getByRole('button', { name: 'Show password' })).toHaveAttribute('aria-pressed', 'false')
  })

  it('the toggle never submits the form and is labelled in Bangla', async () => {
    await i18n.changeLanguage('bn')
    wrap(<LoginForm />)
    fireEvent.click(screen.getByRole('button', { name: 'পাসওয়ার্ড দেখুন' }))
    expect(api.post).not.toHaveBeenCalled()
    expect(screen.getByRole('button', { name: 'পাসওয়ার্ড লুকান' })).toBeInTheDocument()
    await i18n.changeLanguage('en')
  })

  it('institution registration: both password fields have their own toggle', async () => {
    api.get.mockResolvedValue({ data: { data: platform } })
    wrap(<Signup />)
    const form = await screen.findByTestId('signup-form')
    const toggles = within(form).getAllByRole('button', { name: 'Show password' })
    expect(toggles).toHaveLength(2)
    fireEvent.click(toggles[1])
    expect(within(form).getByLabelText('Password')).toHaveAttribute('type', 'password')
    expect(within(form).getByLabelText('Password again')).toHaveAttribute('type', 'text')
  })

  it('learner signup: both password fields have their own toggle', async () => {
    api.get.mockResolvedValue({ data: { data: [] } })
    wrap(<LearnerSignup />)
    const form = await screen.findByTestId('learner-signup')
    const toggles = within(form).getAllByRole('button', { name: 'Show password' })
    expect(toggles).toHaveLength(2)
    fireEvent.click(toggles[0])
    expect(form.querySelector('[name="password"]')).toHaveAttribute('type', 'text')
    expect(form.querySelector('[name="password_confirmation"]')).toHaveAttribute('type', 'password')
  })
})
