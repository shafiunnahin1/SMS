import { beforeEach, describe, expect, it, vi } from 'vitest'
import { act, render, screen } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import ProtectedRoute from '../router/ProtectedRoute'
import { NoticesEntry } from '../pages/public/PublicSite'

vi.mock('../api/axios', () => ({ default: { get: vi.fn() }, bindAuthStore: () => {} }))

// PUB.3 (D202) + NTC.1: /notices is the readers' board when signed in, otherwise the public site's notices (or /login with the site off).
// Opened directly (a link, a reload) it is drawn before GET /auth/me has answered, so the answer comes after the page here too.
const answers = { '/public/site': { data: { name: 'Dhanmondi School', logo_url: null, settings: { contact: {} }, programs: [], notices: [] } },
  '/public/notices': { data: [{ id: 9, title: 'Open day', content: 'Come on Friday', published_at: '2030-03-01T10:00:00+06:00' }], meta: { current_page: 1, last_page: 1, total: 1 } } }
let me
const open = (siteOn) => {
  useInstitutionStore.setState({ modules: ['public_site'], settings: { public_site: { enabled: siteOn } }, institution: { name: 'Dhanmondi School' } })
  useAuthStore.getState().restore()
  const board = <ProtectedRoute role={['teacher', 'student', 'parent', 'accountant']}><p>NOTICE BOARD</p></ProtectedRoute>
  render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
    <MemoryRouter initialEntries={['/notices']}><Routes>
      <Route path="/notices" element={<NoticesEntry board={board} />} /><Route path="/login" element={<p>LOGIN PAGE</p>} />
    </Routes></MemoryRouter></QueryClientProvider>)
}
const signedIn = (role) => act(async () => me.resolve({ data: { data: { user: { id: 1, name: 'Karim', role } } } }))
const signedOut = () => act(async () => me.reject({ response: { status: 401 } }))

describe('/notices opened directly', () => {
  beforeEach(() => {
    i18n.changeLanguage('en')
    useAuthStore.setState({ token: null, user: null, role: null, isAuthenticated: false, checked: false })
    api.get.mockReset()
    api.get.mockImplementation((url) => url === '/auth/me' ? new Promise((resolve, reject) => { me = { resolve, reject } }) : Promise.resolve({ data: answers[url] }))
  })

  it.each(['teacher', 'student', 'parent', 'accountant'])('site off, signed in (%s): waits for the answer, then the notice board', async (role) => {
    open(false)
    expect(screen.queryByText('LOGIN PAGE')).toBeNull()
    expect(screen.getByTestId('loader-page')).toBeInTheDocument()
    await signedIn(role)
    expect(screen.getByText('NOTICE BOARD')).toBeInTheDocument()
  })

  it('site off, not signed in: the login page, as before', async () => {
    open(false)
    await signedOut()
    expect(screen.getByText('LOGIN PAGE')).toBeInTheDocument()
  })

  it('site on: a visitor reads the public notices without waiting for the answer', async () => {
    open(true)
    expect(await screen.findByText('Come on Friday')).toBeInTheDocument()
    await signedOut()
    expect(screen.getByText('Come on Friday')).toBeInTheDocument()
  })

  it('site on, signed in: the notice board', async () => {
    open(true)
    await signedIn('parent')
    expect(screen.getByText('NOTICE BOARD')).toBeInTheDocument()
  })
})
