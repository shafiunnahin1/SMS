import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import BuyButton from '../features/qb/BuyButton'
import QuestionCard from '../features/qb/QuestionCard'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import AppShell from '../layouts/AppShell'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient()}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const as = (type) => useInstitutionStore.setState({ institution: { id: 1, institution_type: type } })

// D390 (4) TCH.2: the question bank speaks of the teacher's own wallet on the teachers host, of the institution's everywhere else
describe('a self-registered teacher\'s own question bank (D390 TCH.2)', () => {
  const before = useInstitutionStore.getState().institution
  beforeEach(() => { api.get.mockReset(); api.post.mockReset(); i18n.changeLanguage('en') })
  afterEach(() => useInstitutionStore.setState({ institution: before }))

  it.each([['teachers', 'Buy for ৳2.00 from your wallet?', /^Wallet balance: ৳10\.00\. The answer opens/], ['school', 'Buy for ৳2.00 from the institution wallet?', /Every teacher of the institution/]])('%s: the confirmation names the wallet that pays', async (type, title, text) => {
    as(type)
    api.get.mockResolvedValue({ data: { data: { price: '2.00', balance: '10.00', gift_balance: '0.00' } } })
    api.post.mockResolvedValue({ data: { data: { charged: '2.00' } } })
    const confirm = vi.spyOn(useUiStore.getState(), 'openConfirm').mockImplementation(() => {})
    wrap(<BuyButton type="question" id={7} />)
    fireEvent.click(screen.getByRole('button'))
    await waitFor(() => expect(confirm).toHaveBeenCalled())
    const c = confirm.mock.calls[0][0]
    expect(c.title).toBe(title)
    expect(c.description).toMatch(text)
    await c.onConfirm()
    expect(api.post).toHaveBeenCalledWith('/question-bank/buy', { item_type: 'question', item_id: 7 })
    confirm.mockRestore()
  })

  it('a locked answer says who has to buy it', () => {
    as('teachers')
    wrap(<QuestionCard q={{ id: 7, question_text: '2+2?', unlocked: false }} no={1} code="#7" chips={[]} classes="" shown onToggle={() => {}} />)
    expect(screen.getByText('The answer opens once you buy this question.')).toBeInTheDocument()
  })
})

// the page ticks of the access page (D322, D353) are an institution's; a self-registered teacher has no admin, so they must not
// hide the question bank from the menu nor send its address away
describe('the shell of a self-registered teacher (D390 TCH.2)', () => {
  const before = useInstitutionStore.getState()
  afterEach(() => useInstitutionStore.setState({ institution: before.institution, modules: before.modules, theme: before.theme }))
  const shell = (type, at) => {
    const user = { id: 1, name: 'T', role: 'teacher', admin_pages: [] }
    useAuthStore.setState({ user, role: 'teacher' })
    useInstitutionStore.setState({ institution: { id: 1, name: 'Teachers', institution_type: type }, modules: ['question_bank'], theme: { layout_key: 'sidebar-classic' }, release: { id: 'R3' } })
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u.includes('features') ? { off: [] } : [] } }))
    return render(<QueryClientProvider client={new QueryClient()}><MemoryRouter initialEntries={[at]}><Routes><Route element={<AppShell />}><Route path="*" element={<Here />} /></Route></Routes></MemoryRouter></QueryClientProvider>)
  }
  const Here = () => <span data-testid="here">{useLocation().pathname}</span>

  it.each([['/teacher/question-bank', '/teacher/question-bank'], ['/teacher/question-bank/papers/5/preview', '/teacher/question-bank/papers/5/preview'],
    ['/teacher/question-bank/papers/5/omr', '/teacher/wallet'], ['/teacher/attendance', '/teacher/wallet']])('%s opens %s', async (at, to) => {
    const { container } = shell('teachers', at)
    await waitFor(() => expect(screen.getByTestId('here').textContent).toBe(to))
    expect(container.querySelector('a[href="/teacher/question-bank"]')).toBeTruthy()
  })

  it('a teacher of an institution still needs the tick', async () => {
    const { container } = shell('school', '/teacher/question-bank')
    await waitFor(() => expect(screen.getByTestId('here').textContent).toBe('/teacher/dashboard'))
    expect(container.querySelector('a[href="/teacher/question-bank"]')).toBeNull()
  })
})
