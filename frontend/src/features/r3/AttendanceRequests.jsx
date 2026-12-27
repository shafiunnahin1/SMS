import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import { problem } from './problem'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'
import { ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'

// D383 (11) WIFI.6: the attendance requests of teachers and staff that wait for whoever may enter their attendance. The times can be
// corrected first; what the day has by now stands beside the asked times. The first decision holds.
const KINDS = ['teacher', 'staff']
const span = (r) => `${r?.check_in ?? '—'} – ${r?.check_out ?? '—'}`

export default function AttendanceRequests() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['attendance-requests'], queryFn: () => Promise.all(KINDS.map(k => api.get(`/teacher-attendance/requests/${k}`).then(r => r.data.data ?? []))).then(x => x.flat()) })
  if (q.isError) return <Card><ErrorState onRetry={q.refetch} /></Card>
  if (!q.data?.length) return null
  return (
    <Card className="flex flex-col gap-3">
      <h2 className="font-semibold">{t('r3.hr.areq.waiting', { n: q.data.length })}</h2>
      <ul className="flex flex-col divide-y divide-line">{q.data.map(r => <Waiting key={r.id} r={r} />)}</ul>
    </Card>
  )
}

function Waiting({ r }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [f, setF] = useState({ status: '', check_in: r.check_in ?? '', check_out: r.check_out ?? '', note: '' })
  const [busy, setBusy] = useState(null)
  const put = (k) => (e) => setF(v => ({ ...v, [k]: e.target.value }))
  const decide = async (decision) => {
    setBusy(decision)
    try {
      await api.post(`/teacher-attendance/requests/${r.type}/${r.id}/decision`, { decision, note: f.note || null, ...(decision === 'approve' ? { status: f.status || null, check_in: f.check_in || null, check_out: f.check_out || null } : {}) })
      useUiStore.getState().addToast(t(`r3.hr.areq.done_${decision}`))
    } catch (e) {
      if ([404, 409, 422].includes(e.response?.status)) useUiStore.getState().addToast(problem(e, t), 'error')
      if (e.response?.status === 422) return                                    // the typed times stay
    } finally { setBusy(null) }
    qc.invalidateQueries({ queryKey: ['attendance-requests'] })
    qc.invalidateQueries({ queryKey: ['staff-attendance-sheet'] })
  }
  return (
    <li className="flex flex-col gap-3 py-3" data-request={r.id}>
      <div className="flex flex-wrap items-baseline justify-between gap-2">
        <span className="font-medium" dir="auto">{r.name}</span>
        <span className="text-sm">{fmtDate(r.date, locale)} · {t('r3.hr.areq.asked')} <Ltr>{span(r)}</Ltr></span>
      </div>
      {r.reason && <p className="text-sm text-content-muted" dir="auto">{r.reason}</p>}
      {r.row && <p className="text-sm text-content-muted">{t('r3.hr.areq.has_now')} {t(`status.${r.row.status}`)} <Ltr>{span(r.row)}</Ltr></p>}
      {r.own ? <p className="text-sm text-content-muted">{t('r3.hr.areq.own')}</p> : <div className="flex flex-col gap-3 print:hidden" data-write>
        <div className="grid grid-cols-2 gap-2 lg:grid-cols-4">
          <Input type="time" ltr label={t('r3.hr.check_in')} value={f.check_in} onChange={put('check_in')} />
          <Input type="time" ltr label={t('r3.hr.check_out')} value={f.check_out} onChange={put('check_out')} />
          <Select label={t('r3.status')} value={f.status} placeholder={t('r3.hr.areq.by_time')} onChange={put('status')} options={['present', 'late'].map(s => ({ value: s, label: t(`status.${s}`) }))} />
          <Input label={t('r3.hr.areq.note')} maxLength={255} value={f.note} onChange={put('note')} />
        </div>
        <div className="flex flex-wrap gap-2">
          <Button write loading={busy === 'approve'} disabled={!!busy} onClick={() => decide('approve')}>{t('r3.hr.areq.approve')}</Button>
          <Button write variant="secondary" loading={busy === 'reject'} disabled={!!busy} onClick={() => decide('reject')}>{t('r3.hr.areq.reject')}</Button>
        </div>
      </div>}
    </li>
  )
}
