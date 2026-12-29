import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { AlarmClock, Bookmark, BookmarkCheck, Check, CheckCheck, Pencil, Plus, Trash2 } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Button from '../../components/Button'
import Card from '../../components/Card'
import { Input } from '../../components/FormField'
import Modal from '../../ui/variants/Modal'
import { useLocale } from '../../ui/I18nProvider'
import { dayOf, dhakaDay, fmtDate, fmtTime } from '../../i18n/format'
import WeekdayBoxes, { dayName, WEEK } from '../../pages/calendar/WeekdayBoxes'

// D387 QBL.1: a student's own named lists of questions, and the questions marked read. `reload` refreshes the page's question list.
export const useStudentLists = () => useQuery({ queryKey: ['qb-study', 'lists'], queryFn: () => api.get('/student/qb/lists').then(r => r.data.data) })

const useSend = (reload) => {
  const { t } = useTranslation()
  const client = useQueryClient()
  const [busy, setBusy] = useState(false)
  const send = async (fn) => {
    setBusy(true)
    try {
      const r = await fn()
      await Promise.all([client.invalidateQueries({ queryKey: ['qb-study', 'lists'] }), reload?.()])
      return r?.data?.data ?? true
    } catch (e) {
      const d = e.response?.data
      useUiStore.getState().addToast(Object.values(d?.errors ?? {})[0]?.[0] ?? d?.message ?? t('qbst.lists.failed'), 'error')
      return null
    } finally { setBusy(false) }
  }
  return [send, busy]
}
const useListName = () => { const { t } = useTranslation(); return (l) => (l.is_favourite ? t('qbst.lists.favourites') : l.name) }

/** D387 QBL.2: when a list is to be read - once, or on weekdays; Bangladesh time */
function ReadingTime({ list, onClose, send, busy }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const now = list.reminder
  const hhmm = now ? new Date(now.at).toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit', timeZone: 'Asia/Dhaka' }) : '20:00'
  const [f, setF] = useState({ weekly: Boolean(now?.days), day: now && !now.days ? dayOf(now.at) : dhakaDay(), time: hhmm, days: now?.days ?? [] })
  const save = async (e) => {
    e.preventDefault()
    if (await send(() => api.put(`/student/qb/lists/${list.id}/reminder`, f.weekly ? { days: f.days, time: f.time } : { at: `${f.day}T${f.time}` }))) onClose()
  }
  const drop = async () => { if (await send(() => api.delete(`/student/qb/lists/${list.id}/reminder`))) onClose() }
  return (
    <form onSubmit={save} className="flex flex-col gap-4" data-testid="qb-reading-time">
      <div className="flex flex-wrap gap-x-6 gap-y-2" role="radiogroup" aria-label={t('qbst.lists.time')}>
        {[false, true].map(w => <label key={String(w)} className="flex min-h-10 items-center gap-2 text-sm"><input type="radio" name="weekly" checked={f.weekly === w} onChange={() => setF({ ...f, weekly: w })} data-weekly={w ? '1' : '0'} />{t(w ? 'qbst.lists.time_weekly' : 'qbst.lists.time_once')}</label>)}
      </div>
      {f.weekly ? <WeekdayBoxes legend={t('qbst.lists.time_days')} days={f.days} locale={locale} onChange={days => setF({ ...f, days })} />
        : <Input label={t('qbst.lists.time_day')} name="day" type="date" ltr min={dhakaDay()} value={f.day} onChange={e => setF({ ...f, day: e.target.value })} />}
      <Input label={t('qbst.lists.time_at')} name="time" type="time" ltr value={f.time} onChange={e => setF({ ...f, time: e.target.value })} hint={t('qbst.lists.time_hint')} />
      <div className="flex flex-wrap justify-end gap-2">
        {now && <Button variant="danger" onClick={drop} disabled={busy} data-action="drop-time">{t('qbst.lists.time_off')}</Button>}
        <Button type="submit" loading={busy} disabled={!f.time || (f.weekly ? !f.days.length : !f.day)} data-action="save-time">{t('common.save')}</Button>
      </div>
    </form>
  )
}

