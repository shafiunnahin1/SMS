import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useInfiniteQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtNumber } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import StatusBadge from '../../components/StatusBadge'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'

const KEY = ['super', 'domains']
const STATUSES = ['pending_dns', 'active', 'failed', 'disabled']

// One domain with the buttons its state allows; rejecting opens a field for the reason in place
function DomainRow({ d, onChanged }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [busy, setBusy] = useState(null)
  const [reason, setReason] = useState(null)      // null = not rejecting
  const [error, setError] = useState(null)
  const act = async (kind, body) => {
    setBusy(kind); setError(null)
    try {
      await api.post(`/super/domains/${d.id}/${kind}`, body)
      useUiStore.getState().addToast(t('common.saved'), 'success')
      setReason(null); onChanged()
    } catch (e) { setError(e.response?.data?.errors?.reason?.[0] ?? e.response?.data?.message ?? t('tpre.failed')) } finally { setBusy(null) }
  }
  const ask = (kind, type) => useUiStore.getState().openConfirm({
    title: t(`sdom.${kind}_title`, { domain: d.domain }), description: t(`sdom.${kind}_text`, { name: d.institution.name }), type, confirmLabel: t(`sdom.${kind}`), onConfirm: () => act(kind),
  })
  const dates = [['added', d.created_at], ['verified', d.dns_verified_at], ['checked', d.last_checked_at]].filter(([, v]) => v)
  return (
    <li className="flex flex-col gap-2 py-3" data-domain={d.domain}>
      <div className="flex flex-wrap items-center gap-2">
        <span className="break-all font-medium"><Ltr>{d.domain}</Ltr></span>
        <StatusBadge status={d.status} />
        {d.is_primary && <span className="text-xs font-medium text-primary-fg">{t('sdom.primary')}</span>}
      </div>
      <p className="text-sm">{d.institution.name} <span className="break-all text-content-muted">({t('sdom.default')}: <Ltr>{d.institution.default_host}</Ltr>)</span></p>
      <p className="text-xs text-content-muted">{dates.map(([k, v]) => t(`sdom.${k}`, { date: fmtDate(v, locale) })).join(' · ')}</p>
      {d.failure_reason && d.status !== 'dns_verified' && <p className="text-sm text-content-muted" dir="auto">{d.failure_reason}</p>}
      {error && <p className="text-sm text-red-700" role="alert">{error}</p>}
      {reason === null ? (
        <div className="flex flex-wrap gap-2">
          {d.status === 'dns_verified' && <Button write loading={busy === 'approve'} onClick={() => ask('approve', 'info')}>{t('sdom.approve')}</Button>}
          {d.status === 'dns_verified' && <Button variant="secondary" onClick={() => setReason('')}>{t('sdom.reject')}</Button>}
          <Button write variant="secondary" loading={busy === 'recheck'} onClick={() => act('recheck')}>{t('sdom.recheck')}</Button>
          {d.status !== 'disabled' && <Button write variant="ghost" loading={busy === 'disable'} onClick={() => ask('disable', 'danger')}>{t('sdom.disable')}</Button>}
        </div>
      ) : (
        <form className="flex flex-col gap-2 sm:max-w-lg" onSubmit={e => { e.preventDefault(); act('reject', { reason: reason.trim() }) }}>
          <Input label={t('sdom.reason')} name="reason" maxLength={255} hint={t('sdom.reason_hint')} value={reason} onChange={e => setReason(e.target.value)} />
          <div className="flex gap-2">
            <Button type="submit" variant="danger" disabled={!reason.trim()} loading={busy === 'reject'}>{t('sdom.reject')}</Button>
            <Button variant="ghost" onClick={() => setReason(null)}>{t('common.cancel')}</Button>
          </div>
        </form>
      )}
    </li>
  )
}

// D260 SAP.3 /super-admin/domains (docs/modules/custom-domain.md, D270): the domains waiting for approval first, then every other state
export default function SuperDomains() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [status, setStatus] = useState('dns_verified')
  const [search, setSearch] = useState('')
  const q = useInfiniteQuery({
    queryKey: [...KEY, status, search], initialPageParam: null, placeholderData: (old) => old,
    queryFn: ({ pageParam }) => api.get('/super/domains', { params: { status: status || undefined, search: search.trim() || undefined, cursor: pageParam ?? undefined } }).then(r => r.data),
    getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
  })
  const rows = q.data?.pages.flatMap(p => p.data) ?? []
  const meta = q.data?.pages[0].meta
  return (
    <div className="flex flex-col gap-4" data-testid="super-domains">
      <PageHeader title={t('sdom.title')} subtitle={t('sdom.subtitle')} />
      {meta && !meta.require_approval && <p className="rounded-token bg-primary-soft p-3 text-sm" role="note">{t('sdom.auto')}</p>}
      <Card className="flex flex-col gap-3">
        <div className="grid gap-3 sm:grid-cols-2">
          <Select name="status" label={t('sdom.filter')} value={status} onChange={e => setStatus(e.target.value)}
            options={[{ value: 'dns_verified', label: t('sdom.waiting', { n: fmtNumber(meta?.waiting ?? 0, locale) }) }, { value: '', label: t('sdom.all') }, ...STATUSES.map(s => ({ value: s, label: t(`status.${s}`) }))]} />
          <Input name="search" label={t('sdom.search')} maxLength={100} value={search} onChange={e => setSearch(e.target.value)} />
        </div>
        {q.isPending ? <Loader /> : q.isError ? <ErrorState onRetry={q.refetch} /> : !rows.length ? <EmptyState title={t(status === 'dns_verified' && !search ? 'sdom.empty_waiting' : 'sdom.empty')} /> : (
          <ul className="flex flex-col divide-y divide-line" data-testid="domain-list">{rows.map(d => <DomainRow key={d.id} d={d} onChanged={() => qc.invalidateQueries({ queryKey: KEY })} />)}</ul>
        )}
        {q.hasNextPage && <div><Button variant="secondary" onClick={() => q.fetchNextPage()} loading={q.isFetchingNextPage}>{t('common.more')}</Button></div>}
      </Card>
    </div>
  )
}
