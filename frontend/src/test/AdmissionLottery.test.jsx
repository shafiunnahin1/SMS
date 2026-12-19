import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, within, fireEvent, waitFor } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import { useAuthStore } from '../store/authStore'
import AdmissionCycles from '../pages/admission/AdmissionCycles'
import AdmissionTransparency from '../pages/public/AdmissionTransparency'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const cycle = (over) => ({ id: 7, name: 'C', program: { id: 3, name: 'Six' }, seats: 2, apply_from: '2030-01-01', apply_until: '2030-12-31', test_date: null,
  application_fee: '0.00', status: 'testing', rule: { mode: 'lottery', waiting: 1, min_marks: null, confirm_within_days: 7, publish_names: false }, applications: 3, ...over })

// D209 ACY.3: the admin types the saved seed to run the lottery, builds a merit list; the public record shows the commitment,
// the seed after the draw, the list with numbers only and a weaker-guarantee warning when the seed was replaced
describe('admission lists (D209 ACY.3)', () => {
  beforeEach(() => {
    for (const f of ['get', 'post', 'put']) api[f].mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ openConfirm: (c) => c.onConfirm() })
    useAuthStore.setState({ user: { role: 'admin' } })
  })

  it('runs the lottery with the typed seed and builds a merit list', async () => {
    api.get.mockImplementation((u) => Promise.resolve({ data: { data: u === '/admission/fee-methods' ? { methods: ['cash'], online_available: false } : u === '/programs' ? [] : [cycle(), cycle({ id: 8, rule: { mode: 'merit', waiting: 1 } })] } }))
    api.post.mockResolvedValue({ data: { data: {} } })
    wrap(<AdmissionCycles />)
    fireEvent.click(await screen.findByText('Run the lottery'))
    fireEvent.change(screen.getByTestId('lottery').querySelector('[name="seed"]'), { target: { value: '  ' + 'ab'.repeat(32) + ' ' } })
    fireEvent.click(screen.getByTestId('lottery').querySelector('[data-action="draw"]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admission/cycles/7/list/lottery', { seed: 'ab'.repeat(32) }))
    fireEvent.click(screen.getByText('Build the merit list'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admission/cycles/8/list/merit'))
  })

  it('shows the public record with numbers only and the weaker warning', async () => {
    api.get.mockResolvedValue({ data: { data: { cycle: { id: 7, name: 'Class 6', status: 'listing', mode: 'lottery' },
      draw: { seed_commitment: 'c'.repeat(64), applicants_hash: 'h'.repeat(64), applicants_count: 2, guarantee: 'weaker', seed: 'd'.repeat(64), order: ['A30-BBBBB', 'A30-AAAAA'] },
      applicants: ['A30-AAAAA', 'A30-BBBBB'], list: [{ rank: 1, application_no: 'A30-BBBBB', list_status: 'selected' }, { rank: 2, application_no: 'A30-AAAAA', list_status: 'waiting' }] } } })
    wrap(<AdmissionTransparency id={7} />)
    expect(await screen.findByTestId('public-seed')).toHaveTextContent('d'.repeat(64))
    expect(screen.getByTestId('weaker')).toBeInTheDocument()
    expect(screen.getByTestId('public-list')).toHaveTextContent('1. A30-BBBBB')
    expect(screen.getByText('Selected')).toBeInTheDocument()
    expect(api.get).toHaveBeenCalledWith('/public/admission/cycle/7/transparency')
  })

  it('decides on a selected applicant after the list (D209 ACY.4)', async () => {
    const apps = { data: [{ id: 51, name: 'Rafi', phone: '01711000001', application_no: 'A30-AAAAA', paid: true, paid_amount: '0.00', test_roll: '0001', list_status: 'selected' },
      { id: 52, name: 'Mim', phone: '01711000002', application_no: 'A30-BBBBB', paid: true, paid_amount: '0.00', test_roll: '0002', list_status: 'waiting' }], meta: { application_fee: '0.00', status: 'listing', methods: ['cash'] } }
    api.get.mockImplementation((u) => Promise.resolve({ data: u.endsWith('/applications') ? apps : u === '/batches' ? { data: [{ id: 9, name: 'A', program_id: 3 }] } : u === '/admission/fee-methods' ? { data: { methods: ['cash'], online_available: false } } : { data: [cycle({ status: 'listing' })] } }))
    api.post.mockResolvedValue({ data: { data: { sent: 2 } } })
    wrap(<AdmissionCycles />)
    fireEvent.click(await screen.findByText('Applications'))
    fireEvent.click(await screen.findByText('Confirmed'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admission/leads/51/confirm'))
    expect(screen.getAllByText('Not coming')).toHaveLength(2)   // the selected and the waiting one
    fireEvent.click(screen.getAllByText('Not coming')[1])
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admission/leads/52/decline'))
    fireEvent.click(screen.getAllByText('Admit')[0])
    // D335 FAF.2: the full admission form, then saving admits
    const admit = await screen.findByTestId('lead-admit')
    await waitFor(() => expect(admit.querySelector('[name="lead_batch"] option[value="9"]')).not.toBeNull())
    fireEvent.change(admit.querySelector('[name="lead_batch"]'), { target: { value: '9' } })
    fireEvent.change(within(admit).getByLabelText('Gender'), { target: { value: 'male' } })
    fireEvent.change(within(admit).getByLabelText('Religion'), { target: { value: 'islam' } })
    fireEvent.click(within(admit).getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admission/leads/51/admit', expect.any(FormData), expect.anything()))
    expect(api.post.mock.calls.find(c => c[0] === '/admission/leads/51/admit')[1].get('batch_ids[0]')).toBe('9')
    fireEvent.click(screen.getByText('Send result SMS'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/admission/cycles/7/result-sms'))
  })

  it('keeps Latin digits (docs/I18N.md 3.4) and shows a green selected badge on the public record', async () => {
    await i18n.changeLanguage('bn')
    api.get.mockResolvedValue({ data: { data: { cycle: { id: 7, name: 'ষষ্ঠ', status: 'listing', mode: 'merit' },
      draw: null, applicants: [], list: [{ rank: 1, application_no: 'A30-BBBBB', list_status: 'selected', marks: '82.00' }, { rank: 2, application_no: 'A30-AAAAA', list_status: 'waiting', marks: '78.00' }] } } })
    wrap(<AdmissionTransparency id={7} />)
    const list = await screen.findByTestId('public-list')
    expect(list).toHaveTextContent('1. A30-BBBBB · 82')   // Latin digits in every language, as the I18N spec says
    expect(list.querySelector('[data-status="list_selected"]').className).toContain('bg-green-100')
    expect(list.querySelector('[data-status="list_waiting"]').className).toContain('bg-amber-100')
  })
})
