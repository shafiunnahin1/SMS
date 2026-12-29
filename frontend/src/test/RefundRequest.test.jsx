import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import '../i18n'
import i18n from 'i18next'
import RefundRequest from '../features/r3/RefundRequest'
import api from '../api/axios'
import { PLATFORM } from '../features/legal/legalSource'
import PoweredBy from '../layouts/parts/PoweredBy'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: vi.fn() }))
const line = (id, left, more = {}) => ({ fee_payment_id: id, student_id: 7, student_name: 'Student A', category: 'Monthly fee', month: '2026-10', receipt_no: 'R-1', paid_amount: '100.00', refundable_amount: left, online: false, ...more })

describe('refund request (R3.3)', () => {
  beforeEach(() => { vi.clearAllMocks(); i18n.changeLanguage('en') })
  const find = async (lines) => {
    api.get.mockResolvedValue({ data: { data: lines } })
    const onSaved = vi.fn()
    render(<RefundRequest onClose={() => {}} onSaved={onSaved} />)
    fireEvent.change(screen.getByLabelText(/Receipt/), { target: { value: ' R-1 ' } })
    fireEvent.click(screen.getByRole('button', { name: 'Find receipt' }))
    await screen.findByText('Student A')
    expect(api.get).toHaveBeenCalledWith('/fee-refunds/refundable', { params: { receipt_no: 'R-1' } })
    return onSaved
  }

  it('sends only the lines with an amount, with one key', async () => {
    const onSaved = await find([line(1, '100.00'), line(2, '50.00', { category: 'Exam fee' })])
    api.post.mockRejectedValueOnce({ response: { status: 422, data: { message: 'Refused by server' } } }).mockResolvedValueOnce({ data: {} })
    fireEvent.change(screen.getByLabelText(/Give back: Exam fee/), { target: { value: '20.50' } })
    fireEvent.change(screen.getByLabelText('Reason'), { target: { value: 'Taken twice' } })
    fireEvent.click(screen.getByRole('button', { name: 'Send request' }))
    expect(await screen.findByRole('alert')).toHaveTextContent('Refused by server')
    fireEvent.click(screen.getByRole('button', { name: 'Send request' }))
    await waitFor(() => expect(onSaved).toHaveBeenCalled())
    const [a, b] = api.post.mock.calls.map(c => c[1])
    expect(a).toMatchObject({ student_id: 7, original_receipt_no: 'R-1', reason: 'Taken twice', method: 'cash', refund_lines: [{ fee_payment_id: 2, amount: '20.50' }] })
    expect(b.request_key).toBe(a.request_key)
  })

  it('refuses more than what is left, and says when nothing is left', async () => {
    await find([line(1, '30.00')])
    fireEvent.change(screen.getByLabelText(/Give back/), { target: { value: '30.01' } })
    fireEvent.change(screen.getByLabelText('Reason'), { target: { value: 'x' } })
    fireEvent.click(screen.getByRole('button', { name: 'Send request' }))
    expect(await screen.findByText('Not more than the refundable amount.')).toBeInTheDocument()
    expect(api.post).not.toHaveBeenCalled()
  })

  it('has no form for a receipt paid online', async () => {
    await find([line(1, '0.00', { online: true })])
    expect(screen.getByText('Nothing on this receipt can be refunded.')).toBeInTheDocument()
    expect(screen.queryByRole('button', { name: 'Send request' })).toBeNull()
  })

  it('the footer names the platform, not on a white-label site', () => {
    const { rerender, container } = render(<PoweredBy theme={{}} />)
    expect(screen.getByText(`Powered by ${PLATFORM}`)).toBeInTheDocument()
    expect(PLATFORM).toBe('SN-LMS')
    rerender(<PoweredBy theme={{ white_label: true }} />)
    expect(container).toBeEmptyDOMElement()
  })
})
