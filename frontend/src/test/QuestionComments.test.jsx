import { afterEach, describe, expect, it, vi } from 'vitest'
import { fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import CommentsButton from '../features/qb/MyComments'
import QbComments from '../pages/qb/QbComments'
import QbCommentReviews from '../pages/super/QbCommentReviews'
import { buildNav } from '../nav/menu'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), put: vi.fn(), post: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))

const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const comment = (id, over = {}) => ({ id, removed: false, body: `text ${id}`, role: 'student', class: { name_bn: 'নবম', name_en: 'Nine' }, mine: false, hidden: false, reported: false, created_at: '2026-12-29T06:00:00Z', replies: [], ...over })
const thread = (data, meta = {}) => ({ data: { data, meta: { current_page: 1, last_page: 1, total: data.length, ...meta } } })
const button = (a, inside = document) => inside.querySelector(`[data-action="${a}"]`)
const row = (id) => document.querySelector(`[data-comment="${id}"]`)

// D387 (3) QBL.3
describe('comments on a question', () => {
  afterEach(async () => { vi.clearAllMocks(); await i18n.changeLanguage('bn') })

  it('has no button where the answer is not open', () => {
    wrap(<CommentsButton q={{ id: 5, comments: null }} base="/student/qb" />)
    expect(button('comments')).toBeNull()
  })

  it('shows who wrote by role and class, sends a comment and a reply, and reports or deletes at the second press', async () => {
    await i18n.changeLanguage('en')
    api.get.mockResolvedValue(thread([comment(1, { replies: [comment(2, { name: 'Ana', role: 'teacher', class: null })] }), comment(3, { mine: true }), { id: 4, removed: true, replies: [comment(6)] }]))
    api.post.mockResolvedValue({ data: {} })
    api.delete.mockResolvedValue({ data: {} })
    const reload = vi.fn()
    wrap(<CommentsButton q={{ id: 5, comments: 4 }} base="/student/qb" reload={reload} />)
    expect(button('comments').textContent).toContain('4')
    fireEvent.click(button('comments'))
    await screen.findByTestId('qb-comments')
    expect(row(1).textContent).toContain('Student · নবম')
    expect(row(2).textContent).toContain('Ana · Teacher')
    expect(row(3).textContent).toContain('You')
    expect(button('delete-comment', row(1))).toBeNull()
    expect(button('report-comment', row(3))).toBeNull()
    expect(row(4).querySelector('button')).toBeNull()

    fireEvent.change(document.querySelector('textarea'), { target: { value: 'Why?' } })
    fireEvent.click(button('send-comment'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/student/qb/questions/5/comments', { body: 'Why?' }))
    fireEvent.click(button('reply', row(2)))
    fireEvent.change(document.querySelectorAll('textarea')[1], { target: { value: 'So' } })
    await waitFor(() => expect(document.querySelectorAll('[data-action="send-comment"]')[1]).toBeEnabled())
    fireEvent.click(document.querySelectorAll('[data-action="send-comment"]')[1])
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/student/qb/questions/5/comments', { body: 'So', parent_id: 2 }))

    await waitFor(() => expect(button('report-comment', row(1))).toBeEnabled())
    fireEvent.click(button('report-comment', row(1)))
    expect(api.post).not.toHaveBeenCalledWith('/student/qb/comments/1/report')
    fireEvent.click(button('report-comment', row(1)))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/student/qb/comments/1/report'))
    await waitFor(() => expect(button('delete-comment', row(3))).toBeEnabled())
    fireEvent.click(button('delete-comment', row(3)))
    fireEvent.click(button('delete-comment', row(3)))
    await waitFor(() => expect(api.delete).toHaveBeenCalledWith('/student/qb/comments/3'))
  })

  it('reads the next page of comments', async () => {
    api.get.mockResolvedValueOnce(thread([comment(9)], { last_page: 2 })).mockResolvedValueOnce(thread([comment(1)], { current_page: 2, last_page: 2 }))
    wrap(<CommentsButton q={{ id: 5, comments: 21 }} base="/question-bank" />)
    fireEvent.click(button('comments'))
    await screen.findByTestId('qb-comments')
    fireEvent.click(button('more-comments'))
    await waitFor(() => expect(row(1)).not.toBeNull())
    expect(api.get.mock.calls[1]).toEqual(['/question-bank/questions/5/comments', { params: { page: 2 } }])
    expect(button('more-comments')).toBeNull()
  })

  it('lets the admin decide about reported comments and switch comments off', async () => {
    api.get.mockResolvedValue({ data: { data: [comment(1, { name: 'Ana', question: 'Q?', reports: 3, state: 'waiting' }), comment(2, { reports: 1, state: 'shown' }), comment(3, { reports: 0, state: 'hidden' })], meta: { enabled: true, hide_after: 3 } } })
    api.put.mockResolvedValue({ data: {} })
    wrap(<QbComments />)
    await screen.findByTestId('qb-comment-reviews')
    const card = (id) => document.querySelector(`[data-review="${id}"]`)
    expect(button('hide', card(3))).toBeNull()
    fireEvent.click(button('hide', card(1)))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/question-bank/comment-reviews/1', { hidden: true }))
    await waitFor(() => expect(button('keep', card(2))).toBeEnabled())
    fireEvent.click(button('keep', card(2)))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/question-bank/comment-reviews/2', { hidden: false }))
    fireEvent.click(button('switch-comments'))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/question-bank/comment-settings', { enabled: false }))
  })

  it('is in the Super Admin menu, with the institution and no switch', async () => {
    expect(buildNav('super_admin', { release: 'R3' }).flatMap(i => i.children ?? [i]).map(i => i.path)).toContain('/super-admin/qb/comments')
    api.get.mockResolvedValue({ data: { data: [comment(1, { institution: 'School A', reports: 1, state: 'shown' })], meta: { hide_after: 3 } } })
    wrap(<QbCommentReviews />)
    expect((await screen.findByTestId('qb-comment-reviews')).textContent).toContain('School A')
    expect(button('switch-comments')).toBeNull()
  })
})
