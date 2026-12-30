import { useState } from 'react'
import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor, act } from '@testing-library/react'
import i18n from '../i18n'
import FileUpload from '../components/FileUpload'
import UploadHost from '../features/upload/UploadHost'
import { useUploadProgress } from '../features/upload/useUploadProgress'
import Modal from '../ui/variants/Modal'

const png = (name = 'a.png') => new File(['x'], name, { type: 'image/png' })
const carry = (...files) => ({ dataTransfer: { types: ['Files'], files } })
const copied = (files, types = ['Files']) => ({ clipboardData: { files, types } })
function Field({ label = 'Receipt', onFile = () => {}, ...props }) {
  const [file, setFile] = useState(null)
  return <FileUpload label={label} accept=".png,.pdf" value={file} onChange={f => { setFile(f); onFile(f) }} {...props} />
}

// D394 (1) UPL.1: one area; the whole page takes a dropped or pasted file for it, and nothing is sent by a drop or a paste
describe('upload area (D394 UPL.1)', () => {
  beforeEach(() => { i18n.changeLanguage('en') })

  it('takes a file dropped anywhere on the page, shows it and lets it go again', () => {
    const got = vi.fn()
    render(<><p>Some words</p><Field onFile={got} required name="receipt" /><UploadHost /></>)
    expect(document.querySelector('[name=receipt]')).toBeRequired()
    fireEvent.dragOver(screen.getByText('Some words'), carry())
    expect(screen.getByTestId('drop-here')).toHaveTextContent('Drop it here')
    fireEvent.drop(screen.getByText('Some words'), carry(png()))
    expect(screen.queryByTestId('drop-here')).toBeNull()
    expect(screen.getByText('a.png')).toBeInTheDocument()
    expect(document.querySelector('[name=receipt]')).not.toBeRequired()   // the browser must not ask for a file that is there
    fireEvent.click(screen.getByText('Remove'))
    expect(got.mock.calls.map(([f]) => f?.name ?? null)).toEqual(['a.png', null])
  })

  it('refuses two files, a wrong type and leaves a dragged text alone', () => {
    const got = vi.fn()
    render(<Field onFile={got} />)
    fireEvent.drop(document.body, carry(png(), png('b.png')))
    expect(screen.getByRole('alert')).toHaveTextContent('One file at a time')
    fireEvent.drop(document.body, carry(new File(['x'], 'a.exe')))
    expect(screen.getByRole('alert')).toHaveTextContent('Only PNG, PDF')
    expect(fireEvent.drop(document.body, { dataTransfer: { types: ['text/plain'], files: [] } })).toBe(true)   // not ours
    expect(got).not.toHaveBeenCalled()
  })

  it('takes a pasted file, but words pasted in a text field stay words and a rich text keeps its picture', () => {
    const got = vi.fn()
    render(<><input aria-label="Note" /><div contentEditable suppressContentEditableWarning data-testid="rich" /><Field onFile={got} /></>)
    fireEvent.paste(screen.getByLabelText('Note'), copied([], ['text/plain']))
    fireEvent.paste(screen.getByLabelText('Note'), copied([png()], ['text/plain', 'Files']))
    fireEvent.paste(screen.getByTestId('rich'), copied([png()]))
    expect(got).not.toHaveBeenCalled()
    fireEvent.paste(document.body, copied([png('screen.png')]))
    expect(got).toHaveBeenCalledWith(expect.objectContaining({ name: 'screen.png' }))
  })

  it('asks which area when there are several; one dropped on an area goes there; an open window takes it alone', () => {
    const [a, b, c] = [vi.fn(), vi.fn(), vi.fn()]
    const page = (open) => <><Field label="Photo" onFile={a} /><Field label="Paper" onFile={b} /><Modal open={open} onClose={() => {}} title="Window"><Field label="Inside" onFile={c} /></Modal><UploadHost /></>
    const { rerender } = render(page(false))
    fireEvent.drop(document.body, carry(png()))
    expect([a, b].map(f => f.mock.calls.length)).toEqual([0, 0])
    fireEvent.click(screen.getByRole('button', { name: 'Paper' }))
    expect([a, b].map(f => f.mock.calls.length)).toEqual([0, 1])
    expect(screen.queryByTestId('which-area')).toBeNull()
    fireEvent.drop(screen.getByText('Photo'), carry(png()))
    expect([a, b].map(f => f.mock.calls.length)).toEqual([1, 1])
    rerender(page(true))
    fireEvent.drop(document.body, carry(png()))
    expect([a, b, c].map(f => f.mock.calls.length)).toEqual([1, 1, 1])
  })

  it('Escape closes the question and not the window under it', () => {
    const close = vi.fn()
    render(<><Modal open onClose={close} title="Window"><Field label="One" /><Field label="Two" /></Modal><UploadHost /></>)
    fireEvent.drop(document.body, carry(png()))
    fireEvent.keyDown(screen.getByTestId('which-area'), { key: 'Escape' })
    expect(screen.queryByTestId('which-area')).toBeNull()
    expect(close).not.toHaveBeenCalled()
  })

  it('an area that sends at once shows a dropped file first; the true percentage, then done or not', async () => {
    let end, config
    const send = vi.fn((files, c) => { config = c; return new Promise(r => { end = r }) })
    render(<FileUpload label="Logo" accept=".png" onUpload={send} />)
    fireEvent.drop(document.body, carry(png()))
    expect(send).not.toHaveBeenCalled()
    fireEvent.click(screen.getByText('Upload'))
    expect(send).toHaveBeenCalledTimes(1)
    act(() => config.onUploadProgress({ loaded: 30, total: 120 }))
    expect(screen.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '25')
    fireEvent.drop(document.body, carry(png('b.png')))                    // not while one is on its way
    expect(send).toHaveBeenCalledTimes(1)
    await act(async () => end(true))
    expect(screen.getByRole('status')).toHaveTextContent('Uploaded: a.png')
    fireEvent.change(screen.getByLabelText(/Logo/), { target: { files: [png('c.png')] } })   // chosen on the device: at once, as before
    expect(send).toHaveBeenCalledTimes(2)
    await act(async () => end(false))
    expect(screen.queryByText(/Uploaded/)).toBeNull()
  })

  it('a form shows the progress of its own request and forgets it when the request fails', async () => {
    const calls = []
    function Form() {
      const [file, setFile] = useState(null)
      const { sent, done, track } = useUploadProgress()
      return <><FileUpload value={file} onChange={setFile} sent={sent} done={done} /><button onClick={() => track(file, c => new Promise((ok, no) => calls.push({ c, no }))).catch(() => {})}>Send</button></>
    }
    render(<Form />)
    fireEvent.drop(document.body, carry(png()))
    fireEvent.click(screen.getByText('Send'))
    act(() => calls[0].c.onUploadProgress({ loaded: 1, total: 2 }))
    expect(screen.getByRole('progressbar')).toHaveAttribute('aria-valuenow', '50')
    await act(async () => calls[0].no(new Error('x')))
    expect(screen.queryByRole('progressbar')).toBeNull()
    expect(screen.getByText('a.png')).toBeInTheDocument()                 // still there to send again
  })

  it('a page set to view only takes nothing, and a phone gets a Paste button', async () => {
    const got = vi.fn()
    const { unmount } = render(<div data-readonly="1"><Field onFile={got} /></div>)
    fireEvent.drop(document.body, carry(png()))
    expect(got).not.toHaveBeenCalled()
    unmount()
    vi.stubGlobal('matchMedia', () => ({ matches: true }))
    Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { read: async () => [{ types: ['text/html', 'image/png'], getType: async () => new Blob(['x'], { type: 'image/png' }) }] } })
    try {
      render(<Field onFile={got} />)
      fireEvent.click(screen.getByText('Paste'))
      await waitFor(() => expect(got).toHaveBeenCalledWith(expect.objectContaining({ name: 'pasted.png', type: 'image/png' })))
    } finally { delete navigator.clipboard; vi.unstubAllGlobals() }
  })

  // UPL.2
  it('a list field takes several files; a closed form and a page busy reading take none', () => {
    const got = vi.fn()
    const area = (props, closed = false) => <fieldset disabled={closed}><FileUpload multiple maxSize={null} accept="image/*,.pdf" label="Sheets" onChange={got} {...props} /></fieldset>
    const { rerender } = render(area({ value: [] }, true))
    fireEvent.drop(document.body, carry(png()))
    rerender(area({ value: [], working: 'Reading the photo' }))
    expect(screen.getByText('Reading the photo')).toBeInTheDocument()
    fireEvent.drop(document.body, carry(png()))
    expect(got).not.toHaveBeenCalled()
    rerender(area({ value: [] }))
    expect(screen.getByText('Pictures, PDF')).toBeInTheDocument()
    fireEvent.drop(document.body, carry(png(), png('b.png')))
    expect(got.mock.calls[0][0].map(f => f.name)).toEqual(['a.png', 'b.png'])
    rerender(area({ value: got.mock.calls[0][0] }))
    expect(screen.getByText('a.png, b.png')).toBeInTheDocument()
  })

  it('the page can tell a refusal in its own way; the camera button is for a touch device', () => {
    const [got, no] = [vi.fn(), vi.fn()]
    const { unmount } = render(<Field onFile={got} onWrong={no} camera="user" />)
    fireEvent.drop(document.body, carry(new File(['x'], 'a.exe')))
    expect(no).toHaveBeenCalledWith('Only PNG, PDF')
    expect(screen.queryByRole('alert')).toBeNull()
    expect(document.querySelector('[capture]')).toBeNull()
    unmount()
    vi.stubGlobal('matchMedia', () => ({ matches: true }))
    try {
      render(<Field onFile={got} camera="user" />)
      const camera = document.querySelector('input[capture=user]')
      fireEvent.change(camera, { target: { files: [png('me.png')] } })
      expect(got).toHaveBeenCalledWith(expect.objectContaining({ name: 'me.png' }))
    } finally { vi.unstubAllGlobals() }
  })
})
