import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney, fmtNumber, fmtTime } from '../../i18n/format'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { ErrorState } from '../../components/StateViews'
import { Select } from '../../components/FormField'
import { batchLabel, batchName } from '../../lib/batchLabel'

// D374 CPL.2, CPL.3: what the campaigns page and the emergency page share
export const firstError = (err, key) => err?.response?.data?.errors?.[key]?.[0]
export const choosesPlaces = (audience) => audience.type === 'program' || audience.type === 'batch'
export const ready = (audience) => !choosesPlaces(audience) || (audience.ids ?? []).length > 0

export function Fact({ label, value }) {
  return <div className="rounded-token border border-line p-2"><dt className="text-xs text-content-muted">{label}</dt><dd className="font-semibold">{value}</dd></div>
}

export function Pager({ meta, set }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  if (!meta || meta.last_page < 2) return null
  return (
    <div className="flex flex-wrap items-center gap-2 pt-3 text-sm">
      <Button variant="secondary" disabled={meta.page <= 1} onClick={() => set(meta.page - 1)} data-action="page-before">{t('smsc.before')}</Button>
      <span>{fmtNumber(meta.page, locale)} / {fmtNumber(meta.last_page, locale)}</span>
      <Button variant="secondary" disabled={meta.page >= meta.last_page} onClick={() => set(meta.page + 1)} data-action="page-after">{t('smsc.after')}</Button>
    </div>
  )
}

export function AudienceSelect({ value, onChange, options }) {
  const { t } = useTranslation()
  return <Select label={t('smsc.to')} name="audience" value={value.type} onChange={e => onChange({ type: e.target.value })} options={options.map(a => ({ value: a.type, label: a.label }))} />
}

/** the classes or sections, when the audience is one of these */
export function AudiencePlaces({ value, onChange, errors }) {
  const terms = useTerms()
  const { type, ids = [] } = value
  const programs = useQuery({ queryKey: ['programs'], queryFn: () => api.get('/programs').then(r => r.data.data), enabled: type === 'program' })
  const batches = useQuery({ queryKey: ['batches', {}], queryFn: () => api.get('/batches').then(r => r.data.data), enabled: type === 'batch' })
  if (!choosesPlaces(value)) return null
  const list = type === 'program' ? programs.data : batches.data
  const toggle = (id) => onChange({ type, ids: ids.includes(id) ? ids.filter(x => x !== id) : [...ids, id] })
  return (
    <fieldset className="flex flex-col gap-2" data-testid="audience-list">
      <legend className="text-sm font-medium pb-1">{terms(type)}</legend>
      {!list ? <Loader type="skeleton" rows={2} /> : (
        <div className="flex flex-wrap gap-2">
          {list.map(x => (
            <label key={x.id} className="flex items-center gap-2 rounded-token border border-line px-2 py-1 text-sm">
              <input type="checkbox" name={`place-${x.id}`} checked={ids.includes(x.id)} onChange={() => toggle(x.id)} />{type === 'batch' ? (x.label ? batchLabel(x) : `${x.program?.name ?? ''} ${batchName(x)}`.trim()) : x.name}
            </label>
          ))}
        </div>
      )}
      {firstError(errors, 'audience.ids') && <p className="text-sm text-red-600">{firstError(errors, 'audience.ids')}</p>}
    </fieldset>
  )
}

/** What became of it: how many went, and each phone that did not get it. `actions(data)`: the page's own buttons. */
export function Report({ c, base, actions, rows: showRows = true }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [status, setStatus] = useState('')
  const [page, setPage] = useState(1)
  const q = useQuery({ queryKey: ['sms', 'report', base, c.id, status, page, c.sent, c.failed, c.status], placeholderData: keepPreviousData,
    queryFn: () => api.get(`${base}/${c.id}/report`, { params: { status: status || undefined, page } }).then(r => r.data) })
  if (q.isPending) return <Loader type="skeleton" rows={3} />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const n = (v) => fmtNumber(v, locale)
  const { rows, cost } = q.data.data
  return (
    <div className="flex flex-col gap-3 px-2" data-testid="report">
      <p dir="auto" className="whitespace-pre-wrap break-words rounded-token bg-surface-muted p-3 text-sm">{c.body}</p>
      <dl className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
        <Fact label={t('smsc.recipients')} value={n(c.recipients)} /><Fact label={t('smsc.sent')} value={n(c.sent)} />
        <Fact label={t('smsc.failed')} value={n(c.failed)} /><Fact label={t('smsc.spent')} value={fmtMoney(cost, locale)} />
      </dl>
      {actions?.(q.data.data)}
      {showRows && (
        <>
          <Select label={t('smsc.show')} name="report_status" placeholder={t('common.all')} value={status} onChange={e => { setStatus(e.target.value); setPage(1) }} className="sm:w-56" options={['sent', 'failed'].map(s => ({ value: s, label: t(`smsc.${s}`) }))} />
          {!rows.length ? <p className="text-sm text-content-muted">{t('smsc.no_rows')}</p> : (
            <ul className="flex flex-col divide-y divide-line text-sm" data-testid="report-rows">
              {rows.map(r => (
                <li key={r.id} className="flex flex-wrap items-center justify-between gap-2 py-1">
                  <Ltr>{r.phone}</Ltr>
                  <span className={r.status === 'failed' ? 'text-red-600' : ''}>{r.status === 'failed' ? t(`smsc.why.${r.error}`, { defaultValue: t('smsc.failed') }) : t('smsc.sent')} · {fmtDate(r.at, locale)} {fmtTime(r.at, locale)}</span>
                </li>
              ))}
            </ul>
          )}
          <Pager meta={q.data.meta} set={setPage} />
          <p className="text-xs text-content-muted">{t('smsc.delivery_hint')}</p>
        </>
      )}
    </div>
  )
}
