import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtMoney, fmtNumber } from '../../i18n/format'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import Ltr from '../../components/bidi/Ltr'

// D397 BRD.1, D399 YR.3: unpaid dues of an earlier class - the names and the total first, then the switch with exactly those numbers
export default function DueNames({ url, save, busy, error, none, note }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const q = useQuery({ queryKey: ['fees', 'due-names', url], queryFn: () => api.get(url).then(r => r.data.data), gcTime: 0, staleTime: 0 })
  const n = (v) => fmtNumber(v, locale)
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  if (!q.data) return <Loader type="skeleton" rows={3} />
  const d = q.data
  return (
    <div className="flex flex-col gap-3 text-sm" data-testid="first-stage">
      {d.students === 0 ? <p>{none}</p> : <>
        <p className="font-medium">{t('examinee_fees.first_total', { n: n(d.students), total: fmtMoney(d.total, locale) })}</p>
        <ul className="flex max-h-80 flex-col divide-y divide-line overflow-y-auto">
          {d.rows.map(r => (
            <li key={r.id} className="flex items-start justify-between gap-3 py-2">
              <span><span dir="auto">{r.name ?? '—'}</span> <span className="text-content-muted"><Ltr>{r.student_id}</Ltr></span>
                <span className="block text-xs text-content-muted" dir="auto">{[r.batch, ...r.items.map(i => t('examinee_fees.item', { name: i.name, n: n(i.count) }))].filter(Boolean).join(' · ')}</span></span>
              <Ltr>{fmtMoney(r.amount, locale)}</Ltr>
            </li>
          ))}
        </ul>
      </>}
      {note && !d.on && <p className="rounded-token bg-surface-muted p-3">{note}</p>}
      <p className="text-content-muted">{t(d.on ? 'examinee_fees.turn_off_hint' : 'examinee_fees.turn_on_hint')}</p>
      {error && <p className="text-red-600" role="alert">{error}</p>}
      <div className="flex flex-wrap gap-2">
        {d.on ? <Button write loading={busy} onClick={() => save({ on: false })} data-action="first-off">{t('examinee_fees.turn_off')}</Button>
          : <Button write loading={busy || q.isFetching} disabled={d.students === 0} onClick={async () => { await save({ on: true, students: d.students, total: d.total }); q.refetch() }} data-action="first-on">{t('examinee_fees.turn_on')}</Button>}
      </div>
    </div>
  )
}