/** the row of lists above the questions, and the chosen list's progress with its buttons */
export function ListBar({ lists, value, onChange, reload }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const nameOf = useListName()
  const [send, busy] = useSend(reload)
  const [timing, setTiming] = useState(false)
  const [form, setForm] = useState(null)                     // null | {id?, name}
  const [undo, setUndo] = useState(null)                     // the marks of the last press on a whole list: {list, ids}
  const at = lists.find(l => l.id === value)
  const save = async (e) => {
    e.preventDefault()
    const done = await send(() => (form.id ? api.put(`/student/qb/lists/${form.id}`, { name: form.name }) : api.post('/student/qb/lists', { name: form.name })))
    if (!done) return
    if (!form.id) onChange(done.id)
    setForm(null)
  }
  const drop = () => useUiStore.getState().openConfirm({ title: t('qbst.lists.delete_title', { name: at.name }), description: t('qbst.lists.delete_text'), type: 'danger', confirmLabel: t('common.delete'),
    onConfirm: async () => { if (await send(() => api.delete(`/student/qb/lists/${at.id}`))) onChange(null) } })
  const markAll = async () => { const r = await send(() => api.post(`/student/qb/lists/${at.id}/read`)); if (r?.marked?.length) setUndo({ list: at.id, ids: r.marked }) }
  const takeBack = async () => { if (await send(() => api.post('/student/qb/reads/undo', { question_ids: undo.ids }))) setUndo(null) }
  const pill = (on) => `inline-flex min-h-10 max-w-60 shrink-0 items-center whitespace-nowrap gap-2 rounded-full px-4 py-1.5 text-sm [border:1px_solid_var(--line)] ${on ? 'bg-primary text-on-primary' : 'bg-surface hover:bg-surface-muted'}`
  return (
    <Card className="flex flex-col gap-2 !px-3 !py-2 shadow-sm lg:!px-5 lg:!py-3" data-testid="qb-lists" data-noprint>
      <h2 className="sr-only">{t('qbst.lists.title')}</h2>
      <div className="flex gap-2 overflow-x-auto lg:flex-wrap" role="group" aria-label={t('qbst.lists.title')}>
        <button type="button" className={pill(!at)} aria-pressed={!at} onClick={() => onChange(null)} data-list="all">{t('qbst.lists.every')}</button>
        {lists.map(l => (
          <button key={l.id} type="button" className={pill(l.id === value)} aria-pressed={l.id === value} onClick={() => onChange(l.id)} data-list={l.id}>
            {l.is_favourite && <Bookmark aria-hidden="true" className="h-4 w-4 shrink-0" />}<span className="truncate" dir="auto">{nameOf(l)}</span><bdi className="shrink-0 text-xs">{l.read}/{l.total}</bdi>
          </button>
        ))}
        <button type="button" className={pill(false)} onClick={() => setForm({ name: '' })} data-action="new-list"><Plus aria-hidden="true" className="h-4 w-4" />{t('qbst.lists.new')}</button>
      </div>
      {at && (
        <div className="flex flex-wrap items-center gap-2 border-t border-border-subtle pt-2">
          <p className="min-w-40 flex-1 text-sm" data-testid="qb-list-progress" role="status">{t('qbst.lists.progress', { total: at.total, read: at.read })}
            {at.reminder && <span className="block text-xs text-content-muted" data-testid="qb-list-time">{at.reminder.days
              ? t('qbst.lists.time_every', { days: at.reminder.days.length === 7 ? t('qbst.lists.time_daily') : WEEK.filter(d => at.reminder.days.includes(d)).map(d => dayName(d, locale)).join(', '), time: fmtTime(at.reminder.at, locale) })
              : t('qbst.lists.time_on', { day: fmtDate(at.reminder.at, locale), time: fmtTime(at.reminder.at, locale) })}</span>}</p>
          <Button variant="secondary" onClick={() => setTiming(true)} aria-haspopup="dialog" data-action="reading-time"><AlarmClock aria-hidden="true" className="h-4 w-4" />{t('qbst.lists.time')}</Button>
          {undo?.list === at.id && <Button variant="secondary" onClick={takeBack} loading={busy} data-action="undo-read">{t('qbst.lists.undo')}</Button>}
          {at.total > at.read && <Button variant="secondary" onClick={markAll} loading={busy} data-action="read-all"><CheckCheck aria-hidden="true" className="h-4 w-4" />{t('qbst.lists.read_all')}</Button>}
          {!at.is_favourite && <>
            <Button variant="ghost" onClick={() => setForm({ id: at.id, name: at.name })} aria-label={t('qbst.lists.rename')} data-action="rename-list"><Pencil aria-hidden="true" className="h-4 w-4" /></Button>
            <Button variant="ghost" onClick={drop} aria-label={t('qbst.lists.delete')} data-action="delete-list"><Trash2 aria-hidden="true" className="h-4 w-4" /></Button>
          </>}
        </div>
      )}
      <Modal open={timing && Boolean(at)} onClose={() => setTiming(false)} title={t('qbst.lists.time')}>{timing && at && <ReadingTime key={at.id} list={at} onClose={() => setTiming(false)} send={send} busy={busy} />}</Modal>
      <Modal open={Boolean(form)} onClose={() => setForm(null)} title={t(form?.id ? 'qbst.lists.rename' : 'qbst.lists.new')}>
        <form onSubmit={save} className="flex flex-col gap-3">
          <Input label={t('qbst.lists.name')} name="list_name" value={form?.name ?? ''} maxLength={60} onChange={e => setForm(f => ({ ...f, name: e.target.value }))} />
          <div className="flex justify-end"><Button type="submit" loading={busy} disabled={!form?.name.trim()} data-action="save-list">{t('common.save')}</Button></div>
        </form>
      </Modal>
    </Card>
  )
}

