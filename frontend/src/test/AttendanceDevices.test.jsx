import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, within } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import AttendanceDevices from '../pages/devices/AttendanceDevices'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn() }, bindAuthStore: () => {} }))
const wrap = (el) => render(<QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter>{el}</MemoryRouter></QueryClientProvider>)
const device = { id: 3, name: 'Main gate', kind: 'rfid', location: 'Gate 1', key_id: 'dev_abc', utc_offset_minutes: 360, status: 'active', last_seen_at: null }
const card = { id: 1, person_type: 'student', person_id: 11, person_name: 'Rafi', person_code: 'S-1', kind: 'rfid', value: '04A1B2C3', is_active: true }
const punches = { data: [{ id: 9, device: 'Main gate', credential: 'UNK', punched_at: '2026-11-16 08:05:00', direction: 'auto', status: 'unmatched', person_type: null, person_id: null, person_name: null }],
  meta: { silent_devices: [{ id: 3, name: 'Main gate', last_seen_at: null }], unmatched: 1 } }

// D249 ADV.3: devices (secret shown once), cards (bound by student / employee ID, import errors by row), punches (unknown card -> who)
describe('attendance devices pages (D249 ADV.3)', () => {
  beforeEach(() => {
    api.get.mockReset(); api.post.mockReset()
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {}, openConfirm: (c) => c.onConfirm() })
    api.get.mockImplementation((u) => Promise.resolve({ data: u === '/device-punches' ? punches : { data: u === '/attendance-devices' ? [device] : [card] } }))
  })

  it('the admin adds a device and sees its secret once; rotating shows the new one', async () => {
    api.post.mockResolvedValue({ data: { data: { ...device, secret: 's3cr3t-once', endpoint: 'https://x.test/api/v1/device/punches', signing: 'X-Signature = hex(...)' } } })
    wrap(<AttendanceDevices mode="admin" />)
    expect(await screen.findByTestId('device-list')).toHaveTextContent('dev_abc')
    const form = screen.getByTestId('device-form')
    fireEvent.change(within(form).getByLabelText('Device name'), { target: { value: 'Main gate' } })
    fireEvent.click(within(form).getByRole('button', { name: 'Add device' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/attendance-devices', { name: 'Main gate', kind: 'generic', location: null, utc_offset_minutes: 360 }))
    expect(await screen.findByTestId('device-secret')).toHaveTextContent('s3cr3t-once')
    fireEvent.click(screen.getByRole('button', { name: 'I have copied it' }))
    expect(screen.queryByTestId('device-secret')).toBeNull()
    fireEvent.click(screen.getByTestId('device-list').querySelector('[data-action=rotate]'))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/attendance-devices/3/rotate-secret'))
    expect(await screen.findByTestId('device-secret')).toBeInTheDocument()
  })

  it('cards: bind by student ID; an import names the wrong rows', async () => {
    api.post.mockImplementation((u) => u === '/person-credentials/import'
      ? Promise.reject({ response: { data: { error: 'import_failed', errors: [{ row: 3, error: 'No such student' }] } } })
      : Promise.resolve({ data: { data: card } }))
    wrap(<AttendanceDevices mode="admin" />)
    fireEvent.click(await screen.findByRole('tab', { name: 'Cards and IDs' }))
    expect(await screen.findByTestId('card-list')).toHaveTextContent('Rafi')
    const form = screen.getByTestId('card-form')
    fireEvent.change(within(form).getByLabelText('Student ID'), { target: { value: 'S-1' } })
    fireEvent.change(within(form).getByLabelText('Card UID / device user-ID / QR'), { target: { value: '04A1B2C3' } })
    fireEvent.click(within(form).getByRole('button', { name: 'Save' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/person-credentials', { person_type: 'student', person_code: 'S-1', kind: 'rfid', value: '04A1B2C3' }))
    const imp = screen.getByTestId('card-import')
    fireEvent.change(imp.querySelector('input[type=file]'), { target: { files: [new File(['student_id,value'], 'cards.csv')] } })
    fireEvent.click(within(imp).getByRole('button', { name: 'Upload' }))
    expect(await screen.findByTestId('import-errors')).toHaveTextContent('Row 3: No such student')
  })

  it('punches: silent devices, and an unknown card is bound only when the admin says who', async () => {
    api.post.mockResolvedValue({ data: { message: 'Card bound', data: { reprocessed: 1, status: 'processed' } } })
    wrap(<AttendanceDevices mode="admin" />)
    fireEvent.click(await screen.findByRole('tab', { name: 'Punches' }))
    expect(await screen.findByTestId('silent-devices')).toHaveTextContent('Main gate')
    expect(screen.getByTestId('punch-list')).toHaveTextContent('Unknown card')
    fireEvent.click(screen.getByRole('button', { name: 'Who is this?' }))
    const form = screen.getByTestId('assign-form')
    fireEvent.change(within(form).getByLabelText('Who'), { target: { value: 'teacher' } })
    fireEvent.change(within(form).getByLabelText('Employee ID'), { target: { value: 'T-K' } })
    fireEvent.click(within(form).getByRole('button', { name: 'Bind and count' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/device-punches/9/assign', { person_type: 'teacher', person_code: 'T-K' }))
    fireEvent.click(screen.getByRole('button', { name: 'Check unknown cards again' }))
    await waitFor(() => expect(api.post).toHaveBeenCalledWith('/device-punches/reprocess'))
  })

  it('a teacher sees only the cards of students, with no person picker or device tabs', async () => {
    wrap(<AttendanceDevices mode="teacher" />)
    expect(await screen.findByTestId('card-list')).toBeInTheDocument()
    expect(screen.queryByRole('tab')).toBeNull()
    expect(screen.queryByLabelText('Who')).toBeNull()
    expect(api.get).not.toHaveBeenCalledWith('/attendance-devices')
  })
})
