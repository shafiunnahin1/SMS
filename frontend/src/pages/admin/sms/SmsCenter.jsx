import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useInfiniteQuery, useQuery, useQueryClient } from '@tanstack/react-query'
import { usePageEdit, usePageRole } from '../../../features/admin-panel/usePageRole'
import { Link } from 'react-router-dom'
import { useUiStore } from '../../../store/uiStore'
import api from '../../../api/axios'
import { useLocale } from '../../../ui/I18nProvider'
import { fmtDate, fmtMoney, fmtNumber, fmtTime } from '../../../i18n/format'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import StatusBadge from '../../../components/StatusBadge'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import { Select } from '../../../components/FormField'
import Ltr from '../../../components/bidi/Ltr'
import StatCard from '../../../ui/variants/StatCard'

// Step 4.6 /admin/sms: balance and this month's use (GET /subscription/sms-credits) and the SMS log (GET /sms-logs, cursor).
// Sending happens on its own (absence alerts, receipts). D263: the bKash recharge and the ledger live on the wallet page.
export default function SmsCenter() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const credits = useQuery({ queryKey: ['sms', 'credits'], queryFn: () => api.get('/subscription/sms-credits', { params: { per_page: 1 } }).then(r => r.data) })
  const d = credits.data?.data
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('sms.title')} actions={<Link to="/admin/wallet" className="inline-flex items-center rounded-token bg-primary px-3 py-2 text-sm font-medium text-on-primary" data-action="to-wallet">{t('sms.to_wallet')}</Link>} />
      {credits.isPending ? <Loader type="cards" count={3} /> : credits.isError ? <ErrorState onRetry={credits.refetch} /> : (
        <div className="grid gap-3 grid-cols-2 lg:grid-cols-4" data-testid="sms-usage">
          <StatCard label={t('sms.balance')} value={fmtMoney(d.balance, locale)} />
          <StatCard label={t('sms.spent_this_month')} value={fmtMoney(d.spent_this_month, locale)} />
          <StatCard label={t('sms.log')} value={fmtNumber(d.sent_this_month, locale)} />
          <StatCard label={t('sms.rate')} value={fmtMoney(d.rate, locale)} />
        </div>
      )}
      <p className="text-sm text-content-muted">{t('sms.parts_hint', { rate: d ? fmtMoney(d.rate, locale) : '' })} {t('sms.wallet_hint')}</p>
      <SmsLog />
    </div>
  )
}

function SmsLog() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [status, setStatus] = useState('')
  const qc = useQueryClient()
  const edit = usePageEdit()   // D353 (3): the admin, or a person with this page ticked "edit"
  const canSend = usePageRole() === 'accountant' || edit   // D208: staff only read the history
  const [busy, setBusy] = useState(null)
  const log = useInfiniteQuery({
    queryKey: ['sms', 'logs', status], initialPageParam: null,
    queryFn: ({ pageParam }) => api.get('/sms-logs', { params: { per_page: 30, status: status || undefined, cursor: pageParam ?? undefined } }).then(r => r.data),
    getNextPageParam: (last) => last.meta.next_cursor ?? undefined,
  })
  const rows = log.data?.pages.flatMap(p => p.data) ?? []
  const pending = rows.filter(l => l.status === 'pending')
  const refresh = () => qc.invalidateQueries({ queryKey: ['sms', 'logs'] })
  const act = async (key, fn) => {
    setBusy(key)
    try { await fn() } catch { /* the interceptor shows the error */ } finally { setBusy(null); refresh() }
  }
  const sendOne = (id) => act(id, () => api.post(`/sms-logs/${id}/send`))
  const sendAll = () => act('all', async () => {
    const r = await api.post('/sms-logs/send-pending', { ids: pending.map(l => l.id) })
    useUiStore.getState().addToast(t('sms.manual.done', r.data.data))
  })
  const discard = (id) => useUiStore.getState().openConfirm({ title: t('sms.manual.discard'), description: t('sms.manual.discard_confirm'), type: 'danger',
    onConfirm: () => act(id, () => api.post(`/sms-logs/${id}/discard`)) })
  return (
    <Card className="flex flex-col gap-3">
      <div className="flex flex-wrap items-end justify-between gap-2">
      <Select label={t('academic.status')} placeholder={t('common.all')} value={status} onChange={e => setStatus(e.target.value)} className="sm:w-56"
        options={['sent', 'failed', 'pending', 'discarded'].map(s => ({ value: s, label: t(`sms.statuses.${s}`) }))} />
      {canSend && pending.length > 0 && <Button onClick={sendAll} loading={busy === 'all'} data-action="send-all">{t('sms.manual.send_all', { count: pending.length })}</Button>}
      </div>
      {log.isPending ? <Loader type="skeleton" rows={5} /> : log.isError ? <ErrorState onRetry={log.refetch} /> : !rows.length ? <EmptyState title={t('sms.no_log')} /> : (
        <ul className="flex flex-col divide-y divide-line" data-testid="sms-log">
          {rows.map(l => (
            <li key={l.id} className="py-2 flex flex-col gap-1">
              <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
                <span><Ltr>{l.to_phone}</Ltr> · <span className="text-content-muted">{l.sent_at && `${fmtDate(l.sent_at, locale)} ${fmtTime(l.sent_at, locale)}`}</span></span>
                <span className="inline-flex items-center gap-2">
                  <span className="text-xs text-content-muted">{t('sms.parts', { count: l.segments })}{l.fallback_used ? ` · ${t('sms.fallback')}` : ''}</span>
                  <StatusBadge status={l.status} />
                </span>
              </div>
              <p className="text-sm" dir="auto">{l.message}</p>
              {canSend && l.status === 'pending' && (
                <div className="flex gap-2">
                  <Button onClick={() => sendOne(l.id)} loading={busy === l.id} data-action="send">{t('sms.manual.send')}</Button>
                  <Button variant="secondary" onClick={() => discard(l.id)} disabled={busy === l.id} data-action="discard">{t('sms.manual.discard')}</Button>
                </div>
              )}
            </li>
          ))}
        </ul>
      )}
      {log.hasNextPage && <div><Button variant="secondary" onClick={() => log.fetchNextPage()} loading={log.isFetchingNextPage}>{t('common.more')}</Button></div>}
    </Card>
  )
}
