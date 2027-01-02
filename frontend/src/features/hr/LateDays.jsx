import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { dhakaMonth, fmtDate, fmtNumber } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input } from '../../components/FormField'
import { problem } from '../r3/problem'

// D400 (4) PRL.4, /admin/hr/late-days: the late days of a month. The admin, and whoever the admin ticked for this page, excuses one with a reason or takes
// that back; the arrival stays as it was. No salary is shown here.
export default function LateDays() {
  const { t } = useTranslation()
  const [month, setMonth] = useState(dhakaMonth)
  const q = useQuery({ queryKey: ['late-days', month], queryFn: () => api.get('/teacher-attendance/late', { params: { month } }).then(r => r.data.data ?? []) })
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('r3.hr.lex.title')} subtitle={t('r3.hr.lex.hint')} />
      <Card className="flex flex-col gap-4">
        <Input label={t('r3.hr.lex.month')} type="month" ltr max={dhakaMonth()} value={month} onChange={e => e.target.value && setMonth(e.target.value)} className="sm:max-w-xs" />
        {q.isPending ? <Loader type="skeleton" rows={4} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : !q.data.length ? <EmptyState title={t('r3.hr.lex.none')} />
          : <ul className="flex flex-col divide-y divide-line">{q.data.map(r => <Row key={`${r.type}:${r.id}`} row={r} />)}</ul>}
      </Card>
    </div>
  )
}

function Row({ row: r }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [open, setOpen] = useState(false)
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)
  const send = async (call, done) => {
    setBusy(true)
    try { await call(); useUiStore.getState().addToast(t(done)); setOpen(false); setReason('') }
    catch (e) { if ([403, 404, 409, 422].includes(e.response?.status)) useUiStore.getState().addToast(problem(e, t), 'error') }
    finally { setBusy(false); qc.invalidateQueries({ queryKey: ['late-days'] }); qc.invalidateQueries({ queryKey: ['staff-attendance-sheet'] }) }
  }
  const path = `/teacher-attendance/late/${r.type}/${r.id}`
  const takeBack = () => useUiStore.getState().openConfirm({ title: t('r3.hr.lex.take_back'), description: t('r3.hr.lex.take_back_hint', { name: r.name, date: fmtDate(r.date, locale) }), confirmLabel: t('r3.hr.lex.take_back'), type: 'danger',
    onConfirm: () => send(() => api.delete(path), 'r3.hr.lex.taken_back') })
  const why = r.closed ? t('r3.hr.lex.closed') : r.own ? t('r3.hr.lex.own') : null
  return (
    <li className="flex flex-col gap-2 py-3">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div className="min-w-0">
          <div className="font-medium" dir="auto">{r.name}</div>
          <div className="text-sm text-content-muted">{fmtDate(r.date, locale)} · {t('r3.hr.check_in')} <Ltr>{r.check_in ?? '—'}</Ltr> · {t(r.excused ? 'r3.hr.lex.excused' : 'r3.hr.rules.day.late')}</div>
          {r.excused && <div className="text-sm" dir="auto">{r.reason}{r.excused_by && ` (${r.excused_by})`}</div>}
          {why && <div className="text-xs text-content-muted">{why}</div>}
        </div>
        {!why && !open && <div className="print:hidden" data-write>{r.excused
          ? <Button write variant="secondary" loading={busy} aria-label={`${r.name} ${t('r3.hr.lex.take_back')}`} onClick={takeBack}>{t('r3.hr.lex.take_back')}</Button>
          : <Button write aria-label={`${r.name} ${t('r3.hr.lex.excuse')}`} onClick={() => setOpen(true)}>{t('r3.hr.lex.excuse')}</Button>}</div>}
      </div>
      {open && <form className="flex flex-col gap-2 print:hidden" data-write onSubmit={e => { e.preventDefault(); send(() => api.post(path, { reason: reason.trim() }), 'r3.hr.lex.done') }}>
        <Input label={t('r3.hr.lex.reason')} required maxLength={255} autoComplete="off" value={reason} onChange={e => setReason(e.target.value)} />
        <div className="flex flex-wrap gap-2"><Button write type="submit" loading={busy} disabled={!reason.trim()} data-action="excuse">{t('r3.hr.lex.excuse')}</Button>
          <Button variant="secondary" onClick={() => setOpen(false)}>{t('common.cancel')}</Button></div>
      </form>}
    </li>
  )
}

/** the working days of a month without an entry, above the sheet of the attendance page; a day opens in the sheet */
export function MissingDays({ date, onDay }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [month, setMonth] = useState(dhakaMonth)
  const q = useQuery({ queryKey: ['staff-attendance-sheet', 'missing', month], queryFn: () => api.get('/teacher-attendance/missing', { params: { month } }).then(r => r.data.data ?? []) })
  return (
    <Card className="flex flex-col gap-3 print:hidden" data-testid="missing-days">
      <h2 className="font-semibold">{t('r3.hr.lex.missing')}</h2>
      <Input label={t('r3.hr.lex.month')} type="month" ltr max={dhakaMonth()} value={month} onChange={e => e.target.value && setMonth(e.target.value)} className="sm:max-w-xs" />
      {q.isPending ? <Loader type="skeleton" rows={2} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : !q.data.length ? <p className="text-sm text-content-muted">{t('r3.hr.lex.missing_none')}</p>
        : <ul className="flex max-h-80 flex-col divide-y divide-line overflow-y-auto">{q.data.map(d => <li key={d.date}>
          <button type="button" aria-current={d.date === date ? 'date' : undefined} className="flex w-full flex-col gap-0.5 py-2 text-start hover:bg-surface-muted" onClick={() => onDay(d.date)} data-action={`open-${d.date}`}>
            <span className="text-sm font-medium text-primary-fg">{fmtDate(d.date, locale)} · {t('r3.hr.lex.people', { n: fmtNumber(d.people.length, locale) })}</span>
            <span className="text-sm text-content-muted" dir="auto">{d.people.map(p => p.name).join(', ')}</span>
          </button></li>)}</ul>}
    </Card>
  )
}
