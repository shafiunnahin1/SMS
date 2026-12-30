import { useEffect, useId, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Camera, CheckCircle2, ClipboardPaste, FileText, Link2, Upload, X } from 'lucide-react'
import Button from './Button'
import Ltr from './bidi/Ltr'
import { addArea, useDropStore } from '../features/upload/dropArea'
import { asLink, fetchLink, linkTypes } from '../features/upload/linkFile'
import { useUploadProgress } from '../features/upload/useUploadProgress'
import { useMediaQuery } from '../hooks/useMediaQuery'

const parts = (accept) => (accept ? accept.split(',').map(s => s.trim().toLowerCase()) : null)
const fits = (f, types) => !types || types.some(x => (x.startsWith('.') ? f.name.toLowerCase().endsWith(x) : x.endsWith('/*') ? f.type.startsWith(x.slice(0, -1)) : f.type === x))
// "image/jpeg,.pdf" -> "JPEG, PDF"
const names = (accept, t) => [...new Set((parts(accept) ?? ['*']).filter(x => x !== 'text/plain').map(x => (x === 'image/*' ? t('upload.pictures') : x.replace(/^\.|^[a-z]+\/(?!\*)/g, '').toUpperCase())))].join(', ')
const size = (n) => (n >= 1024 * 1024 ? `${(n / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(n / 1024))} KB`)

