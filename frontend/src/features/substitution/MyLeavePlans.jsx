import { useState } from 'react'
import { useQueries, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import Card from '../../components/Card'
import Button from '../../components/Button'
import StatusBadge from '../../components/StatusBadge'
import { Select } from '../../components/FormField'
import { useUiStore } from '../../store/uiStore'
import { useModules } from '../../hooks/useModules'
import { useLocale } from '../../ui/I18nProvider'
import { dayOf, fmtDate } from '../../i18n/format'
import { dayName } from '../../pages/calendar/WeekdayBoxes'
import Ltr from '../../components/bidi/Ltr'
import { slotAction, tellRefusal } from './SlotCard'

// D366 LCR.3: a teacher's own leaves that are not decided yet - a draft (nobody else sees it) or one already handed in. Day by day
// each period of theirs: a tap opens the teachers who are free then, a request goes to one of them, and the answer shows here.
// The draft is handed in with every, some or no period covered.
const KEYS = ['teacher/leave', 'cover-leave', 'cover-candidates', 'cover-offers']
const started = (s) => new Date(`${s.occurrence_date}T${s.source_start_time}:00+06:00`) <= new Date()
const asked = (s) => ['nominated', 'offered', 'confirmed'].includes(s.status)
const TONE = { confirmed: 'bg-green-100 text-green-800', offered: 'bg-amber-100 text-amber-800', nominated: 'bg-amber-100 text-amber-800' }

function Period({ slot: s, onDone }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const [pick, setPick] = useState('')
  const [busy, setBusy] = useState(false)
  const over = started(s)
  const canAsk = !over && !asked(s)
  const free = useQuery({ queryKey: ['cover-candidates', s.id, s.version], enabled: open && canAsk,
    queryFn: () => api.get(`/hr/leaves/${s.leave_id}/substitution-slots/${s.id}/candidates`).then(r => r.data.data) })
  const run = async (method, body, said) => {
    setBusy(true)
    try {
      await slotAction(method, s, 'nomination', body)
      useUiStore.getState().addToast(t(said))
      setPick(''); setOpen(false)
    } catch { /* told by slotAction or the interceptor; the list is read again either way */ } finally { setBusy(false); onDone() }
  }
  const back = () => useUiStore.getState().openConfirm({ title: t('substitution.plan.back_title'), description: t('substitution.plan.back_text', { name: s.substitute?.name ?? '' }), type: 'danger',
    confirmLabel: t('substitution.clear_nomination'), onConfirm: () => run('delete', {}, 'substitution.plan.taken_back') })
  return (
    <li className="py-2" data-testid="plan-period">
      <button type="button" aria-expanded={open} disabled={over} onClick={() => setOpen(o => !o)}
        className="flex w-full flex-wrap items-center justify-between gap-2 rounded-token p-1 text-start focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-fg">
        <span><Ltr>{s.source_start_time}–{s.source_end_time}</Ltr> · <span dir="auto">{s.subject}</span>{s.batch && <> · <span dir="auto">{s.batch}</span></>}</span>
        <span className="flex flex-wrap items-center gap-2 text-sm">
          {asked(s) && <span dir="auto">{s.substitute?.name}</span>}
          <span className={`rounded-full px-2 py-0.5 text-xs font-medium ${TONE[s.status] ?? 'bg-surface-muted text-content-muted'}`}>
            {over ? t('substitution.plan.over') : s.latest_event === 'offer_declined' && s.status === 'unassigned' ? t('substitution.plan.declined') : t(`substitution.plan.state.${s.status}`)}</span>
        </span>
      </button>
      {open && !over && (asked(s)
        ? <div className="flex flex-wrap items-center justify-between gap-2 p-1"><p className="text-sm text-content-muted">{t(`substitution.plan.note.${s.status}`)}</p>
          <Button variant="secondary" loading={busy} onClick={back}>{t('substitution.clear_nomination')}</Button></div>
        : free.isError ? <p className="p-1 text-sm">{t('common.error')}</p>
          : free.data?.length === 0 ? <p className="p-1 text-sm text-content-muted">{t('substitution.nobody_free')}</p>
            : <div className="flex flex-wrap items-end gap-2 p-1">
              <Select className="grow" label={t('substitution.plan.free')} placeholder={free.isPending ? '…' : t('substitution.choose')} value={pick} onChange={e => setPick(e.target.value)}
                options={(free.data ?? []).map(c => ({ value: String(c.id), label: c.name }))} />
              <Button loading={busy} disabled={!pick} onClick={() => run('put', { substitute_teacher_id: pick }, 'substitution.plan.asked')}>{t('substitution.nominate')}</Button>
            </div>)}
    </li>
  )
}

function Plan({ leave, periods, onDone }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [busy, setBusy] = useState(false)
  const draft = leave.status === 'draft'
  const slots = (periods.data?.slots ?? []).filter(s => s.status !== 'cancelled')
  const count = { agreed: slots.filter(s => s.status === 'confirmed').length, waiting: slots.filter(s => ['nominated', 'offered'].includes(s.status)).length }
  count.open = slots.length - count.agreed - count.waiting
  const days = [...new Set(slots.map(s => s.occurrence_date))].sort()
  const send = async (url, said) => {
    setBusy(true)
    try { await api.request({ method: 'patch', url, data: {} }); useUiStore.getState().addToast(t(said)) }
    catch (e) { tellRefusal(e) } finally { setBusy(false); onDone() }
  }
  const submit = () => useUiStore.getState().openConfirm({ title: t('substitution.plan.submit_title'), confirmLabel: t('substitution.plan.submit'),
    description: count.open || count.waiting ? t('substitution.plan.submit_gaps', count) : t('substitution.plan.submit_text'), onConfirm: () => send(`/teacher/leave/${leave.id}/submit`, 'substitution.plan.submitted') })
  const discard = () => useUiStore.getState().openConfirm({ title: t('substitution.plan.discard_title'), description: t('substitution.plan.discard_text'), type: 'danger', confirmLabel: t('substitution.plan.discard'),
    onConfirm: () => send(`/hr/leaves/${leave.id}/cancel`, 'substitution.plan.discarded') })
  const from = dayOf(leave.from_date), to = dayOf(leave.to_date)
  return (
    <Card className="flex flex-col gap-3" data-testid="leave-plan">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="font-semibold">{fmtDate(from, locale)}{to !== from && <> – {fmtDate(to, locale)}</>}{leave.leave_type && <> · <span dir="auto">{leave.leave_type}</span></>}</h3>
        <StatusBadge status={leave.status} />
      </div>
      {draft && <p className="rounded-token bg-amber-100 p-2 text-sm text-amber-800">{t('substitution.plan.not_sent')}</p>}
      {periods.isError ? <p className="text-sm">{t('common.error')} <Button variant="ghost" onClick={() => periods.refetch()}>{t('common.retry')}</Button></p>
        : periods.isPending ? <p className="text-sm text-content-muted">…</p>
          : !slots.length ? <p className="text-sm text-content-muted">{t('substitution.plan.no_periods')}</p>
            : <>
              <p className="text-sm text-content-muted">{t('substitution.plan.count', count)}</p>
              {days.map(d => <section key={d}><h4 className="text-sm font-medium">{dayName(new Date(`${d}T00:00:00Z`).getUTCDay() || 7, locale)}, {fmtDate(d, locale)}</h4>
                <ul className="flex flex-col divide-y divide-line">{slots.filter(s => s.occurrence_date === d).map(s => <Period key={s.id} slot={s} onDone={onDone} />)}</ul></section>)}
            </>}
      {draft && <div className="flex flex-wrap justify-end gap-2">
        <Button variant="secondary" disabled={busy} onClick={discard}>{t('substitution.plan.discard')}</Button>
        <Button loading={busy} disabled={periods.isPending} onClick={submit}>{t('substitution.plan.submit')}</Button></div>}
    </Card>
  )
}

/** `title`: a heading above them; nothing at all when there is no such leave. A handed-in leave shows only while it has periods. */
export default function MyLeavePlans({ title }) {
  const { t } = useTranslation()
  const { has } = useModules()
  const qc = useQueryClient()
  const on = has('substitution')
  const leaves = useQuery({ queryKey: ['teacher/leave', 'plans'], enabled: on, queryFn: () => api.get('/teacher/leave').then(r => (r.data.data ?? []).filter(l => ['draft', 'pending'].includes(l.status))) })
  const open = leaves.data ?? []
  const periods = useQueries({ queries: open.map(l => ({ queryKey: ['cover-leave', l.id], retry: false, queryFn: () => api.get(`/hr/leaves/${l.id}/substitution-slots`).then(r => r.data.data) })) })
  const shown = open.map((leave, n) => ({ leave, periods: periods[n] })).filter(({ leave, periods: p }) => leave.status === 'draft' || p?.data?.slots?.some(s => s.status !== 'cancelled'))
  if (!on || !shown.length) return null
  const reload = () => { for (const k of KEYS) qc.invalidateQueries({ queryKey: [k] }) }
  return (
    <section className="mb-4 flex flex-col gap-3">
      {title && <h2 className="font-semibold">{title}</h2>}
      <p className="text-sm text-content-muted">{t('substitution.nominate_hint')}</p>
      {shown.map(x => <Plan key={x.leave.id} {...x} onDone={reload} />)}
    </section>
  )
}
