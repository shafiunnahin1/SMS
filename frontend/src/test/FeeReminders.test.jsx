import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useUiStore } from '../store/uiStore'
import FeeReminders from '../pages/admin/fees/FeeReminders'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const run = (o) => ({ id: 9, students: 2, sms: 'unseen', days: 2, rest_open: true, status: 'scheduled', scheduled_at: '2026-12-28T04:00:00Z', created_at: '2026-12-26T04:00:00Z', recipients: 0, sent: 0, failed: 0, stopped: null, ...o })
const student = (id, name, due) => ({ id, name, due, roll: id, program: 'Six', batch: 'A', account: true, phone: true, last_at: null })
const BY_CLASS = { 3: [student(1, 'Rafi', '100.10'), student(2, 'Mitu', '0.20')], 4: [student(5, 'Nila', '50.00')] }
let runs, cost, options, auto
const at = () => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter><FeeReminders /></MemoryRouter></QueryClientProvider>)
const click = (c, action) => fireEvent.click(c.querySelector(`[data-action="${action}"]`))
const list = async (c) => { await waitFor(() => expect(c.querySelector('[data-action="show-dues"]')).toBeEnabled()); click(c, 'show-dues'); await screen.findByTestId('picked') }

// D377 DUE.1: the list class by class, some or all ticked, the cost seen first, then the bell now and the SMS later to who has not seen it
describe('reminders of unpaid fees (D377 DUE.1)', () => {
  beforeEach(() => {
    api.get.mockReset(); api.post.mockReset(); api.put.mockReset()
    auto = { settings: { on: false, days: [10], hour: 10, who: 'all', sms: false, sms_days: 2 }, next_at: null, chosen: [] }
    api.put.mockImplementation((u, d) => { auto = u.endsWith('/choice') ? { ...auto, chosen: d.choice ? d.ids.map(id => ({ id, name: `S${id}`, choice: d.choice })) : [] } : { ...auto, settings: d, next_at: '2027-01-05T03:00:00Z' }; return Promise.resolve({ data: { data: auto } }) })
    i18n.changeLanguage('en'); useAuthStore.setState({ user: { id: 1, role: 'admin' }, role: 'admin' }); useUiStore.setState({ confirmModal: null })
    runs = []; options = { days: 2, max_days: 7, confirm_from: 500, sms: true }
    cost = { students: 2, accounts: 2, recipients: 2, refused: 0, no_number: 0, parts: 4, cost: '1.60', balance: '10.00', enough: true, enabled: true, typed: false, sample: 'Unpaid fees of Rafi' }
    api.get.mockImplementation((u, o) => Promise.resolve({ data: u === '/programs' ? { data: [{ id: 3, name: 'Six' }, { id: 4, name: 'Seven' }] } : u === '/batches' ? { data: [{ id: 8, name: 'A', program_id: 3 }] }
      : u === '/fees/reminders/students' ? { data: BY_CLASS[o.params.program_id] } : u === '/fees/reminders/settings' ? { data: auto } : u === '/fees/reminders/next' ? { data: cost } : u.endsWith('/report') ? { data: { campaign: runs[0], cost: '0.00', rows: [], told: 2, seen: 1 }, meta: { page: 1, last_page: 1 } }
        : u.endsWith('/people') ? { data: [{ id: 1, name: 'Rafi', account: true, seen_at: '2026-12-26T05:00:00Z', sms: false }, { id: 2, name: 'Mitu', account: false, seen_at: null, sms: false }], meta: { page: 1, last_page: 1 } }
          : { data: { reminders: runs, options }, meta: { page: 1, last_page: 1 } } }))
    api.post.mockImplementation((u) => {
      if (u.endsWith('/estimate')) return Promise.resolve({ data: { data: cost } })
      if (u === '/fees/reminders') runs = [run({})]
      if (u.endsWith('/sms')) runs = [run({ status: 'sending', rest_open: false, recipients: 1 })]
      return Promise.resolve({ data: { data: runs[0] } })
    })
  })

  it('every class is asked for; the ticked ones are sent after the cost was seen', async () => {
    const { container } = at()
    await screen.findByText('No reminder sent yet')
    await list(container)
    expect(screen.getAllByText(/Nila/).length).toBeGreaterThan(0)
    fireEvent.click(container.querySelector('[name=pick-all]'))
    expect(screen.getByTestId('picked')).toHaveTextContent('3 chosen · ৳150.3')
    fireEvent.click(container.querySelector('[name="pick-5"]'))
    expect(screen.getByTestId('picked')).toHaveTextContent('2 chosen · ৳100.3')
    fireEvent.change(container.querySelector('[name=days]'), { target: { value: '4' } })
    expect(container.querySelector('[data-action="launch"]')).toBeNull()
    click(container, 'to-review')
    await screen.findByText('Unpaid fees of Rafi')
    click(container, 'launch')
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/reminders', { ids: [1, 2], sms: 'unseen', days: 4 }))
    expect(await screen.findByTestId('report')).toBeInTheDocument()
  })

  it('many recipients: the number is typed, in Bangla digits too; a short wallet stops only "to all now"', async () => {
    cost = { ...cost, recipients: 600, typed: true, enough: false }
    const { container } = at()
    await list(container)
    fireEvent.click(container.querySelector('[name=pick-all]'))
    click(container, 'to-review')
    expect(await screen.findByTestId('short')).toBeInTheDocument()
    expect(container.querySelector('[data-action="launch"]')).toBeDisabled()
    fireEvent.change(container.querySelector('[name=confirm]'), { target: { value: '৬০০' } })
    expect(container.querySelector('[data-action="launch"]')).toBeEnabled()
    fireEvent.click(container.querySelector('[name=sms][value=now]'))
    expect(screen.getByTestId('problem')).toBeInTheDocument()
    fireEvent.click(container.querySelector('[name=sms][value=none]'))
    click(container, 'launch')
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/reminders', { ids: [1, 2, 5], sms: 'none' }))
  })

  it('without SMS only the app is offered', async () => {
    options = { ...options, sms: false }
    const { container } = at()
    await list(container)
    fireEvent.click(container.querySelector('[name="pick-1"]'))
    expect(container.querySelectorAll('[name=sms]')).toHaveLength(1)
    expect(container.querySelector('[name=sms][value=none]')).toBeChecked()
  })

  it('a run shows who has seen it; the rest can get the SMS now, or the SMS is cancelled', async () => {
    runs = [run({})]
    const { container } = at()
    fireEvent.click(await waitFor(() => { const e = container.querySelector('[data-action="open-9"]'); expect(e).not.toBeNull(); return e }))
    expect(await screen.findByTestId('people')).toHaveTextContent(/Rafi.*Seen.*Mitu.*No app account/)
    click(container, 'cancel')
    expect(useUiStore.getState().confirmModal.type).toBe('danger')
    await useUiStore.getState().confirmModal.onConfirm()
    expect(api.post).toHaveBeenCalledWith('/fees/reminders/9/cancel', {})
    await waitFor(() => expect(container.querySelector('[data-action="rest"]')).toBeEnabled())
    click(container, 'rest')
    await screen.findByTestId('review')
    click(container, 'launch')
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/fees/reminders/9/sms', {}))
    await waitFor(() => expect(container.querySelector('[data-action="rest"]')).toBeNull())
  })

  it('DUE.2: the admin switches the automatic ones on; the cost today comes after the dues of every class', async () => {
    const { container } = at()
    expect(await screen.findByTestId('auto-state')).toHaveTextContent('Switched off')
    click(container, 'auto-edit')
    fireEvent.click(container.querySelector('[name="auto-on"]'))
    fireEvent.change(container.querySelector('[name=day1]'), { target: { value: '5' } })
    fireEvent.change(container.querySelector('[name=day2]'), { target: { value: '20' } })
    fireEvent.change(container.querySelector('[name=hour]'), { target: { value: '9' } })
    fireEvent.click(container.querySelector('[name="auto-sms"]'))
    fireEvent.submit(screen.getByTestId('auto-form'))
    await waitFor(() => expect(screen.getByTestId('auto-state')).toHaveTextContent('On.'))
    expect(api.put).toHaveBeenCalledWith('/fees/reminders/settings', { on: true, days: [5, 20], hour: 9, who: 'all', sms: true, sms_days: 2 })
    expect(screen.queryByTestId('auto-form')).toBeNull()
    click(container, 'auto-cost')
    expect(await screen.findByTestId('auto-cost')).toHaveTextContent(/2 students.*at most 2 SMS.*1\.6;/)
    const asked = api.get.mock.calls.map(c => c[0]).filter(u => /students|next/.test(u))
    expect(asked).toEqual(['/fees/reminders/students', '/fees/reminders/students', '/fees/reminders/next'])
  })

  it('DUE.2: the ticked ones are left out, and taken back', async () => {
    const { container } = at()
    await list(container)
    expect(container.querySelector('[data-action="choose-exclude"]')).toBeNull()
    fireEvent.click(container.querySelector('[name="pick-1"]'))
    click(container, 'choose-exclude')
    await waitFor(() => expect(api.put).toHaveBeenCalledWith('/fees/reminders/choice', { ids: [1], choice: 'exclude' }))
    expect(await screen.findByTestId('auto-chosen')).toHaveTextContent('0 chosen, 1 left out')
    expect(screen.getAllByText('Rafi (1) · left out').length).toBeGreaterThan(0)
    click(container, 'unchoose-1')
    await waitFor(() => expect(screen.queryByTestId('auto-chosen')).toBeNull())
  })

  it('DUE.2: a person who only has the page ticked sees the settings but cannot change them', async () => {
    useAuthStore.setState({ user: { id: 2, role: 'teacher' }, role: 'teacher' })
    auto = { ...auto, chosen: [{ id: 1, name: 'Rafi', choice: 'include' }] }
    const { container } = at()
    await screen.findByTestId('auto-state')
    expect(container.querySelector('[data-action="auto-edit"], [data-action="unchoose-1"]')).toBeNull()
  })
})