// docs/design/component-library.md "FileUpload" + D394 (1) UPL.1: one area to choose, drop or paste a file; the whole page takes the drop and
// the paste for it. Two uses:
//   a field of a form - value (File | null), onChange(file), sent / done from useUploadProgress; the form sends it;
//   sent at once      - onUpload(files, config) when a file is chosen; one that was dropped or pasted is shown first and waits for "Upload".
//                       It returns false when the server did not take the file.
// UPL.2: `multiple` takes and gives a list; `maxSize={null}` = the page checks the size itself; `hint` replaces the line of types and size;
// `onWrong(text)` tells a refusal in the page's own way; `working` = a text while the page itself reads the file; `camera` ("user" | "environment")
// adds a button that opens a phone's camera; `compact` = one line; `checkType={false}` = the page tells
// which of many files it refused; `link={false}` = no file from a link (UPL.3); `area` = its name in "where should the file go?"; `inputProps` go to the input.
// Size and type are checked here for a quick message only - the server validates again (it is the authority).
export default function FileUpload({ accept, maxSize = 2, multiple = false, onUpload, preview = false, label, value = null, onChange, name, required, sent = null, done = null, error, hint, onWrong, working = null, camera, compact = false, area, inputProps, checkType = true, link = true }) {
  const { t } = useTranslation()
  const id = useId()
  const root = useRef(null)
  const [wrong, setWrong] = useState(null)
  const [waiting, setWaiting] = useState(null)   // dropped or pasted, not sent yet
  const [urls, setUrls] = useState([])
  const own = useUploadProgress()
  const [fetching, setFetching] = useState(false)
  const [typing, setTyping] = useState(null)      // the link being typed, null = the box is closed
  const stop = useRef(null)
  const over = useDropStore(s => s.target === id)
  const touch = useMediaQuery('(pointer: coarse)')
  const now = onUpload ? own : { sent, done }
  const sending = now.sent !== null
  const reading = fetching ? t('upload.fetching') : working
  const busy = sending || Boolean(reading)
  const shown = onUpload ? waiting : Array.isArray(value) ? (value.length ? value : null) : value && [value]

  const send = (files) => { setWaiting(null); return own.track(files.length > 1 ? { name: t('upload.files', { n: files.length }) } : files[0], config => onUpload(files, config)).catch(() => {}) }   // the page or the interceptor tells why
  const take = (files, picked, linked) => {
    if ((busy && !linked) || !files.length) return undefined
    const refuse = (text) => (onWrong ? onWrong(text) : setWrong(text))
    if (!multiple && files.length > 1) return refuse(t('upload.only_one'))
    if (maxSize && files.some(f => f.size > maxSize * 1024 * 1024)) return refuse(t('upload.too_big', { max: maxSize }))
    if (checkType && files.some(f => !fits(f, parts(accept)))) return refuse(t('upload.wrong_type', { types: names(accept, t) }))
    setWrong(null)
    if (preview) setUrls(files.filter(f => f.type.startsWith('image/')).map(f => URL.createObjectURL(f)))
    if (!onUpload) return onChange?.(multiple ? files : files[0])
    return picked ? send(files) : setWaiting(files)
  }
  // the file a link brings is only shown, like a dropped one; the person sends it
  const fromLink = async (text) => {
    if (busy) return
    const url = asLink(text)
    if (!url) { setWrong(t('upload.link_wrong')); return }
    setWrong(null); setFetching(true)
    const mine = stop.current = new AbortController()
    try {
      const file = await fetchLink(url, accept, maxSize, mine.signal)
      if (mine.signal.aborted) return
      setTyping(null); latest.current.take([file], false, true)
    } catch (e) { if (!mine.signal.aborted) setWrong(e.message || t('upload.link_failed')) }
    finally { if (!mine.signal.aborted) setFetching(false) }
  }
  const latest = useRef({ take, fromLink })
  useEffect(() => { latest.current = { take, fromLink } })
  useEffect(() => () => stop.current?.abort(), [])
  const linkable = link && linkTypes(accept).length > 0
  const heading = area ?? label ?? t('upload.file')
  useEffect(() => addArea(id, { el: root.current, label: heading, take: files => latest.current.take(files), link: linkable ? url => latest.current.fromLink(url) : null }), [id, heading, linkable])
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
  const title = sending ? t('upload.sending', { n: now.sent }) : reading ? reading : shown ? shown.map(f => f.name).join(', ') : now.done ? t('upload.done', { name: now.done }) : t('upload.choose')
  return (
    <div ref={root} data-write="1" data-upload={sending ? 'sending' : busy ? 'working' : shown ? 'chosen' : now.done ? 'done' : 'empty'} className="relative flex w-full min-w-0 flex-col gap-2">
      <input {...inputProps} id={id} type="file" name={name} accept={accept} multiple={multiple} required={required && !shown} disabled={busy} className="peer sr-only"
        aria-label={label ?? heading} aria-describedby={`${id}-state`} aria-invalid={Boolean(wrong ?? error)} onChange={e => { const files = [...e.target.files]; e.target.value = ''; take(files, true) }} />
      <label htmlFor={id} className={`${compact ? 'grid grid-cols-[auto_minmax(0,1fr)] items-center gap-x-2 px-3 py-2 text-start' : 'flex flex-col items-center justify-center gap-1 p-density text-center'} rounded-token motion-safe:transition-colors [border:2px_dashed_var(--line)] peer-focus-visible:ring-2 peer-focus-visible:ring-primary-fg ${busy ? 'cursor-progress' : 'cursor-pointer'} ${over || shown ? 'bg-primary-soft' : 'bg-surface'}`}>
        <Icon aria-hidden="true" className={`${compact ? 'row-span-3 h-5 w-5' : 'h-6 w-6'} motion-safe:transition-transform ${over ? 'motion-safe:-translate-y-1' : ''} ${shown || busy || now.done ? 'text-primary-fg' : 'text-content-muted'}`} />
        {label && <span className="text-sm font-medium">{label}</span>}
        <span id={`${id}-state`} className="max-w-full break-all text-sm" dir="auto" role={!busy && now.done ? 'status' : undefined}>{title}</span>
        <span className="text-xs text-content-muted">{shown ? <><Ltr>{size(shown.reduce((n, f) => n + f.size, 0))}</Ltr> · {t('upload.change')}</> : hint ?? (maxSize ? t('upload.limits', { types: names(accept, t), max: maxSize }) : names(accept, t))}</span>
      </label>
      {sending && (
        <div role="progressbar" aria-label={heading} aria-valuemin={0} aria-valuemax={100} aria-valuenow={now.sent} className="h-2 overflow-hidden rounded-full bg-surface-muted">
          <div className="h-full bg-primary motion-safe:transition-all" style={{ width: `${now.sent}%` }} />
        </div>
      )}
      {!busy && (shown || linkable || (touch && (camera || navigator.clipboard?.read))) && (
        <div className="flex flex-wrap justify-center gap-2">
          {onUpload && waiting && <Button onClick={() => send(waiting)} data-action="upload"><Upload aria-hidden="true" className="h-4 w-4" />{t('upload.send')}</Button>}
          {shown && <Button variant="ghost" onClick={clear} data-action="remove-file"><X aria-hidden="true" className="h-4 w-4" />{t('upload.remove')}</Button>}
          {!shown && linkable && typing === null && <Button variant="ghost" onClick={() => setTyping('')} data-action="link"><Link2 aria-hidden="true" className="h-4 w-4" />{t('upload.link')}</Button>}
          {!shown && typing !== null && (
            <div className="flex w-full flex-wrap gap-2">
              <input type="url" dir="ltr" autoFocus value={typing} onChange={e => setTyping(e.target.value)} placeholder="https://" aria-label={t('upload.link_label')} maxLength={2000} data-action="link-url"
                onKeyDown={e => { if (e.key === 'Enter') { e.preventDefault(); fromLink(typing) } }}
                className="h-10 min-w-0 flex-1 basis-40 rounded-token bg-surface px-3 text-sm text-content [border:1px_solid_var(--line)]" />
              <Button variant="secondary" disabled={!typing.trim()} onClick={() => fromLink(typing)} data-action="link-get">{t('upload.link_get')}</Button>
              <Button variant="ghost" onClick={() => { setTyping(null); setWrong(null) }}>{t('common.cancel')}</Button>
            </div>)}
          {!shown && touch && camera && (
            <label className="inline-flex h-10 cursor-pointer items-center gap-2 rounded-token px-4 text-sm font-medium text-primary-fg focus-within:ring-2 focus-within:ring-primary-fg">
              <Camera aria-hidden="true" className="h-4 w-4" />{t('upload.camera')}
              <input type="file" accept="image/*" capture={camera} className="sr-only" data-action="camera" onChange={e => { const files = [...e.target.files]; e.target.value = ''; take(files, true) }} />
            </label>)}
          {!shown && touch && navigator.clipboard?.read && <Button variant="ghost" onClick={paste} data-action="paste"><ClipboardPaste aria-hidden="true" className="h-4 w-4" />{t('upload.paste')}</Button>}
        </div>
      )}
      {(wrong ?? error) && <p role="alert" className="text-xs text-red-600">{wrong ?? error}</p>}
      {urls.length > 0 && <div className="flex flex-wrap gap-2">{urls.map(u => <img key={u} src={u} alt="" className="h-16 w-16 object-cover rounded-token" />)}</div>}
    </div>
  )
}
