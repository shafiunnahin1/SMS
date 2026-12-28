import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import Messages from '../pages/messages/Messages'
import PortalSettings from '../pages/admin/settings/PortalSettings'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const at = (path, el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={[path]}>{el}</MemoryRouter></QueryClientProvider>)
const msg = (id, mine, body) => ({ id, mine, body, read: true, at: '2026-12-26T04:00:00Z' })
const talk = (o) => ({ person: { user_id: 9, name: 'Rahim', children: ['Rafi'] }, can_write: true, messages: [msg(1, true, 'Hello'), msg(2, false, 'Yes?')], more: false, opened_by_admin: [], ...o })
let conversation

// D374 (3), D375 MSG.1
describe('messages between a parent and a teacher', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put']) api[f].mockReset()
    i18n.changeLanguage('en')
    useAuthStore.setState({ user: { role: 'parent' } })
    conversation = talk()
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/messages' ? [{ user_id: 9, name: 'Rahim', children: ['Rafi'], can_write: true, unread: 2, last_at: null }, { user_id: 10, name: 'Old teacher', children: [], can_write: false, unread: 0, last_at: '2026-01-05T04:00:00Z' }]
      : u.startsWith('/messages/') ? conversation : u === '/admin/portal-pages/parent' ? { portal: 'parent', pages: [{ key: 'messages', mode: 'respond' }] }
        : u === '/admin/messages/people' ? { parents: [{ user_id: 5, name: 'Karim', children: ['Rafi'] }], teachers: [{ user_id: 9, name: 'Rahim' }] } : [] } }))
    api.post.mockResolvedValue({ data: { data: {} } })
  })

  it('says beforehand that the admin can open it, opens a conversation and sends', async () => {
    at('/parent/messages', <Messages />)
    expect((await screen.findByTestId('messages-notice')).textContent).toContain('After a complaint')
    fireEvent.click(document.querySelector('[data-person="9"]'))
    await screen.findByText('Yes?')
    expect([...document.querySelectorAll('[data-testid=bubbles] li')].map(l => l.dataset.mine)).toEqual(['1', '0'])
    expect(screen.queryByTestId('opened-by-admin')).toBeNull()
    const form = screen.getByTestId('message-form')
    expect(form.querySelector('button[type=submit]').disabled).toBe(true)
    fireEvent.change(form.querySelector('textarea'), { target: { value: '  Thank you ' } })
    fireEvent.submit(form)
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/messages', { to_user_id: 9, body: 'Thank you' }))
    await waitFor(() => expect(form.querySelector('textarea').value).toBe(''))
  })

  it('keeps the text and says why when it could not be sent', async () => {
    api.post.mockRejectedValue({ response: { data: { message: 'You cannot write now' } } })
    at('/parent/messages?with=9', <Messages />)
    const form = await screen.findByTestId('message-form')
    fireEvent.change(form.querySelector('textarea'), { target: { value: 'Hi' } })
    fireEvent.submit(form)
    await screen.findByText('You cannot write now')
    expect(form.querySelector('textarea').value).toBe('Hi')
  })

  it('an ended conversation is read only, and the dates of the admin are shown', async () => {
    conversation = talk({ can_write: false, opened_by_admin: ['2026-12-20'] })
    at('/parent/messages?with=9', <Messages />)
    await screen.findByTestId('closed')
    expect(screen.queryByTestId('message-form')).toBeNull()
    expect(screen.getByTestId('opened-by-admin').textContent).toContain('2026')
  })

  it('the admin opens one conversation with a reason and must write it again the next time', async () => {
    useAuthStore.setState({ user: { role: 'admin' } })
    api.post.mockResolvedValue({ data: { data: { parent: { id: 5, name: 'Karim' }, teacher: { id: 9, name: 'Rahim' }, messages: [{ id: 1, from: 'parent', body: 'Private', at: '2026-12-26T04:00:00Z' }], cut: false } } })
    at('/admin/settings/portals/parent', <PortalSettings portal="parent" />)
    const card = await screen.findByTestId('complaint')
    const button = () => card.querySelector('button[type=submit]')
    const type = (name, value) => fireEvent.change(card.querySelector(`[name=${name}]`), { target: { value } })
    type('parent_search', 'Rafi'); await waitFor(() => expect(card.querySelector('select[name=parent]')).toBeTruthy()); type('parent', '5')
    type('teacher_search', 'Rahim'); await waitFor(() => expect(card.querySelector('select[name=teacher]')).toBeTruthy()); type('teacher', '9')
    expect(button().disabled).toBe(true)
    type('reason', 'A complaint')
    fireEvent.click(button())
    await screen.findByText('Private')
    expect(api.post).toHaveBeenCalledWith('/admin/messages/open', { parent_user_id: 5, teacher_user_id: 9, reason: 'A complaint' })
    expect(card.querySelector('textarea')).toBeNull()
    fireEvent.click(card.querySelector('[data-action=close]'))
    expect(card.querySelector('[name=reason]').value).toBe('')
    expect(screen.queryByText('Private')).toBeNull()
  })

  it('the student portal settings have no complaint card', async () => {
    useAuthStore.setState({ user: { role: 'admin' } })
    api.get.mockResolvedValue({ data: { data: { portal: 'student', pages: [] } } })
    at('/admin/settings/portals/student', <PortalSettings portal="student" />)
    await screen.findByTestId('portal-pages')
    expect(screen.queryByTestId('complaint')).toBeNull()
  })
})
