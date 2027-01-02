import { useState } from 'react'
import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest'
import { render, screen, fireEvent, waitFor, act } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { MemoryRouter, Outlet, Route, Routes } from 'react-router-dom'
import i18n from '../i18n'
import SharedFiles from '../pages/share/SharedFiles'
import FileUpload from '../components/FileUpload'
import UploadHost from '../features/upload/UploadHost'
import { letGo } from '../features/upload/dropArea'
import { placesFor } from '../features/share/places'
import { sharedFiles, forgetShared, readyForShare } from '../features/share/sharedFiles'
import { buildNav } from '../nav/menu'
import { mergedNav } from '../features/admin-panel/adminPanel'
import { useAuthStore } from '../store/authStore'

// D394 (4) UPL.4: a file shared from another app; the Android app's bridge stands in for the phone here
const BYTES = 'shared bytes'
function phone({ files = [{ id: 'f1', name: 'রসিদ.jpg', mime: 'image/jpeg', size: BYTES.length }], at = Date.now(), user } = {}) {
  const [hear, told] = [new Set(), []]
  const state = { files, user }
  window.IPSLiveShare = {
    addEventListener: (_, f) => hear.add(f), removeEventListener: (_, f) => hear.delete(f),
    postMessage: (text) => {
      const m = JSON.parse(text); told.push(m)
      const say = (x) => queueMicrotask(() => hear.forEach(f => f({ data: JSON.stringify(x) })))
      if (m.type === 'get') say({ type: 'files', at, files: state.files, user: state.user })
      if (m.type === 'read') say({ type: 'chunk', id: m.id, offset: m.offset, data: btoa(BYTES.slice(m.offset, m.offset + 5)) })
      if (m.type === 'seen') state.user = m.user
      if (m.type === 'clear') state.files = []
    },
  }
  return told
}
const nav = (role) => buildNav(role, { modules: ['homework', 'ai_assistant', 'student_leave', 'hr_payroll', 'cpd', 'visitors', 'data_migration', 'public_site', 'students', 'question_bank'], release: 'R3', roles: ['teacher', 'student'], institutionType: 'school' })
const file = (name, type, size = 10) => { const f = new File(['x'], name, { type }); Object.defineProperty(f, 'size', { value: size }); return f }
const keys = (user, ...a) => placesFor(typeof user === 'string' ? { role: user } : user, ...a).map(p => p.key)
function Receipt({ onFile }) {
  const [f, setF] = useState(null)
  return <FileUpload label="Receipt" name="receipt" accept="image/jpeg,application/pdf" maxSize={5} value={f} onChange={x => { setF(x); onFile(x) }} />
}
const page = (role, onFile = () => {}) => render(
  <QueryClientProvider client={new QueryClient()}>
    <MemoryRouter initialEntries={['/share']}>
      <Routes><Route element={<Outlet context={{ nav: nav(role) }} />}>
        <Route path="/share" element={<SharedFiles />} />
        <Route path="/student/wallet" element={<Receipt onFile={onFile} />} />
        <Route path="*" element={<p>Another page</p>} />
      </Route></Routes>
    </MemoryRouter>
    <UploadHost />
  </QueryClientProvider>)

