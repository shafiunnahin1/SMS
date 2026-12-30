import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import TeacherSignup from '../pages/central/TeacherSignup'
import StudentWallet from '../pages/wallet/StudentWallet'
import { buildNav } from '../nav/menu'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
vi.mock('../store/authStore', async (orig) => ({ ...(await orig()), ensureCsrf: () => Promise.resolve() }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)

// D390 (4) TCH.1: a teacher opens an own account without a class; the menu then holds the wallet and the profile only
describe('self-registered teachers (D390 TCH.1)', () => {
  beforeEach(() => { api.get.mockReset(); api.post.mockReset(); i18n.changeLanguage('en') })

  it('registers without a class, enters the code and gets the login address', async () => {
    api.post.mockResolvedValueOnce({ data: { data: { id: 5, phone: '017******78' } } }).mockResolvedValueOnce({ data: { data: { login_host: 'teach.schoolapp.com', login: '01712345678' } } })
    const { container } = wrap(<TeacherSignup />)
    const form = await screen.findByTestId('learner-signup')
    expect(form.querySelector('[name="qb_class_level_id"]')).toBeNull()
    for (const [k, v] of [['name', 'Karim'], ['phone', '01712345678'], ['password', 'Boipora2026'], ['password_confirmation', 'Boipora2026']]) fireEvent.change(form.querySelector(`[name="${k}"]`), { target: { value: v } })
    fireEvent.click(form.querySelector('[name="accept_terms"]'))
    fireEvent.submit(form)
    const verify = await screen.findByTestId('learner-verify')
    expect(api.post).toHaveBeenCalledWith('/public/teacher-accounts', { name: 'Karim', phone: '01712345678', password: 'Boipora2026', password_confirmation: 'Boipora2026', accept_terms: true })
    fireEvent.change(verify.querySelector('[name="code"]'), { target: { value: '123456' } })
    fireEvent.submit(verify)
    await screen.findByTestId('learner-done')
    expect(api.post).toHaveBeenLastCalledWith('/public/teacher-accounts/5/verify', { code: '123456' })
    expect(container.querySelector('[data-action="go-login"]').getAttribute('href')).toMatch(/\/\/teach\.schoolapp\.com(:\d+)?\/login$/)
    expect(api.get).not.toHaveBeenCalledWith('/public/learners/class-levels')
  })

  it('shows the wallet, the question bank, papers and the profile only; a teacher of an institution has no wallet', () => {
    const keys = (type) => buildNav('teacher', { modules: ['students', 'question_bank'], release: 'R3', institutionType: type }).map(i => i.key)
    expect(keys('teachers').sort()).toEqual(['profile', 'qb-papers', 'question-bank', 'wallet'])   // TCH.2
    expect(keys('school')).not.toContain('wallet')
  })

  it('the wallet page talks to the teacher addresses', async () => {
    api.get.mockResolvedValue({ data: { data: { balance: '5.00', gift_balance: '25.00', gifts: [], min: '1.00', methods: ['bkash'], instructions: '', bkash: true, transactions: [], requests: [] } } })
    api.post.mockResolvedValue({ data: { data: { amount: '10.00' } } })
    wrap(<StudentWallet base="/teacher/wallet" />)
    const form = await screen.findByTestId('gift-code')
    expect(api.get).toHaveBeenCalledWith('/teacher/wallet')
    fireEvent.change(form.querySelector('[name="code"]'), { target: { value: 'TCH-10' } })
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/teacher/wallet/gift-coupon', { code: 'TCH-10' }))
  })
})
