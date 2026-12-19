import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import i18n from '../i18n'
import PhotoField from '../features/photo/PhotoField'
import { placement, cutOf, STAGE } from '../features/photo/photoMath'

// D354 PHOTO.1: the photo is placed in the circle (zoom, move) and the square as placed is what gets saved. Synthetic data only.
describe('photo placement maths (D354 PHOTO.1)', () => {
  it('fills the stage, keeps the circle covered whatever the move, and cuts the matching square', () => {
    const p = placement(800, 400, 1, 0, 0)                     // wide photo: height fills, centred
    expect(p.scale).toBeCloseTo(STAGE / 400)
    expect(p.top).toBe(0)
    expect(p.left).toBeCloseTo((STAGE - 800 * p.scale) / 2)
    expect(cutOf(p).map(Math.round)).toEqual([200, 0, 400])    // the middle square
    const far = placement(800, 400, 1, 9999, -9999)            // pushed too far: stopped at the edge
    expect(far.left).toBe(0)
    expect(far.top).toBe(0)
    const z = placement(400, 400, 2, -64, 0)                   // zoomed twice and moved left
    expect(cutOf(z).map(Math.round)).toEqual([150, 100, 200])
  })
})

describe('photo field (D354 PHOTO.1)', () => {
  beforeEach(() => {
    i18n.changeLanguage('en')
    globalThis.URL.createObjectURL = vi.fn(() => 'blob:fixture')
    globalThis.URL.revokeObjectURL = vi.fn()
    HTMLCanvasElement.prototype.getContext = vi.fn(() => ({ drawImage: vi.fn() }))
    HTMLCanvasElement.prototype.toBlob = function (cb) { cb(new Blob(['x'], { type: 'image/jpeg' })) }
  })

  it('a chosen photo opens in the circle first; "keep it" hands over a square JPG', async () => {
    const onPicked = vi.fn()
    render(<PhotoField onPicked={onPicked} />)
    expect(screen.queryByRole('dialog')).toBeNull()
    fireEvent.change(document.querySelector('input[data-action="photo"]'), { target: { files: [new File(['a'], 'me.png', { type: 'image/png' })] } })
    const dialog = await screen.findByRole('dialog')
    expect(dialog).toHaveTextContent('Place the photo in the circle')
    const img = dialog.querySelector('img')
    Object.defineProperty(img, 'naturalWidth', { value: 600 }); Object.defineProperty(img, 'naturalHeight', { value: 800 })
    fireEvent.load(img)
    fireEvent.change(screen.getByTestId('photo-zoom'), { target: { value: '2' } })
    fireEvent.click(screen.getByRole('button', { name: 'Up' }))
    fireEvent.click(screen.getByTestId('photo-save'))
    await waitFor(() => expect(onPicked).toHaveBeenCalledTimes(1))
    const f = onPicked.mock.calls[0][0]
    expect([f.type, f.name]).toEqual(['image/jpeg', 'photo.jpg'])
    expect(screen.queryByRole('dialog')).toBeNull()
  })

  it('a saved photo can be placed again; a wrong file type is refused before anything opens', async () => {
    globalThis.fetch = vi.fn(() => Promise.resolve({ ok: true, blob: () => Promise.resolve(new Blob(['x'], { type: 'image/jpeg' })) }))
    render(<PhotoField currentUrl="/storage/fixture.jpg" onPicked={vi.fn()} />)
    fireEvent.change(document.querySelector('input[data-action="photo"]'), { target: { files: [new File(['a'], 'x.gif', { type: 'image/gif' })] } })
    expect(screen.getByRole('alert')).toBeInTheDocument()
    expect(screen.queryByRole('dialog')).toBeNull()
    fireEvent.click(screen.getByRole('button', { name: "Change the photo's position" }))
    await screen.findByRole('dialog')
    expect(globalThis.fetch).toHaveBeenCalledWith('/storage/fixture.jpg', { credentials: 'include' })
  })
})
