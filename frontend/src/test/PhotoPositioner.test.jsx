import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, screen, fireEvent, waitFor } from '@testing-library/react'
import i18n from '../i18n'
import PhotoField from '../features/photo/PhotoField'
vi.mock('../features/qb/omrSheet', () => ({ heicToJpeg: vi.fn(async () => new Blob(['j'], { type: 'image/jpeg' })) }))
import { heicToJpeg } from '../features/qb/omrSheet'
import { placement, rectOf, STAGE, MIN_ZOOM } from '../features/photo/photoMath'

// D354 PHOTO.1: the photo is placed in the circle (zoom, move) and the square as placed is what gets saved. Synthetic data only.
describe('photo placement maths (D354 PHOTO.1)', () => {
  it('fills the stage, keeps the circle covered when zoomed in, and draws the matching square', () => {
    const p = placement(800, 400, 1, 0, 0)                     // wide photo: height fills, centred
    expect(p.scale).toBeCloseTo(STAGE / 400)
    expect(p.top).toBe(0)
    expect(p.left).toBeCloseTo((STAGE - 800 * p.scale) / 2)
    expect(rectOf(p).map(Math.round)).toEqual([-256, 0, 1024, 512])
    const far = placement(800, 400, 1, 9999, -9999)            // pushed too far: stopped at the edge
    expect([far.left, far.top]).toEqual([0, 0])
  })

  it('zooms out below 1: the whole photo sits inside with an edge and can still be moved (owner 2026-12-19)', () => {
    const z = placement(400, 400, 0.5, 0, 0)                   // a saved square photo, half size
    expect([z.left, z.top, z.width]).toEqual([64, 64, 128])
    const moved = placement(400, 400, 0.5, -30, 20)
    expect([moved.left, moved.top]).toEqual([34, 84])
    expect(placement(400, 400, 0.5, -999, 999)).toMatchObject({ left: 0, top: 128 })   // stays inside the stage
    expect(rectOf(z)).toEqual([128, 128, 256, 256])
    expect(MIN_ZOOM).toBeLessThan(1)
  })
})

describe('photo field (D354 PHOTO.1)', () => {
  beforeEach(() => {
    i18n.changeLanguage('en')
    globalThis.URL.createObjectURL = vi.fn(() => 'blob:fixture')
    globalThis.URL.revokeObjectURL = vi.fn()
    HTMLCanvasElement.prototype.getContext = vi.fn(() => ({ drawImage: vi.fn(), fillRect: vi.fn() }))
    HTMLCanvasElement.prototype.toBlob = function (cb) { cb(new Blob(['x'], { type: 'image/png' })) }
  })

  it('a chosen photo opens in the circle first; "keep it" hands over a square PNG (the live server reads PNG)', async () => {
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
    expect([f.type, f.name]).toEqual(['image/png', 'photo.png'])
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

  it('an iPhone HEIC photo is turned into JPEG first, then opens in the circle (owner 2026-12-19)', async () => {
    render(<PhotoField onPicked={vi.fn()} />)
    expect(document.querySelector('input[data-action="photo"]').getAttribute('accept')).toContain('.heic')
    fireEvent.change(document.querySelector('input[data-action="photo"]'), { target: { files: [new File(['h'], 'IMG_0001.HEIC', { type: '' })] } })
    await screen.findByRole('dialog')
    expect(heicToJpeg).toHaveBeenCalledTimes(1)
  })
})
