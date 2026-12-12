import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate, useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney, fmtNumber } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import StatusBadge from '../../components/StatusBadge'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import StatCard from '../../ui/variants/StatCard'
import { TYPES } from './Institutions'
import { OneTimePasswordCard, takeCredentials } from '../../features/super/OneTimePassword'

// Step 5.3 /super-admin/institutions/:id: numbers, suspend / activate, type, module overrides (default / on / off - the tenant's
// menu follows at once), and the SMS wallet: add or correct money by hand (D58) with its ledger.
export default function InstitutionDetail() {
  const { id } = useParams()
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['super', 'institution', id], queryFn: () => api.get(`/super/institutions/${id}`).then(r => r.data.data) })
  const [busy, setBusy] = useState(false)
  if (q.isPending) return <Loader type="page" />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const d = q.data
  const apply = (r) => { qc.setQueryData(['super', 'institution', id], takeCredentials(r.data.data)); qc.invalidateQueries({ queryKey: ['super', 'institutions'] }); useUiStore.getState().addToast(t('common.saved')) }
  const call = async (fn) => {
    setBusy(true)
    try { apply(await fn()) } catch (e) { const m = e.response?.data?.message; if (m) useUiStore.getState().addToast(m, 'error') } finally { setBusy(false) }
  }
  const toggle = () => useUiStore.getState().openConfirm({
    title: t(d.status === 'suspended' ? 'super.activate' : 'super.suspend'), description: t(d.status === 'suspended' ? 'super.activate_hint' : 'super.suspend_hint'),
    type: d.status === 'suspended' ? undefined : 'danger', onConfirm: () => call(() => api.patch(`/super/institutions/${id}/toggle`)),
  })
  // D170 (3): only for an eligible pending Super Admin-created first admin; the server rechecks and refuses a repeat
  const activateDirectly = () => useUiStore.getState().openConfirm({
    title: t('super.direct_activate'), description: t('super.direct_activate_hint'),
    onConfirm: () => call(() => api.post(`/super/institutions/${id}/direct-activation`)),
  })
  // D266 follow-up: a public self-registration waits here for "approve" / "reject" (D90); the server rechecks everything
  const review = async (decision, reason) => {
    setBusy(true)
    try {
      await api.post(`/super/institutions/${id}/approve-registration`, decision === 'reject' ? { decision, reason } : { decision })
      await qc.invalidateQueries({ queryKey: ['super', 'institution', id] }); qc.invalidateQueries({ queryKey: ['super', 'institutions'] })
      useUiStore.getState().addToast(t(decision === 'approve' ? 'super.review.approved' : 'super.review.rejected'))
    } catch (e) { const m = e.response?.data?.message; if (m) useUiStore.getState().addToast(m, 'error') } finally { setBusy(false) }
  }
  const approve = () => useUiStore.getState().openConfirm({
    title: t('super.review.approve'), description: t('super.review.approve_hint'), onConfirm: () => review('approve'),
  })
  const setModule = (key, value) => call(() => api.put(`/super/institutions/${id}`, { modules: { [key]: value === '' ? null : value === 'on' } }))

  return (
    <div className="flex flex-col gap-4" data-testid="institution-detail">
      <PageHeader title={<span dir="auto">{d.name}</span>} actions={
        <div className="flex flex-wrap gap-2">
          {d.direct_activation?.eligible && <Button onClick={activateDirectly} loading={busy} data-action="direct-activate">{t('super.direct_activate')}</Button>}
          {d.status !== 'inactive' && <Button variant={d.status === 'suspended' ? 'primary' : 'danger'} onClick={toggle} loading={busy} data-action="toggle">{t(d.status === 'suspended' ? 'super.activate' : 'super.suspend')}</Button>}
        </div>} />
      <OneTimePasswordCard institutionId={d.id} />
      {d.registration?.review_status === 'pending' && <RegistrationReview verified={d.registration.contact_verified} busy={busy} onApprove={approve} onReject={reason => review('reject', reason)} />}
      {d.registration?.review_status === 'rejected' && <p className="text-sm text-content-muted" data-testid="registration-rejected">{t('super.review.was_rejected')}</p>}
      <div className="flex flex-wrap items-center gap-3 text-sm">
        <StatusBadge status={d.status} /><Ltr>{d.host}</Ltr><span>{t(`dashboard.types.${d.institution_type}`)}</span>
      </div>
      <div className="grid gap-3 grid-cols-2 lg:grid-cols-4">
        <StatCard label={t('dashboard.students')} value={fmtNumber(d.students, locale)} />
        <StatCard label={t('dashboard.teachers')} value={fmtNumber(d.teachers, locale)} />
        <StatCard label={t('sms.balance')} value={fmtMoney(d.sms.balance, locale)} />
        <StatCard label={t('super.sms_route')} value={t(d.sms.own_enabled ? 'super.route_own' : d.sms.universal_enabled ? 'super.route_universal' : 'super.route_off')} />
      </div>
      <div className="grid gap-4 md:grid-cols-2">
        <Card className="flex flex-col gap-3">
          <h2 className="font-semibold">{t('super.profile')}</h2>
          <Select label={t('super.type')} value={d.institution_type} disabled={busy} onChange={e => call(() => api.put(`/super/institutions/${id}`, { institution_type: e.target.value }))}
            options={TYPES.map(s => ({ value: s, label: t(`dashboard.types.${s}`) }))} />
          <h3 className="font-medium">{t('super.admins')}</h3>
          {!d.admins.length ? <EmptyState /> : (
            <ul className="flex flex-col divide-y divide-line text-sm">
              {d.admins.map(a => <li key={a.id} className="h-row flex items-center justify-between gap-2"><span dir="auto">{a.name}</span><Ltr>{a.phone ?? a.email}</Ltr></li>)}
            </ul>
          )}
        </Card>
        <Card className="flex flex-col gap-2" data-testid="modules">
          <h2 className="font-semibold">{t('super.modules')}</h2>
          <p className="text-sm text-content-muted">{t('super.modules_hint')}</p>
          <ul className="flex flex-col divide-y divide-line">
            {d.modules.map(m => (
              <li key={m.key} className="flex items-center justify-between gap-2 py-1 text-sm">
                <span>{t(`super.module_names.${m.key}`, { defaultValue: m.key })} <StatusBadge status={m.enabled ? 'active' : 'inactive'} /></span>
                <Select aria-label={t(`super.module_names.${m.key}`, { defaultValue: m.key })} className="w-40" disabled={busy} data-module={m.key}
                  value={m.override === null ? '' : m.override ? 'on' : 'off'} onChange={e => setModule(m.key, e.target.value)}
                  options={[{ value: '', label: t(m.in_type ? 'super.default_on' : 'super.default_off') }, { value: 'on', label: t('super.force_on') }, { value: 'off', label: t('super.force_off') }]} />
              </li>
            ))}
          </ul>
        </Card>
      </div>
      <Handovers id={id} />   {/* D287 ADH.1 */}
      <Wallet d={d} onDone={apply} />
      {['suspended', 'expired'].includes(d.status) && <Purge d={d} />}
    </div>
  )
}

