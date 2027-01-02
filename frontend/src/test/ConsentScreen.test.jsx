import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import ConsentScreen from '../features/consent/ConsentScreen'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const open = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><ConsentScreen><p>portal</p></ConsentScreen></QueryClientProvider>)

// D367 CONS.2: the parent's first-login screen asks for the data and SMS consents only; photos are a line of information
describe('parent consent screen (D367 CONS.2)', () => {
  beforeEach(() => {
    vi.clearAllMocks()
    api.get.mockResolvedValue({ data: { data: { needs_data_consent: true, children: [{ name: 'Fixture' }] } } })
    api.put.mockResolvedValue({ data: {} })
  })

  it.each([['bn', 'ছবি ওয়েবসাইট ও প্রচারে প্রকাশ করতে পারে', 'আইনজীবী'], ['en', 'may publish photos of educational work', 'lawyer']])('has two choices, the photo line and no draft note (%s)', async (lng, line, gone) => {
    await i18n.changeLanguage(lng); open()
    const card = await screen.findByTestId('consent-screen')
    expect([...card.querySelectorAll('[data-consent]')].map(x => x.dataset.consent)).toEqual(['data_processing', 'sms'])
    expect(screen.getByTestId('consent-photo-info')).toHaveTextContent(line)
    expect(card).not.toHaveTextContent(gone)
  })

  it('needs the data consent and sends only the two choices', async () => {
    await i18n.changeLanguage('en'); open()
    const save = await screen.findByTestId('consent-save')
    expect(save).toBeDisabled()
    fireEvent.click(document.querySelector('[data-consent="data_processing"]')); fireEvent.click(save)
    await waitFor(() => expect(api.put).toHaveBeenCalledTimes(2))
    expect(api.put.mock.calls).toEqual([['/parent/consents/data_processing', { status: 'granted' }], ['/parent/consents/sms', { status: 'granted' }]])
  })
})
