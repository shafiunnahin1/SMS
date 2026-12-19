import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { ArrowUp, ArrowDown } from 'lucide-react'
import Modal from '../../ui/variants/Modal'
import Button from '../../components/Button'
import DirIcon from '../../components/DirIcon'
import { STAGE, OUT, MIN_ZOOM, placement, rectOf } from './photoMath'

// D354 PHOTO.1: place a profile photo in the circle - zoom with the slider, move by dragging or with the four buttons - and save the
// square picture as placed (opened afresh for each photo: the caller keys it by the photo) (the browser cuts it; no package, nothing new stored). `src` is a picked file or the saved photo's address.
const STEP = 12

export default function PhotoPositioner({ open, src, onClose, onDone }) {
  const { t } = useTranslation()
  const [url, setUrl] = useState(null)
  const [img, setImg] = useState(null)
  const [failed, setFailed] = useState(false)
  const [zoom, setZoom] = useState(1)
  const [off, setOff] = useState({ x: 0, y: 0 })
  const drag = useRef(null)

  useEffect(() => {
    if (!open || !src) return undefined
    let gone = false; let made = null
    const take = (blob) => { made = URL.createObjectURL(blob); if (!gone) setUrl(made) }
    if (src instanceof Blob) take(src)
    else fetch(src, { credentials: 'include' }).then(r => (r.ok ? r.blob() : Promise.reject(new Error('photo')))).then(take).catch(() => !gone && setFailed(true))
    return () => { gone = true; if (made) URL.revokeObjectURL(made) }
  }, [open, src])

  const p = img ? placement(img.naturalWidth, img.naturalHeight, zoom, off.x, off.y) : null
  const move = (dx, dy) => p && setOff({ x: p.x + dx, y: p.y + dy })
  const rtl = typeof document !== 'undefined' && document.documentElement.dir === 'rtl'
  const side = (sign) => move((rtl ? -sign : sign) * STEP, 0)   // the arrow mirrors in RTL, and so does its move

  const save = () => {
    const c = document.createElement('canvas'); c.width = OUT; c.height = OUT
    const g = c.getContext('2d')
    g.fillStyle = 'white'; g.fillRect(0, 0, OUT, OUT)   // the edge left when zoomed out
    g.drawImage(img, ...rectOf(p))
    // PNG: the live server's image library reads PNG (its JPEG support is missing - DECISIONS 2026-12-19 PHOTO.1)
    c.toBlob(b => b && onDone(new File([b], 'photo.png', { type: 'image/png' })), 'image/png')
  }

  return (
    <Modal open={open} onClose={onClose} title={t('photo.title')}
      actions={<><Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button><Button onClick={save} disabled={!p} data-testid="photo-save">{t('photo.save')}</Button></>}>
      <div className="flex flex-col items-center gap-3" data-testid="photo-positioner">
        <p className="text-sm text-content-muted">{t('photo.hint')}</p>
        <div className="relative overflow-hidden rounded-token bg-surface touch-none select-none" style={{ width: STAGE, height: STAGE }}
          onPointerDown={e => { if (!p) return; e.currentTarget.setPointerCapture?.(e.pointerId); drag.current = { px: e.clientX, py: e.clientY, x: p.x, y: p.y } }}
          onPointerMove={e => { const d = drag.current; if (d) setOff({ x: d.x + e.clientX - d.px, y: d.y + e.clientY - d.py }) }}
          onPointerUp={() => { drag.current = null }} onPointerCancel={() => { drag.current = null }}>
          {url && <img src={url} alt="" draggable={false} onLoad={e => setImg(e.currentTarget)} onError={() => setFailed(true)}
            style={p ? { position: 'absolute', left: p.left, top: p.top, width: p.width, height: p.height, maxWidth: 'none' } : { opacity: 0 }} />}
          <div aria-hidden="true" className="pointer-events-none absolute inset-0 rounded-full [box-shadow:0_0_0_999px_rgb(0_0_0/0.45)]" />
          {failed && <p role="alert" className="absolute inset-0 flex items-center justify-center p-4 text-center text-sm text-danger bg-surface">{t('photo.load_failed')}</p>}
        </div>
        <label className="flex w-full max-w-xs flex-col gap-1 text-sm">{t('photo.zoom')}
          <input type="range" min={MIN_ZOOM} max="4" step="0.01" value={zoom} onChange={e => setZoom(Number(e.target.value))} data-testid="photo-zoom" />
        </label>
        <div className="flex gap-2">
          <Button variant="secondary" aria-label={t('photo.up')} onClick={() => move(0, -STEP)}><ArrowUp aria-hidden="true" className="h-4 w-4" /></Button>
          <Button variant="secondary" aria-label={t('photo.down')} onClick={() => move(0, STEP)}><ArrowDown aria-hidden="true" className="h-4 w-4" /></Button>
          <Button variant="secondary" aria-label={t('photo.left')} onClick={() => side(-1)}><DirIcon icon="prev" className="h-4 w-4" /></Button>
          <Button variant="secondary" aria-label={t('photo.right')} onClick={() => side(1)}><DirIcon icon="next" className="h-4 w-4" /></Button>
        </div>
      </div>
    </Modal>
  )
}
