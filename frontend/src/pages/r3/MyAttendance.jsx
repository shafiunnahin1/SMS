import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import { timeSpan } from '../calendar/timeSpan'
import { problem } from '../../features/r3/problem'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import StatusBadge from '../../components/StatusBadge'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input } from '../../components/FormField'
import BrowserAttendance from '../../features/presence/BrowserAttendance'
import PhoneAttendance, { useOwnDay } from '../../features/presence/PhoneAttendance'

// D383 (11) WIFI.6: /teacher, /staff and /accountant my-attendance - today's own attendance and the requests for a day that was missed
const day = (back = 0) => new Date(Date.now() - back * 864e5).toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' })
const EMPTY = { check_in: '', check_out: '', reason: '' }

export default function MyAttendance() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const me = useOwnDay()
  const mine = useQuery({ queryKey: ['presence/requests'], queryFn: () => api.get('/presence/requests').then(r => r.data) })
  const [f, setF] = useState({ date: day(), ...EMPTY })
  const [busy, setBusy] = useState(null)
  const put = (k) => (e) => setF(v => ({ ...v, [k]: e.target.value }))
  const send = async (key, path, body, done) => {
    setBusy(key)
    try {
      await api.post(path, body)
      useUiStore.getState().addToast(t(done))
      if (key === 'new') setF(v => ({ ...v, ...EMPTY }))
    } catch (e) {
      if ([404, 409, 422].includes(e.response?.status)) useUiStore.getState().addToast(problem(e, t), 'error')
    } finally { setBusy(null); qc.invalidateQueries({ queryKey: ['presence/requests'] }) }
  }
  const title = <PageHeader title={t('r3.hr.areq.mine')} subtitle={t('r3.hr.areq.mine_hint')} />
  if (me.isPending || mine.isPending) return <>{title}<Loader type="skeleton" rows={4} /></>
  if (me.isError || mine.isError) return <>{title}<ErrorState onRetry={() => { me.refetch(); mine.refetch() }} /></>
  if (!me.data) return <>{title}<EmptyState title={t('r3.hr.areq.no_record')} /></>
  const row = me.data.row
  const list = mine.data.data ?? []
  return (
    <div className="flex flex-col gap-4">
      {title}
      <Card className="flex flex-col gap-2">
        <h2 className="font-semibold">{t('r3.hr.areq.today')} · {fmtDate(me.data.date, locale)}</h2>
        {(me.data.start || me.data.end) && <p className="text-sm" data-testid="own-hours">{t('cal.hours.tab')}: {timeSpan(me.data.start, me.data.end, locale)}</p>}
        {row ? <p className="flex flex-wrap items-center gap-2"><StatusBadge status={row.status} /><span>{t('r3.hr.check_in')} <Ltr>{row.check_in ?? '—'}</Ltr></span><span>{t('r3.hr.check_out')} <Ltr>{row.check_out ?? '—'}</Ltr></span></p>
          : <p className="text-content-muted">{t(me.data.on_leave ? 'r3.hr.areq.on_leave' : 'r3.hr.areq.nothing_yet')}</p>}
      </Card>
      {me.data.phones && <PhoneAttendance me={me.data} />}
      <BrowserAttendance me={me.data} />
      <Card>
        <form className="flex flex-col gap-3" onSubmit={e => { e.preventDefault(); send('new', '/presence/requests', { date: f.date, check_in: f.check_in || null, check_out: f.check_out || null, reason: f.reason || null }, 'r3.hr.areq.sent') }}>
          <h2 className="font-semibold">{t('r3.hr.areq.new')}</h2>
          <div className="grid gap-3 sm:grid-cols-3">
            <Input label={t('r3.date')} type="date" ltr required min={day(mine.data.days_back ?? 3)} max={day()} value={f.date} onChange={put('date')} />
            <Input label={t('r3.hr.check_in')} type="time" ltr value={f.check_in} onChange={put('check_in')} />
            <Input label={t('r3.hr.check_out')} type="time" ltr value={f.check_out} onChange={put('check_out')} />
          </div>
          <Input label={t('r3.hr.areq.reason')} maxLength={255} value={f.reason} onChange={put('reason')} />
          <div><Button type="submit" loading={busy === 'new'} disabled={!f.check_in && !f.check_out}>{t('r3.hr.areq.send')}</Button></div>
        </form>
      </Card>
      <Card className="flex flex-col gap-2">
        <h2 className="font-semibold">{t('r3.hr.areq.list')}</h2>
        {!list.length ? <EmptyState title={t('r3.hr.areq.none')} /> : <ul className="flex flex-col divide-y divide-line">{list.map(r => (
          <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-3">
            <div><div className="font-medium">{fmtDate(r.date, locale)} · <Ltr>{r.check_in ?? '—'} – {r.check_out ?? '—'}</Ltr></div>{(r.note || r.reason) && <div className="text-sm text-content-muted" dir="auto">{r.note || r.reason}</div>}</div>
            <div className="flex items-center gap-2"><StatusBadge status={r.status} />
              {r.status === 'pending' && <Button write variant="secondary" loading={busy === r.id} onClick={() => send(r.id, `/presence/requests/${r.id}/cancel`, {}, 'r3.hr.areq.withdrawn')}>{t('r3.hr.areq.withdraw')}</Button>}</div>
          </li>))}</ul>}
      </Card>
    </div>
  )
}
