import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney, fmtNumber } from '../../i18n/format'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import { Input } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import { problem } from '../r3/problem'

const digits = (v) => String(v ?? '').replace(/[০-৯]/g, d => '০১২৩৪৫৬৭৮৯'.indexOf(d)).trim()

// D400 (3) PRL.3: the institution's own rules for what is taken from a salary, above the list of runs. Who prepares the pay reads them, only the
// admin changes them; the amounts are the server's.
export default function PayrollRules() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [open, setOpen] = useState(false)
  const q = useQuery({ queryKey: ['hr/payroll-rules'], queryFn: () => api.get('/hr/payroll-rules').then(r => r.data.data ?? {}) })
  if (q.isPending) return <Card><Loader /></Card>
  if (q.isError) return <Card><ErrorState onRetry={q.refetch} /></Card>
  const r = q.data
  return (
    <Card className="mb-4">
      <div className="flex flex-col gap-3" data-testid="payroll-rules">
        <div className="flex flex-wrap items-center justify-between gap-2">
          <h2 className="font-medium">{t('r3.hr.rules.title')}</h2>
          {r.may_edit && !open && <div className="print:hidden" data-write><Button write variant="secondary" onClick={() => setOpen(true)} data-action="edit-rules">{t('r3.hr.rules.edit')}</Button></div>}
        </div>
        {r.weekly_holiday_set === false && <p className="border-s-4 border-primary ps-3 text-sm" role="alert">{t('r3.hr.rules.no_weekly')}</p>}
        {open ? <Form saved={r} onClose={() => setOpen(false)} /> : <ul className="flex flex-col gap-1 text-sm">
          <li>{r.lates_per_day ? t('r3.hr.rules.late_on', { n: fmtNumber(r.lates_per_day, locale) }) : t('r3.hr.rules.late_off')}</li>
          <li>{r.attendance_from ? t('r3.hr.rules.from_on', { date: fmtDate(r.attendance_from, locale) }) : t('r3.hr.rules.from_off')}</li>
          <li>{t('r3.hr.rules.always')}</li>
        </ul>}
      </div>
    </Card>
  )
}

function Form({ saved, onClose }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [late, setLate] = useState(String(saved.lates_per_day ?? 0))
  const [from, setFrom] = useState(saved.attendance_from ?? '')
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const save = async (e) => {
    e.preventDefault(); setError(null)
    const n = digits(late) || '0'
    if (!/^\d+$/.test(n) || Number(n) > 31) { setError(t('r3.hr.rules.late_bad')); return }
    setBusy(true)
    try {
      const r = await api.put('/hr/payroll-rules', { lates_per_day: Number(n), attendance_from: from || null })
      qc.setQueryData(['hr/payroll-rules'], r.data.data)
      qc.invalidateQueries({ queryKey: ['hr/payroll-runs'] })
      useUiStore.getState().addToast(t('r3.hr.rules.saved'))
      onClose()
    } catch (err) { setError(problem(err, t)); setBusy(false) }
  }
  return (
    <form className="flex flex-col gap-3" onSubmit={save}>
      <div className="grid gap-3 sm:grid-cols-2" data-write>
        <Input label={t('r3.hr.rules.late')} ltr inputMode="numeric" autoComplete="off" value={late} onChange={e => setLate(e.target.value)} />
        <Input label={t('r3.hr.rules.from')} ltr type="date" value={from} onChange={e => setFrom(e.target.value)} />
      </div>
      <p className="text-sm text-content-muted">{t('r3.hr.rules.hint')}</p>
      {error && <p className="text-sm text-danger" role="alert">{error}</p>}
      <div className="flex flex-wrap gap-2 print:hidden" data-write>
        <Button type="submit" write loading={busy} data-action="save-rules">{t('common.save')}</Button>
        <Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button>
      </div>
    </form>
  )
}

/** the days of one person by group, as the attendance says now */
export function DayGroups({ days }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  if (!days) return '—'
  const rows = [['present', days.present_days - days.late_count - (days.excused_late_count ?? 0)], ['late', days.late_count], ['excused', days.excused_late_count ?? 0], ['leave', days.leave_days], ['absent', days.absent_days - days.unmarked],
    ['unmarked', days.unmarked], ['uncounted', days.uncounted_days]].filter(([, n]) => n > 0)
  return <span>{rows.map(([k, n]) => `${t(`r3.hr.rules.day.${k}`)} ${fmtNumber(n, locale)}`).join(' · ') || '—'}</span>
}

/** why the absence line of one person is what it is: days and amount of each reason, which add up to the line */
export function CutReasons({ item }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const parts = (item.breakdown ?? []).find(l => l.code === 'absence')?.parts ?? []
  if (!parts.length) return '—'
  return <span className="flex flex-col">{parts.map(p => <span key={p.reason}>{t(`r3.hr.rules.cut.${p.reason}`, { n: fmtNumber(Number(p.days), locale), late: fmtNumber(item.late_count, locale) })}: <Ltr>{fmtMoney(p.amount, locale)}</Ltr></span>)}</span>
}
