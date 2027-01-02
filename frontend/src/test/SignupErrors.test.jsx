import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import Signup from '../pages/central/Signup'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../store/authStore', async (orig) => ({ ...(await orig()), ensureCsrf: () => Promise.resolve() }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const platform = { name: 'SN-LMS', base_domain: 'snlms.test', core_modules: ['students'], signup_open: true, video: null,
  types: [{ key: 'school', label: { en: 'School', bn: 'স্কুল' }, modules: [] }] }

async function fill(over = {}) {
  const v = { name: 'Sample School', slug: 'sample', principal: 'Sample Principal', phone: '01700000009', password: 'Sample-pass-42', again: null, ...over }
  const form = await screen.findByTestId('signup-form')
  const inputs = form.querySelectorAll('input')
  fireEvent.change(inputs[0], { target: { value: v.name } })
  fireEvent.change(inputs[1], { target: { value: v.slug } })
  fireEvent.change(inputs[2], { target: { value: v.principal } })
  fireEvent.change(inputs[3], { target: { value: v.phone } })
  fireEvent.change(inputs[4], { target: { value: v.password } })
  fireEvent.change(inputs[5], { target: { value: v.again ?? v.password } })
  fireEvent.submit(form)
  return form
}

// owner (2026-12-10): a refusal must never be silent - the password and mobile rules show in Bengali under their fields before
// sending, the server's short-keyed errors land under the matching field, and anything no field shows becomes a message
describe('Signup errors are always shown', () => {
  beforeEach(() => { vi.clearAllMocks(); useUiStore.setState({ toasts: [] }); i18n.changeLanguage('bn'); api.get.mockResolvedValue({ data: { data: platform } }) })

  it('checks the password rules in Bengali before sending', async () => {
    wrap(<Signup />)
    await fill({ password: 'abcdefghijk' })
    expect(await screen.findByText('পাসওয়ার্ডে অক্ষর ও সংখ্যা দুটোই থাকতে হবে')).toBeInTheDocument()
    await fill({ password: 'abc12' })
    expect(await screen.findByText('পাসওয়ার্ড কমপক্ষে ১০ অক্ষরের হতে হবে')).toBeInTheDocument()
    await fill({ password: 'x01700000009y' })
    expect(await screen.findByText('পাসওয়ার্ডে নিজের নাম বা মোবাইল নম্বর রাখবেন না')).toBeInTheDocument()
    await fill({ phone: '12345' })
    expect(await screen.findByText('সঠিক মোবাইল নম্বর দিন (যেমন 01XXXXXXXXX)')).toBeInTheDocument()
    expect(api.post).not.toHaveBeenCalled()
  })

  it('puts the server short keys under the matching field', async () => {
    api.post.mockRejectedValue({ response: { status: 422, data: { message: 'invalid', errors: { password: ['This password is too common.'], value: ['Bad number.'] } } } })
    wrap(<Signup />)
    const form = await fill()
    await waitFor(() => expect(api.post).toHaveBeenCalled())
    expect(await within(form).findByText('This password is too common.')).toBeInTheDocument()
    expect(within(form).getByText('Bad number.')).toBeInTheDocument()
  })

  it('shows an error no field can show as a message', async () => {
    api.post.mockRejectedValue({ response: { status: 422, data: { message: 'invalid', errors: { request: ['The request is not valid.'] } } } })
    wrap(<Signup />)
    await fill()
    await waitFor(() => expect(useUiStore.getState().toasts.map(x => x.message)).toContain('The request is not valid.'))
  })
})