describe('a file shared from another app (D394 UPL.4)', () => {
  beforeEach(() => { i18n.changeLanguage('en'); act(() => useAuthStore.setState({ user: { id: 7, role: 'student' }, role: 'student', isAuthenticated: true, checked: true })) })
  afterEach(() => { delete window.IPSLiveShare; act(() => { letGo(); useAuthStore.setState({ user: null, role: null, isAuthenticated: false }) }); vi.restoreAllMocks() })

  it('offers only the places in the own menu that take this type, size and number', () => {
    const [jpg, pdf, big, sheet] = [file('a.jpg', 'image/jpeg'), file('a.pdf', 'application/pdf'), file('a.jpg', 'image/jpeg', 6 * 1024 * 1024), file('a.xlsx', '')]
    expect(keys('student', nav('student'), [jpg])).toEqual(['homework_own', 'ai', 'wallet'])
    expect(keys('student', nav('student'), [pdf])).toEqual(['homework_own', 'wallet'])
    expect(keys('student', nav('student'), [big])).toEqual([])
    expect(keys('student', nav('student'), [jpg, pdf])).toEqual([])
    expect(keys('student', nav('student').filter(i => i.key !== 'wallet'), [pdf])).toEqual(['homework_own'])
    expect(keys('parent', nav('parent'), [pdf])).toEqual(['leave'])
    expect(keys('admin', nav('admin'), [sheet])).toEqual(['imports'])
    expect(keys('admin', nav('admin'), [jpg])).toEqual(expect.arrayContaining(['homework', 'wallet', 'profile', 'visitors', 'website', 'students', 'papers', 'training']))
    expect(keys('teacher', nav('teacher'), [jpg])).not.toContain('students')
  })

  // the menu a teacher or staff member really gets (AppShell): the admin pages ticked for them, under other keys
  it('finds the places in the merged menu of teachers and staff, and skips pages that are view only', () => {
    const jpg = file('a.jpg', 'image/jpeg')
    const at = (role, pages, access) => placesFor({ role, admin_pages: pages, admin_page_access: access }, mergedNav(nav(role), nav('admin'), pages, role), [jpg]).map(p => p.path)
    expect(at('teacher', [])).toEqual(['/teacher/profile'])
    expect(at('teacher', ['homework', 'visitors', 'students', 'ai', 'qb-papers'], { homework: 'edit', visitors: 'edit', students: 'edit', ai: 'edit', 'qb-papers': 'edit' })).toEqual(['/admin/homework', '/admin/ai', '/teacher/profile', '/admin/visitors', '/admin/students', '/admin/question-bank/papers'])
    expect(at('teacher', ['visitors'], { visitors: 'view' })).not.toContain('/admin/visitors')
    expect(at('institution_staff', ['visitors'], { visitors: 'edit' })).toContain('/admin/visitors')
    expect(keys({ role: 'parent', portal_pages: { leave: 'view' } }, nav('parent'), [jpg])).toEqual([])
  })

  it('puts the file into the area of the chosen page, sends nothing, and forgets it on the phone', async () => {
    const [told, got] = [phone(), vi.fn()]
    page('student', got)
    expect(await screen.findByText('রসিদ.jpg')).toBeInTheDocument()
    fireEvent.click(document.querySelector('[data-place=wallet]'))
    await waitFor(() => expect(got).toHaveBeenCalledTimes(1))
    expect([got.mock.calls[0][0].name, got.mock.calls[0][0].type, await got.mock.calls[0][0].text()]).toEqual(['রসিদ.jpg', 'image/jpeg', BYTES])
    expect(screen.queryByTestId('held-file')).toBeNull()
    expect(told.at(-1)).toEqual({ type: 'clear' })
  })

  it('keeps the file in sight where no area is open yet, until it is put down or thrown away', async () => {
    const told = phone()
    page('student')
    await screen.findByText('রসিদ.jpg')
    fireEvent.click(document.querySelector('[data-place=homework_own]'))
    expect(await screen.findByText('Another page')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'Put here' }))
    expect(screen.getByRole('status')).toHaveTextContent('No file area is open')
    expect(told.map(m => m.type)).not.toContain('clear')
    fireEvent.click(document.querySelector('[data-action=drop-held]'))
    expect(screen.queryByTestId('held-file')).toBeNull()
    await waitFor(() => expect(told.at(-1)).toEqual({ type: 'clear' }))
  })

  it('gives nothing after a day or to somebody else on the same phone, and removes it', async () => {
    let told = phone({ at: Date.now() - 25 * 3600 * 1000 })
    expect(await sharedFiles({ id: 7 })).toBeNull()
    expect(told.at(-1)).toEqual({ type: 'clear' })
    told = phone()
    expect((await sharedFiles({ id: 7 })).files).toHaveLength(1)
    expect(told).toContainEqual({ type: 'seen', user: 7 })
    expect(await sharedFiles({ id: 8 })).toBeNull()
    expect(await sharedFiles({ id: 7 })).toBeNull()
  })

  it('without the app and without storage it is quiet, and says that no file came', async () => {
    await forgetShared()
    page('student')
    expect(await screen.findByText('No file came')).toBeInTheDocument()
  })

  it('puts the worker in place only in a browser on Android, for the people of an institution', () => {
    const register = vi.fn(async () => {})
    Object.defineProperty(navigator, 'serviceWorker', { value: { register }, configurable: true })
    const agent = vi.spyOn(navigator, 'userAgent', 'get')
    agent.mockReturnValue('Mozilla/5.0 (Windows NT 10.0)'); readyForShare({ role: 'student' })
    agent.mockReturnValue('Mozilla/5.0 (Linux; Android 14) IPSLiveAndroid/1.2.0'); readyForShare({ role: 'student' })
    agent.mockReturnValue('Mozilla/5.0 (Linux; Android 14)'); readyForShare({ role: 'super_admin' })
    expect(register).not.toHaveBeenCalled()
    readyForShare({ role: 'student' })
    expect(register).toHaveBeenCalledWith('/push-sw.js?v=3', { scope: '/', updateViaCache: 'none' })
    delete navigator.serviceWorker
  })
})
