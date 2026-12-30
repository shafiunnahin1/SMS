import { useEffect, useId, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { CheckCircle2, ClipboardPaste, FileText, Upload, X } from 'lucide-react'
import Button from './Button'
import Ltr from './bidi/Ltr'
import { addArea, useDropStore } from '../features/upload/dropArea'
import { useUploadProgress } from '../features/upload/useUploadProgress'
import { useMediaQuery } from '../hooks/useMediaQuery'

const parts = (accept) => (accept ? accept.split(',').map(s => s.trim().toLowerCase()) : null)
const fits = (f, types) => !types || types.some(x => (x.startsWith('.') ? f.name.toLowerCase().endsWith(x) : x.endsWith('/*') ? f.type.startsWith(x.slice(0, -1)) : f.type === x))
// "image/jpeg,.pdf" -> "JPEG, PDF"
const names = (accept) => [...new Set((parts(accept) ?? ['*']).map(x => x.replace(/^\.|^[a-z]+\/(?!\*)/g, '').toUpperCase()))].join(', ')
const size = (n) => (n >= 1024 * 1024 ? `${(n / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`)

// docs/design/component-library.md "FileUpload" + D394 (1) UPL.1: one area to choose, drop or paste a file; the whole page takes the drop and
// the paste for it. Two uses:
//   a field of a form - value (File | null), onChange(file), sent / done from useUploadProgress; the form sends it;
//   sent at once      - onUpload(files, config) when a file is chosen; one that was dropped or pasted is shown first and waits for "Upload".
//                       It returns false when the server did not take the file.
// Size and type are checked here for a quick message only - the server validates again (it is the authority).
export default function FileUpload({ accept, maxSize = 2, multiple = false, onUpload, preview = false, label, value = null, onChange, name, required, sent = null, done = null, error }) {
  const { t } = useTranslation()
  const id = useId()
  const root = useRef(null)
  const [wrong, setWrong] = useState(null)
  const [waiting, setWaiting] = useState(null)   // dropped or pasted, not sent yet
  const [urls, setUrls] = useState([])
  const own = useUploadProgress()
  const over = useDropStore(s => s.target === id)
  const touch = useMediaQuery('(pointer: coarse)')
  const now = onUpload ? own : { sent, done }
  const busy = now.sent !== null
  const shown = onUpload ? waiting : value && [value]

  const send = (files) => { setWaiting(null); return own.track(files[0], config => onUpload(files, config)).catch(() => {}) }   // the page or the interceptor tells why
  const take = (files, picked) => {
    if (busy || !files.length) return undefined
    if (!multiple && files.length > 1) return setWrong(t('upload.only_one'))
    if (files.some(f => f.size > maxSize * 1024 * 1024)) return setWrong(t('upload.too_big', { max: maxSize }))
    if (files.some(f => !fits(f, parts(accept)))) return setWrong(t('upload.wrong_type', { types: names(accept) }))
    setWrong(null)
    if (preview) setUrls(files.filter(f => f.type.startsWith('image/')).map(f => URL.createObjectURL(f)))
    if (!onUpload) return onChange?.(files[0])
    return picked ? send(files) : setWaiting(files)
  }
  const latest = useRef(take)
  useEffect(() => { latest.current = take })
  const heading = label ?? t('upload.file')
  useEffect(() => addArea(id, { el: root.current, label: heading, take: files => latest.current(files) }), [id, heading])
  useEffect(() => () => urls.forEach(u => URL.revokeObjectURL?.(u)), [urls])

  const clear = () => { setWrong(null); setUrls([]); if (onUpload) setWaiting(null); else onChange?.(null) }
  const paste = async () => {
    try {
      for (const item of await navigator.clipboard.read()) {
        const type = item.types.find(x => !x.startsWith('text/'))
        if (type) return take([new File([await item.getType(type)], `pasted.${type.split('/')[1]}`, { type })])
      }
      setWrong(t('upload.nothing_to_paste'))
    } catch { setWrong(t('upload.nothing_to_paste')) }
    return undefined
  }
  const Icon = now.done && !shown ? CheckCircle2 : shown || busy ? FileText : Upload
  const title = busy ? t('upload.sending', { n: now.sent }) : shown ? shown.map(f => f.name).join(', ') : now.done ? t('upload.done', { name: now.done }) : t('upload.choose')
  return (
    <div ref={root} data-write="1" data-upload={busy ? 'sending' : shown ? 'chosen' : now.done ? 'done' : 'empty'} className="relative flex flex-col gap-2">
      <input id={id} type="file" name={name} accept={accept} multiple={multiple} required={required && !shown} disabled={busy} className="peer sr-only"
        aria-invalid={Boolean(wrong ?? error)} onChange={e => { const files = [...e.target.files]; e.target.value = ''; take(files, true) }} />
      <label htmlFor={id} className={`flex flex-col items-center justify-center gap-1 rounded-token p-density text-center motion-safe:transition-colors [border:2px_dashed_var(--line)] peer-focus-visible:ring-2 peer-focus-visible:ring-primary-fg ${busy ? 'cursor-progress' : 'cursor-pointer'} ${over || shown ? 'bg-primary-soft' : 'bg-surface'}`}>
        <Icon aria-hidden="true" className={`h-6 w-6 motion-safe:transition-transform ${over ? 'motion-safe:-translate-y-1' : ''} ${shown || busy || now.done ? 'text-primary-fg' : 'text-content-muted'}`} />
        {label && <span className="text-sm font-medium">{label}</span>}
        <span className="max-w-full break-all text-sm" dir="auto" role={!busy && now.done ? 'status' : undefined}>{title}</span>
        <span className="text-xs text-content-muted">{shown ? <><Ltr>{size(shown.reduce((n, f) => n + f.size, 0))}</Ltr> · {t('upload.change')}</> : t('upload.limits', { types: names(accept), max: maxSize })}</span>
      </label>
      {busy && (
        <div role="progressbar" aria-label={heading} aria-valuemin={0} aria-valuemax={100} aria-valuenow={now.sent} className="h-2 overflow-hidden rounded-full bg-surface-muted">
          <div className="h-full bg-primary motion-safe:transition-all" style={{ width: `${now.sent}%` }} />
        </div>
      )}
      {!busy && (shown || (touch && navigator.clipboard?.read)) && (
        <div className="flex flex-wrap justify-center gap-2">
          {onUpload && waiting && <Button onClick={() => send(waiting)} data-action="upload"><Upload aria-hidden="true" className="h-4 w-4" />{t('upload.send')}</Button>}
          {shown && <Button variant="ghost" onClick={clear} data-action="remove-file"><X aria-hidden="true" className="h-4 w-4" />{t('upload.remove')}</Button>}
          {!shown && <Button variant="ghost" onClick={paste} data-action="paste"><ClipboardPaste aria-hidden="true" className="h-4 w-4" />{t('upload.paste')}</Button>}
        </div>
      )}
      {(wrong ?? error) && <p role="alert" className="text-xs text-red-600">{wrong ?? error}</p>}
      {urls.length > 0 && <div className="flex flex-wrap gap-2">{urls.map(u => <img key={u} src={u} alt="" className="h-16 w-16 object-cover rounded-token" />)}</div>}
    </div>
  )
}
