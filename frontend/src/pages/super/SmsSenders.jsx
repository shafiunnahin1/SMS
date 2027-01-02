import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useInfiniteQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Select } from '../../components/FormField'

// D261 SAP.1 /super-admin/sms-senders: read-only - which institutions send through their own BulkSMSBD account (D59), with
// their sender ID and switches. No approve or reject: D59 needs none. The key is only "stored / not stored".
const OnOff = ({ on, label }) => {
  const { t } = useTranslation()
  return (
    <span className={`inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium ${on ? 'bg-primary-soft text-primary-fg' : 'bg-surface-muted text-content-muted'}`}>
      {label}: {on ? t('ssd.on') : t('ssd.off')}
    </span>
  )
}

export default function SmsSenders() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [own, setOwn] = useState('')
  const q = useInfiniteQuery({
    queryKey: ['super', 'sms-senders', own], initialPageParam: null,
    queryFn: ({ pageParam }) => api.get('/super/sms-senders', { params: { per_page: 50, own: own || undefined, cursor: pageParam ?? undefined } }).then(r => r.data),
    getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
  })
  const rows = q.data?.pages.flatMap(p => p.data) ?? []
  return (
    <div className="flex flex-col gap-4" data-testid="super-sms-senders">
      <PageHeader title={t('ssd.title')} subtitle={t('ssd.subtitle')} />
      <Card className="flex flex-col gap-3">
        <Select name="own" label={t('ssd.filter')} value={own} onChange={(e) => setOwn(e.target.value)} className="sm:w-64"
          options={[{ value: '', label: t('ssd.all') }, { value: '1', label: t('ssd.own_only') }]} />
        {q.isPending ? <Loader /> : q.isError ? <ErrorState onRetry={q.refetch} /> : !rows.length ? <EmptyState title={t('ssd.empty')} /> : (
          <ul className="flex flex-col divide-y divide-line text-sm" data-testid="senders">
            {rows.map(r => (
              <li key={r.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex flex-col gap-0.5">
                  <span className="font-medium">{r.name}</span>
                  <span className="text-content-muted">
                    {t('ssd.sender')}: {r.sender_id ? <Ltr>{r.sender_id}</Ltr> : t('ssd.none')}
                    {' · '}{t('ssd.key')}: {r.has_api_key ? t('ssd.key_stored') : t('ssd.key_missing')}
                    {r.changed_at && <>{' · '}{t('ssd.changed', { date: fmtDate(r.changed_at, locale) })}</>}
                  </span>
                </div>
                <div className="flex flex-wrap gap-2">
                  <OnOff on={r.own_enabled} label={t('ssd.own')} />
                  <OnOff on={r.universal_enabled} label={t('ssd.universal')} />
                </div>
              </li>
            ))}
          </ul>
        )}
        {q.hasNextPage && <div><Button variant="secondary" onClick={() => q.fetchNextPage()} loading={q.isFetchingNextPage}>{t('common.more')}</Button></div>}
      </Card>
    </div>
  )
}