function Wallet({ d, onDone }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [v, setV] = useState({ amount: '', note: '' })
  const [errors, setErrors] = useState({})
  const [saving, setSaving] = useState(false)
  const save = async () => {
    setSaving(true); setErrors({})
    try {
      await api.post(`/super/institutions/${d.id}/sms-credits`, v)
      setV({ amount: '', note: '' })
      onDone({ data: await api.get(`/super/institutions/${d.id}`).then(r => r.data) })
      qc.invalidateQueries({ queryKey: ['super', 'institutions'] })
    } catch (e) {
      const r = e.response?.data
      if (r?.errors) setErrors(r.errors); else if (r?.message) useUiStore.getState().addToast(r.message, 'error')
    } finally { setSaving(false) }
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="wallet">
      <h2 className="font-semibold">{t('super.wallet')}</h2>
      <div className="grid gap-3 sm:grid-cols-3 items-end">
        <Input label={t('super.amount')} ltr inputMode="decimal" hint={t('super.amount_hint')} value={v.amount} onChange={e => setV(x => ({ ...x, amount: e.target.value }))} error={errors.amount?.[0]} name="amount" />
        <Input label={t('super.note')} value={v.note} onChange={e => setV(x => ({ ...x, note: e.target.value }))} error={errors.note?.[0]} name="note" />
        <Button onClick={save} loading={saving} data-action="adjust">{t('super.adjust')}</Button>
      </div>
      {!d.sms.transactions.length ? <EmptyState title={t('sms.no_ledger')} /> : (
        <ul className="flex flex-col divide-y divide-line text-sm">
          {d.sms.transactions.map(r => (
            <li key={r.id} className="py-2 flex flex-wrap items-center justify-between gap-2">
              <span>{t(`sms.types.${r.type}`, { defaultValue: r.type })} <span className="text-content-muted" dir="auto">{r.reference}</span></span>
              <span className="text-content-muted">{fmtDate(r.created_at, locale)}</span>
              <Ltr>{fmtMoney(r.amount, locale)} → {fmtMoney(r.balance_after, locale)}</Ltr>
            </li>
          ))}
        </ul>
      )}
    </Card>
  )
}

