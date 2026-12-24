import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useForm } from 'react-hook-form'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import { Copy, Globe } from 'lucide-react'
import api from '../../../api/axios'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import StatusBadge from '../../../components/StatusBadge'
import Ltr from '../../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import { Input } from '../../../components/FormField'
import { useUiStore } from '../../../store/uiStore'
import { useInstitutionStore } from '../../../store/institutionStore'
import { isRootDomain } from '../../../features/domain/rootDomain'
import { BuyDomain, Purchases } from '../../../features/domain/BuyDomain'

// D270 CDM.2 (docs/modules/custom-domain.md "Frontend"): /admin/settings/domain - the default address (always works), the
// institution's own domains, the one DNS record to add (always a CNAME to the platform target under D270; a root domain needs
// CNAME flattening / ALIAS, so the screen suggests www.), the status, "check now", make primary and remove. Every link comes from
// the backend (meta.default_url / meta.primary_url); the screen never joins a base URL itself. D281 CDM.4: buying a domain here (BuyDomain)
// sits beside adding one bought elsewhere; a bought domain's DNS is set by the platform, so it shows no record to add.
const WAITING = ['pending_dns', 'dns_verified']
function CopyButton({ value, label }) {
  const { t } = useTranslation()
  const [copied, setCopied] = useState(false)
  const copy = async () => { try { await navigator.clipboard.writeText(value); setCopied(true) } catch { setCopied(false) } }
  return (
    <Button variant="secondary" onClick={copy} aria-label={`${t('domain.copy')} ${label}`} data-testid={`copy-${label}`}>
      <Copy aria-hidden="true" className="h-4 w-4" />
      <span>{copied ? t('domain.copied') : t('domain.copy')}</span>
    </Button>
  )
}

function DnsRecord({ dns }) {
  const { t } = useTranslation()
  const rows = [['name', dns.name], ['type', dns.type], ['value', dns.value]]
  return (
    <dl className="grid gap-2" data-testid="dns-record">
      {rows.map(([k, v]) => (
        <div key={k} className="flex flex-wrap items-center gap-2">
          <dt className="w-full sm:w-28 text-sm text-content-muted">{t(`domain.dns_${k}`)}</dt>
          <dd className="min-w-0 flex-1 font-mono text-sm break-all"><Ltr>{v}</Ltr></dd>
          <CopyButton value={v} label={k} />
        </div>
      ))}
    </dl>
  )
}

function DomainCard({ d, meta, bought, settling, onChanged }) {
  const { t } = useTranslation()
  const toast = (m) => useUiStore.getState().addToast(m)
  const [busy, setBusy] = useState(null)
  const act = async (kind, call, done) => {
    setBusy(kind)
    try { await call(); onChanged(); if (done) toast(done) } catch { /* the interceptor shows it */ } finally { setBusy(null) }
  }
  const remove = () => useUiStore.getState().openConfirm({
    title: t('domain.remove_title', { domain: d.domain }), description: t('domain.remove_hint'), type: 'danger', confirmLabel: t('domain.remove'),
    onConfirm: () => act('remove', () => api.delete(`/admin/domains/${d.id}`), t('domain.removed')),
  })
  return (
    <Card className="flex flex-col gap-3" data-testid={`domain-${d.id}`}>
      <div className="flex flex-wrap items-center gap-2">
        <Globe aria-hidden="true" className="h-5 w-5 text-content-muted" />
        <span className="font-semibold break-all"><Ltr>{d.domain}</Ltr></span>
        <StatusBadge status={d.status} />
        {d.is_primary && <span className="text-xs font-medium text-primary-fg" data-testid="primary-mark">{t('domain.primary')}</span>}
      </div>
      {d.status === 'failed' && d.failure_reason && <p className="text-sm text-red-700" role="status">{d.failure_reason}</p>}
      {d.status === 'pending_dns' && d.failure_reason && <p className="text-sm text-content-muted">{d.failure_reason}</p>}
      {d.status === 'dns_verified' && <p className="text-sm text-content-muted">{t(meta.require_approval ? 'domain.awaiting_approval' : 'domain.awaiting_ssl')}</p>}
      {d.status === 'disabled' && <p className="text-sm text-content-muted">{d.failure_reason || t('domain.disabled_hint')}</p>}
      {bought && d.status !== 'active' && d.status !== 'disabled' && <p className="text-sm text-content-muted" data-testid="auto-setup">{t('domain.auto_setup')}</p>}
      {!bought && !settling && d.status !== 'active' && d.status !== 'disabled' && d.dns && (
        <div className="flex flex-col gap-2 rounded-token bg-surface-muted p-density">
          <p className="text-sm font-medium">{t('domain.instructions')}</p>
          <DnsRecord dns={d.dns} />
          {isRootDomain(d.domain) && <p className="text-sm text-content-muted" data-testid="root-note">{t('domain.root_note', { www: `www.${d.domain}` })}</p>}
          <p className="text-xs text-content-muted">{t('domain.dns_wait')}</p>
        </div>
      )}
      <div className="flex flex-wrap gap-2">
        {['pending_dns', 'failed'].includes(d.status) && (
          <Button write loading={busy === 'verify'} onClick={() => act('verify', () => api.post(`/admin/domains/${d.id}/verify`))}>{t('domain.verify')}</Button>
        )}
        {d.status === 'active' && !d.is_primary && (
          <Button write variant="secondary" loading={busy === 'primary'} onClick={() => act('primary', () => api.post(`/admin/domains/${d.id}/primary`), t('domain.primary_done'))}>{t('domain.make_primary')}</Button>
        )}
        <Button variant="danger" loading={busy === 'remove'} onClick={remove}>{t('domain.remove')}</Button>
      </div>
    </Card>
  )
}

