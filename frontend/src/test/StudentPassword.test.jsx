import { render, screen, fireEvent, waitFor, cleanup } from '@testing-library/react'
import { afterEach, beforeEach, expect, it, vi } from 'vitest'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import StudentPassword from '../features/students/StudentPassword'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), delete: vi.fn() }, bindAuthStore: () => {} }))
const answer = (password) => ({ data: { data: { password } } })
const button = (a) => document.querySelector(`[data-action="${a}"]`)

// D381 (4) STPW.1: the generated password is asked for only on a press, a new one only after a confirmation
beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en') })
afterEach(cleanup)

it('shows the password on a press and hides it again', async () => {
  api.post.mockResolvedValue(answer('48201973'))
  render(<StudentPassword student={{ id: 7, name: 'Rahim', student_id: '2612270001' }} />)
  expect(api.post).not.toHaveBeenCalled()
  expect(screen.getByTestId('student-password')).toHaveAttribute('data-noprint')
  fireEvent.click(button('show-password'))
  expect(await screen.findByTestId('issued-password')).toHaveTextContent('48201973')
  expect(api.post).toHaveBeenCalledWith('/students/7/password/show')
  fireEvent.click(button('hide-password'))
  expect(screen.queryByTestId('issued-password')).toBeNull()
  // a page opened to view only hides every write button
  expect(document.querySelectorAll('button:not([data-write="1"])')).toHaveLength(0)
})

it('says so when the student has set an own password', async () => {
  api.post.mockResolvedValue(answer(null))
  render(<StudentPassword student={{ id: 7, name: 'Rahim', student_id: '1' }} />)
  fireEvent.click(button('show-password'))
  expect(await screen.findByText(i18n.t('students.password.own'))).toBeInTheDocument()
})

it('makes a new one only after the confirmation', async () => {
  api.post.mockResolvedValue(answer('11223345'))
  render(<StudentPassword student={{ id: 7, name: 'Rahim', student_id: '1' }} />)
  const open = vi.spyOn(useUiStore.getState(), 'openConfirm')
  fireEvent.click(button('new-password'))
  expect(api.post).not.toHaveBeenCalled()
  const { confirm } = useUiStore.getState()
  await waitFor(() => (open.mock.calls[0]?.[0] ?? confirm).onConfirm())
  expect(api.post).toHaveBeenCalledWith('/students/7/password')
  expect(await screen.findByTestId('issued-password')).toHaveTextContent('11223345')
})
