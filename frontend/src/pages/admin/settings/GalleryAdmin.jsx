import { useId, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { ArrowDown, ArrowUp } from 'lucide-react'
import api from '../../../api/axios'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import { useLocale } from '../../../ui/I18nProvider'
import { digits } from '../../../features/cashbook/register'
import StatusBadge from '../../../components/StatusBadge'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import { Input, Textarea } from '../../../components/FormField'
import { shrinkImage } from '../../../features/photo/shrinkImage'
import { useUiStore } from '../../../store/uiStore'

// D364 GAL.1: the "Photo gallery" tab of the website settings - albums, several photos at once, captions, order, show / hide, delete.
// No consent box (D364): only a reminder that a caption with a student's name is public.
const KEY = ['admin', 'site', 'albums']
const TYPES = ['image/jpeg', 'image/png', 'image/webp']
const MAX_MB = 3
const toast = (m, type = 'success') => useUiStore.getState().addToast(m, type)
const errorOf = (e, t) => Object.values(e?.response?.data?.errors ?? {})[0]?.[0] ?? e?.response?.data?.message ?? t('site_admin.save_error')
const moved = (rows, n, by) => { const ids = rows.map(r => r.id); [ids[n], ids[n + by]] = [ids[n + by], ids[n]]; return ids }

function Move({ n, count, onMove, disabled }) {
  const { t } = useTranslation()
  const cls = 'inline-flex h-9 w-9 items-center justify-center rounded-token [border:1px_solid_var(--line)] disabled:opacity-40'
  return (
    <span data-write="1" className="flex gap-1">
      <button type="button" className={cls} disabled={disabled || n === 0} onClick={() => onMove(-1)} aria-label={t('gallery_admin.up')}><ArrowUp aria-hidden="true" className="h-4 w-4" /></button>
      <button type="button" className={cls} disabled={disabled || n === count - 1} onClick={() => onMove(1)} aria-label={t('gallery_admin.down')}><ArrowDown aria-hidden="true" className="h-4 w-4" /></button>
    </span>
  )
}

function Photo({ p, n, count, act, busy, onMove }) {
  const { t } = useTranslation()
  const [caption, setCaption] = useState(p.caption ?? '')
  const remove = () => useUiStore.getState().openConfirm({ title: t('gallery_admin.delete_photo'), description: t('gallery_admin.delete_photo_text'), type: 'danger',
    onConfirm: () => act(() => api.delete(`/admin/site/album-items/${p.id}`), t('site_admin.removed')) })
  return (
    <li className="flex flex-col gap-2 rounded-token p-2 [border:1px_solid_var(--line)]">
      <img src={p.thumb_url} alt={p.caption || t('gallery.photo')} loading="lazy" className="aspect-[4/3] w-full rounded-token object-cover" />
      <Input label={t('gallery_admin.caption')} value={caption} onChange={e => setCaption(e.target.value)} maxLength={255} />
      <div className="flex flex-wrap items-center gap-2">
        {caption !== (p.caption ?? '') && <Button write disabled={busy} onClick={() => act(() => api.put(`/admin/site/album-items/${p.id}`, { caption: caption || null }), t('site_admin.saved'))}>{t('common.save')}</Button>}
        <Move n={n} count={count} onMove={onMove} disabled={busy} />
        <Button variant="danger" disabled={busy} onClick={remove}>{t('site_admin.remove')}</Button>
      </div>
    </li>
  )
}

function Album({ a, n, count, act, busy, onMove, reload }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const id = useId()
  const [open, setOpen] = useState(false)
  const [edit, setEdit] = useState(null)
  const [sending, setSending] = useState(null)
  const [failed, setFailed] = useState([])
  const url = `/admin/site/albums/${a.id}`
  const upload = async (files) => {
    const bad = []
    for (let i = 0; i < files.length; i++) {
      setSending({ done: i, total: files.length })
      const f = files[i]
      if (!TYPES.includes(f.type)) { bad.push(`${f.name}: ${t('upload.wrong_type', { types: 'JPG, PNG, WEBP' })}`); continue }
      try {
        const small = await shrinkImage(f)
        if (small.size > MAX_MB * 1024 * 1024) { bad.push(`${f.name}: ${t('upload.too_big', { max: MAX_MB })}`); continue }
        const body = new FormData(); body.append('photo', small)
        await api.post(`${url}/items`, body)
      } catch (e) { bad.push(`${f.name}: ${errorOf(e, t)}`) }
    }
    setSending(null); setFailed(bad); await reload()
    if (files.length > bad.length) toast(t('gallery_admin.uploaded', { n: digits(files.length - bad.length, locale) }))
  }
  const remove = () => useUiStore.getState().openConfirm({ title: t('gallery_admin.delete_album'), description: t('gallery_admin.delete_album_text', { name: a.title, n: digits(a.items.length, locale) }), type: 'danger',
    onConfirm: () => act(() => api.delete(url), t('site_admin.removed')) })
  return (
    <Card data-testid={`album-${a.id}`}>
      <div className="flex flex-wrap items-center gap-3">
        <div className="min-w-0 basis-full sm:flex-1 sm:basis-0">
          <h3 className="font-semibold" dir="auto">{a.title}</h3>
          <p className="text-sm text-content-muted">{t('gallery.photos', { n: `${digits(a.items.length, locale)}/${digits(a.max, locale)}` })}</p>
        </div>
        <StatusBadge status={a.is_public ? 'active' : 'inactive'} />
        <Move n={n} count={count} onMove={onMove} disabled={busy} />
        <Button variant="secondary" aria-expanded={open} onClick={() => setOpen(o => !o)}>{t(open ? 'common.close' : 'gallery_admin.open')}</Button>
        <Button write variant="secondary" disabled={busy} onClick={() => act(() => api.put(url, { is_public: !a.is_public }), t('site_admin.saved'))}>{t(a.is_public ? 'site_admin.hide' : 'site_admin.show')}</Button>
        <Button variant="danger" disabled={busy || Boolean(sending)} onClick={remove}>{t('site_admin.remove')}</Button>
      </div>
      {open && (
        <div className="mt-4 flex flex-col gap-4">
          {edit ? (
            <form className="flex flex-col gap-3" onSubmit={async e => { e.preventDefault(); if (await act(() => api.put(url, edit), t('site_admin.saved'))) setEdit(null) }}>
              <Input label={t('gallery_admin.name')} value={edit.title} onChange={e => setEdit({ ...edit, title: e.target.value })} maxLength={150} required />
              <Textarea label={t('gallery_admin.description')} value={edit.description} onChange={e => setEdit({ ...edit, description: e.target.value })} rows={2} maxLength={500} />
              <div className="flex gap-2"><Button type="submit" loading={busy} disabled={!edit.title.trim()}>{t('common.save')}</Button><Button variant="secondary" onClick={() => setEdit(null)}>{t('common.cancel')}</Button></div>
            </form>
          ) : (
            <div className="flex flex-wrap items-center gap-3">
              {a.description && <p className="w-full text-sm text-content-muted" dir="auto">{a.description}</p>}
              <Button write variant="secondary" onClick={() => setEdit({ title: a.title, description: a.description ?? '' })}>{t('gallery_admin.edit')}</Button>
            </div>
          )}
          <div data-write="1" className="flex flex-col gap-1">
            <label htmlFor={id} className={`self-start rounded-token bg-primary px-4 py-2 text-sm font-medium text-on-primary ${sending ? 'opacity-60' : 'cursor-pointer'}`}>{t('gallery_admin.add_photos')}</label>
            <input id={id} type="file" multiple accept={TYPES.join(',')} className="sr-only" disabled={Boolean(sending)} onChange={e => { const f = [...e.target.files]; e.target.value = ''; if (f.length) upload(f) }} />
            <p className="text-xs text-content-muted">{t('gallery_admin.photo_hint')}</p>
            <p className="text-sm" role="note">{t('gallery_admin.caption_warning')}</p>
            {sending && <p className="text-sm" role="status">{t('gallery_admin.sending')} {digits(sending.done + 1, locale)} / {digits(sending.total, locale)}</p>}
            {failed.length > 0 && <ul className="text-sm text-danger" role="alert">{failed.map((x, i) => <li key={i} dir="auto">{x}</li>)}</ul>}
          </div>
          {a.items.length === 0 ? <EmptyState title={t('gallery_admin.no_photos')} /> : (
            <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              {a.items.map((p, i) => <Photo key={p.id} p={p} n={i} count={a.items.length} act={act} busy={busy}
                onMove={by => act(() => api.put(`${url}/items/order`, { ids: moved(a.items, i, by) }))} />)}
            </ul>
          )}
        </div>
      )}
    </Card>
  )
}

export default function GalleryAdmin() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [f, setF] = useState({ title: '', description: '' })
  const [busy, setBusy] = useState(false)
  const q = useQuery({ queryKey: KEY, queryFn: () => api.get('/admin/site/albums').then(r => r.data.data) })
  const reload = () => qc.invalidateQueries({ queryKey: KEY })
  const act = async (run, done) => {
    setBusy(true)
    try { await run(); await reload(); if (done) toast(done); return true }
    catch (e) { toast(errorOf(e, t), 'error'); return false } finally { setBusy(false) }
  }
  const add = async (e) => { e.preventDefault(); if (await act(() => api.post('/admin/site/albums', { title: f.title, description: f.description || null }), t('site_admin.saved'))) setF({ title: '', description: '' }) }
  return (
    <div className="flex flex-col gap-4" data-testid="site-gallery-admin">
      <Card data-write="1">
        <form onSubmit={add} className="flex flex-col gap-3" noValidate>
          <h2 className="font-semibold">{t('gallery_admin.new_album')}</h2>
          <p className="text-sm text-content-muted">{t('gallery_admin.intro')}</p>
          <Input label={t('gallery_admin.name')} value={f.title} onChange={e => setF({ ...f, title: e.target.value })} maxLength={150} required />
          <Textarea label={t('gallery_admin.description')} value={f.description} onChange={e => setF({ ...f, description: e.target.value })} rows={2} maxLength={500} />
          <div><Button type="submit" loading={busy} disabled={!f.title.trim()}>{t('gallery_admin.create')}</Button></div>
        </form>
      </Card>
      {q.isPending ? <Loader type="skeleton" rows={3} /> : q.isError ? <ErrorState onRetry={() => q.refetch()} />
        : !q.data.length ? <EmptyState title={t('gallery_admin.none')} />
          : q.data.map((a, n) => <Album key={a.id} a={a} n={n} count={q.data.length} act={act} busy={busy} reload={reload} onMove={by => act(() => api.put('/admin/site/albums/order', { ids: moved(q.data, n, by) }))} />)}
    </div>
  )
}
