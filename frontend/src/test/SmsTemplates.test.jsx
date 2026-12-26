import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import SmsTemplates from '../pages/admin/sms/SmsTemplates'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const text = (v, original = v) => ({ text: v, original, changed: v !== original })
const DATA = { locales: ['bn', 'en'], max_parts: 3, modes: { attendance_absent: 'off' }, own_words: [{ word: 'due_amount', label: 'Due amount' }], own_categories: ['promotional', 'emergency'], own: [],
  system: [{ code: 'absent_alert', name: 'Absence', event: 'attendance_absent', words: [{ word: 'student_name', label: 'Student' }, { word: 'batch', label: 'Batch' }], required: ['student_name'], body: { bn: text('BN {student_name}'), en: text('EN {student_name}') } },
    { code: 'marks_reminder_soon', name: 'Marks', event: null, words: [], required: [], body: { bn: text('new', 'old'), en: text('m') } }] }
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><SmsTemplates /></MemoryRouter></QueryClientProvider>)

// D374 (4) CPL.1: one text is changed in one language with word buttons and a counted sample; own texts are added; errors stand by the text
describe('SMS templates (D374 CPL.1)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put']) api[f].mockReset()
    i18n.changeLanguage('en'); useAuthStore.setState({ user: { id: 1, role: 'admin' }, role: 'admin' })
    api.get.mockResolvedValue({ data: { data: DATA } })
    api.post.mockResolvedValue({ data: { data: { text: 'EN Rahim -School', parts: 2, encoding: 'gsm', max_parts: 3, cost: '0.80' } } })
    api.put.mockResolvedValue({ data: { data: {} } })
  })

  it('changes only the language that was touched, with a word put in at the cursor', async () => {
    at()
    fireEvent.click(await screen.findByText('Absence', { selector: 'span.font-medium' }))
    expect(screen.getByText('This SMS is off now')).toBeInTheDocument()
    fireEvent.click(screen.getByRole('button', { name: 'English' }))
    const box = screen.getByLabelText('Text of the SMS')
    expect(box).toHaveValue('EN {student_name}')
    box.setSelectionRange(2, 2)
    fireEvent.click(screen.getByRole('button', { name: 'Batch' }))
    expect(box).toHaveValue('EN{batch} {student_name}')
    expect(await screen.findByTestId('preview')).toHaveTextContent('EN Rahim -School')
    expect(screen.getByTestId('preview')).toHaveTextContent('2 part')
    expect(screen.getByTestId('original')).toHaveTextContent('EN {student_name}')
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/sms/templates/absent_alert', { body: { en: 'EN{batch} {student_name}' } }))
  })

  it('takes a change back', async () => {
    const { container } = at()
    await screen.findByText('Changed')
    fireEvent.click(container.querySelector('[data-action="text-marks_reminder_soon"]'))
    fireEvent.click(screen.getByRole('button', { name: 'Back to the text of before' }))
    expect(screen.queryByTestId('original')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/sms/templates/marks_reminder_soon', { body: { bn: 'old' } }))
  })

  it('adds an own text and shows what the server refuses', async () => {
    api.post.mockImplementation((u) => (u === '/sms/templates' ? Promise.reject({ response: { data: { errors: { 'body.bn': ['The word {x} cannot be used'] } } } }) : Promise.resolve({ data: { data: { text: 's', parts: 1, encoding: 'gsm', max_parts: 3, cost: null } } })))
    at()
    fireEvent.click(await screen.findByRole('button', { name: 'New template' }))
    expect(screen.getByRole('button', { name: 'Save' })).toBeDisabled()
    fireEvent.change(screen.getByLabelText('Name'), { target: { value: 'Camp' } })
    fireEvent.change(screen.getByLabelText('Text of the SMS'), { target: { value: 'Hello {x}' } })
    fireEvent.click(screen.getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/sms/templates', { name: 'Camp', category: 'promotional', is_active: true, body: { bn: 'Hello {x}' } }))
    expect(await screen.findByText('The word {x} cannot be used')).toBeInTheDocument()
  })
})