// Step 8.1 (D27, privacy-and-consent.md 5.3): remove an institution for good - only after 30 days suspended / expired, a dry run
// first, then the address typed again and the written confirmation that the institution was given its data
function Purge({ d }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [plan, setPlan] = useState(null)
  const [slug, setSlug] = useState('')
  const [handed, setHanded] = useState(false)
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const run = async (fn) => {
    setBusy(true); setError(null)
    try { await fn() } catch (e) { setError(e.response?.data?.message ?? t('privacy.failed')) } finally { setBusy(false) }
  }
  const dryRun = () => run(async () => setPlan((await api.post(`/super/tenant-purge/${d.id}/dry-run`)).data.data))
  const execute = () => run(async () => {
    await api.post(`/super/tenant-purge/${d.id}/execute`, { confirm_slug: slug, confirm_export_sent: handed })
    useUiStore.getState().addToast(t('super.purge.done'))
    qc.invalidateQueries({ queryKey: ['super'] })
    navigate('/super-admin/institutions')
  })
  const rows = plan ? Object.entries(plan.tables).filter(([, n]) => n > 0) : []
  return (
    <Card className="flex flex-col gap-3" data-testid="purge">
      <h2 className="font-semibold">{t('super.purge.title')}</h2>
      <p className="text-sm text-content-muted">{t('super.purge.hint')}</p>
      {error && <p className="text-sm text-red-600" role="alert">{error}</p>}
      {!plan ? <div><Button variant="secondary" onClick={dryRun} loading={busy} data-action="dry-run">{t('super.purge.dry_run')}</Button></div> : (
        <>
          <ul className="text-sm grid gap-1 sm:grid-cols-2" data-testid="purge-plan">
            {rows.map(([table, n]) => <li key={table} className="flex justify-between gap-2"><Ltr>{table}</Ltr><Ltr>{fmtNumber(n, locale)}</Ltr></li>)}
            <li className="flex justify-between gap-2"><span>{t('super.purge.files')}</span><Ltr>{fmtNumber(plan.files.private + plan.files.public, locale)}</Ltr></li>
          </ul>
          <Input label={t('super.purge.type_slug', { slug: d.slug })} ltr value={slug} onChange={e => setSlug(e.target.value)} name="confirm_slug" />
          <label className="flex items-start gap-2 text-sm">
            <input type="checkbox" checked={handed} onChange={e => setHanded(e.target.checked)} name="confirm_export_sent" className="mt-1 h-4 w-4 accent-[var(--color-primary)]" />
            {t('super.purge.handed_over')}
          </label>
          <div><Button variant="danger" onClick={execute} loading={busy} disabled={slug !== d.slug || !handed} data-action="purge">{t('super.purge.execute')}</Button></div>
        </>
      )}
    </Card>
  )
}

// D266 follow-up: approve only after the applicant verified their mobile; a rejection needs a short reason (kept on the registration)
function RegistrationReview({ verified, busy, onApprove, onReject }) {
  const { t } = useTranslation()
  const [reason, setReason] = useState('')
  return (
    <Card className="flex flex-col gap-3" data-testid="registration-review">
      <h2 className="font-semibold">{t('super.review.title')}</h2>
      <p className="text-sm text-content-muted">{t(verified ? 'super.review.verified' : 'super.review.not_verified')}</p>
      <div><Button onClick={onApprove} loading={busy} disabled={!verified} data-action="approve-registration">{t('super.review.approve')}</Button></div>
      <div className="flex flex-col gap-2 sm:flex-row sm:items-end">
        <div className="flex-1"><Input label={t('super.review.reason')} value={reason} maxLength={255} onChange={e => setReason(e.target.value)} name="reason" /></div>
        <Button variant="danger" onClick={() => onReject(reason.trim())} loading={busy} disabled={!reason.trim()} data-action="reject-registration">{t('super.review.reject')}</Button>
      </div>
    </Card>
  )
}

/** D287 (4) ADH.1: who handed the institution to whom, and when */
function Handovers({ id }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [open, setOpen] = useState(false)
  // Loaded only on request, so opening an institution makes no extra call.
  const q = useQuery({ queryKey: ['super', 'handovers', id], enabled: open, queryFn: () => api.get(`/super/institutions/${id}/admin-handovers`).then(r => r.data.data) })
  return (
    <Card className="flex flex-col gap-2" data-testid="admin-handovers">
      <h2 className="font-semibold">{t('adh.super_title')}</h2>
      {!open && <Button variant="secondary" onClick={() => setOpen(true)}>{t('adh.super_show')}</Button>}
      {open && q.isPending && <p className="text-sm text-muted">{t('common.loading')}</p>}
      {open && q.isError && <p className="text-sm text-danger">{t('common.error')}</p>}
      {open && q.isSuccess && !q.data.length && <p className="text-sm text-muted">{t('adh.super_empty')}</p>}
      {q.isSuccess && q.data.length > 0 && (
      <ul className="flex flex-col divide-y divide-line text-sm">
        {q.data.map(r => (
          <li key={r.id} className="h-row flex items-center justify-between gap-2">
            <span dir="auto">{t(r.action === 'admin.handover.created' ? 'adh.super_created' : 'adh.super_stepped_down')} · {r.user?.name}</span>
            <span>{fmtDate(r.created_at, locale)}</span>
          </li>
        ))}
      </ul>
      )}
    </Card>
  )
}