function AddDomain({ onAdded }) {
  const { t } = useTranslation()
  const { register, handleSubmit, reset, setError, formState: { errors, isSubmitting } } = useForm()
  const submit = async (f) => {
    try {
      await api.post('/admin/domains', { domain: f.domain.trim() })
      reset({ domain: '' })
      onAdded()
    } catch (e) { Object.entries(e.response?.data?.errors ?? {}).forEach(([k, m]) => setError(k, { message: m[0] })) }
  }
  return (
    <Card data-write="1" className="flex flex-col gap-3">
      <h2 className="font-semibold">{t('domain.add_title')}</h2>
      <p className="text-sm text-content-muted">{t('domain.add_hint')}</p>
      <form onSubmit={handleSubmit(submit)} className="flex flex-col gap-3 sm:flex-row sm:items-end" noValidate>
        <Input label={t('domain.domain')} ltr placeholder="www.example.com" className="flex-1" error={errors.domain?.message}
          {...register('domain', { required: t('domain.required') })} />
        <Button type="submit" loading={isSubmitting}>{t('domain.add')}</Button>
      </form>
    </Card>
  )
}

export default function DomainSettings() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const webAddress = useInstitutionStore(s => s.institution?.web_address)
  const q = useQuery({
    queryKey: ['admin', 'domains'],
    queryFn: () => api.get('/admin/domains', { quietForbidden: true }).then(r => r.data),
    retry: false,
    refetchInterval: (query) => ((query.state.data?.data ?? []).some(d => WAITING.includes(d.status)) ? 30000 : false),
  })
  // D281 CDM.4: the bought domains and whether buying is on (asked only once the domain page itself answered)
  const pq = useQuery({
    queryKey: ['admin', 'domain-purchases'],
    queryFn: () => api.get('/admin/domain-purchases', { quietForbidden: true }).then(r => r.data),
    enabled: q.isSuccess,
    retry: false,
    refetchInterval: (query) => ((query.state.data?.data ?? []).some(p => p.status === 'pending') ? 30000 : false),
  })
  const refresh = () => { qc.invalidateQueries({ queryKey: ['admin', 'domains'] }); qc.invalidateQueries({ queryKey: ['admin', 'domain-purchases'] }) }
  const off = q.error?.response?.status === 403 && q.error?.response?.data?.error === 'feature_not_available'
  const meta = q.data?.meta ?? {}
  const domains = q.data?.data ?? []
  const purchases = pq.data?.data ?? []
  const canBuy = pq.data?.meta?.enabled === true
  const bought = new Set(purchases.filter(p => p.status === 'registered').map(p => p.domain))
  const room = domains.length < (meta.max_domains ?? 1)
  const defaultUrl = meta.default_url ?? (webAddress ? `https://${webAddress}` : null)

  if (q.isPending) return <Loader type="page" />
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('domain.title')} />
      <Card className="flex flex-col gap-2" data-testid="default-address">
        <h2 className="font-semibold">{t('domain.default_title')}</h2>
        <p className="text-sm text-content-muted">{t('domain.default_hint')}</p>
        {defaultUrl && (
          <div className="flex flex-wrap items-center gap-2">
            <span className="font-mono text-sm break-all"><Ltr>{defaultUrl}</Ltr></span>
            <CopyButton value={defaultUrl} label="default" />
          </div>
        )}
        {meta.primary_url && meta.primary_url !== meta.default_url && (
          <p className="text-sm" data-testid="primary-url">{t('domain.primary_url')}: <Ltr className="font-mono">{meta.primary_url}</Ltr></p>
        )}
      </Card>
      {off && (
        <Card className="flex flex-col gap-2" data-testid="domain-off">
          <h2 className="font-semibold">{t('domain.off_title')}</h2>
          <p className="text-sm text-content-muted">{t('domain.off_hint')}</p>
          <div><Link to="/admin/subscription" className="text-sm font-medium text-primary-fg underline">{t('domain.off_link')}</Link></div>
        </Card>
      )}
      {q.isError && !off && <ErrorState onRetry={() => q.refetch()} />}
      {q.isSuccess && (
        <>
          {canBuy && room && <p className="text-sm text-content-muted" data-testid="two-ways">{t('domain.two_ways')}</p>}
          {canBuy && room && <BuyDomain onBought={refresh} />}
          {room && <AddDomain onAdded={refresh} />}
          {domains.length === 0
            ? <Card><EmptyState title={t('domain.none')} description={t('domain.none_hint')} /></Card>
            : domains.map(d => <DomainCard key={d.id} d={d} meta={meta} bought={bought.has(d.domain)} settling={pq.isLoading} onChanged={refresh} />)}
          <Purchases items={purchases} />
        </>
      )}
    </div>
  )
}