/** a question's two buttons: keep in lists, and read */
export function ListButtons({ q, lists, reload }) {
  const { t } = useTranslation()
  const nameOf = useListName()
  const [send, busy] = useSend(reload)
  const [open, setOpen] = useState(false)
  const [name, setName] = useState('')
  const kept = q.list_ids ?? []
  const turn = (l) => send(() => api[kept.includes(l.id) ? 'delete' : 'put'](`/student/qb/lists/${l.id}/questions/${q.id}`))
  const add = async (e) => {
    e.preventDefault()
    if (await send(async () => { const r = await api.post('/student/qb/lists', { name }); return api.put(`/student/qb/lists/${r.data.data.id}/questions/${q.id}`) })) setName('')
  }
  return <>
    <Button variant="secondary" onClick={() => setOpen(true)} aria-haspopup="dialog" data-action="keep">
      {kept.length ? <BookmarkCheck aria-hidden="true" className="h-4 w-4" /> : <Bookmark aria-hidden="true" className="h-4 w-4" />}{t(kept.length ? 'qbst.lists.kept' : 'qbst.lists.keep')}
    </Button>
    <Button variant={q.read ? 'primary' : 'secondary'} aria-pressed={Boolean(q.read)} disabled={busy} onClick={() => send(() => api[q.read ? 'delete' : 'put'](`/student/qb/reads/${q.id}`))} data-action="read">
      <Check aria-hidden="true" className="h-4 w-4" />{t(q.read ? 'qbst.lists.is_read' : 'qbst.lists.mark_read')}
    </Button>
    <Modal open={open} onClose={() => setOpen(false)} title={t('qbst.lists.keep_in')}>
      <div className="flex flex-col gap-3" data-testid="qb-keep">
        <ul className="flex flex-col gap-1">
          {lists.map(l => (
            <li key={l.id}><label className="flex min-h-10 items-center gap-3"><input type="checkbox" checked={kept.includes(l.id)} disabled={busy} onChange={() => turn(l)} data-keep={l.id} /><span className="min-w-0 break-words" dir="auto">{nameOf(l)}</span></label></li>
          ))}
        </ul>
        <form onSubmit={add} className="flex flex-wrap items-end gap-2 border-t border-border-subtle pt-3">
          <Input className="min-w-40 flex-1" label={t('qbst.lists.new_name')} name="new_list" value={name} maxLength={60} onChange={e => setName(e.target.value)} />
          <Button type="submit" variant="secondary" loading={busy} disabled={!name.trim()} data-action="add-list">{t('qbst.lists.add')}</Button>
        </form>
      </div>
    </Modal>
  </>
}
