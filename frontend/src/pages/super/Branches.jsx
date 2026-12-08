import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input } from '../../components/FormField'

const KEY = ['super', 'branches']
const fieldErrors = (e) => Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, m]) => [k, m[0]]))

// D250 MB.3 /super-admin/branches: head offices and their branches; a branch a head office opened waits here until the Super Admin
// chooses its modules and activates it (the branch admin's temporary password shows once); link / unlink existing institutions.
export default function SuperBranches() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const list = useQuery({ queryKey: KEY, queryFn: () => api.get('/super/branches').then(r => r.data.data) })
  const [activating, setActivating] = useState(null)
  const [shown, setShown] = useState(null)
  const refresh = () => qc.invalidateQueries({ queryKey: KEY })
  const unlink = (b) => useUiStore.getState().openConfirm({ title: t('mb.unlink'), description: t('mb.unlink_hint', { name: b.name }), confirmLabel: t('mb.unlink'),
    onConfirm: async () => { try { await api.post(`/super/branches/${b.id}/unlink`); refresh() } catch { /* shown by the interceptor */ } } })
  return (
    <div className="flex flex-col gap-4" data-testid="super-branches">
      <PageHeader title={t('mb.super_title')} />
      {shown && <div className="flex flex-col gap-1 rounded border border-primary bg-primary-soft p-3 text-sm" data-testid="branch-password">
        <p className="font-semibold">{t('mb.password_once', { name: shown.name })}</p>
        <p><Ltr><span className="break-all">{shown.password}</span></Ltr></p>
        <Button variant="ghost" onClick={() => setShown(null)}>{t('mb.copied')}</Button>
      </div>}
      {activating && <Activate branch={activating} onDone={(r) => { setActivating(null); if (r) { setShown(r); refresh() } }} />}
      <Card>{list.isPending ? <Loader type="skeleton" rows={3} /> : list.isError ? <ErrorState onRetry={list.refetch} />
        : !list.data.length ? <EmptyState title={t('mb.no_heads')} />
        : <ul className="flex flex-col gap-4" data-testid="head-list">{list.data.map(h => (
          <li key={h.id} className="flex flex-col gap-1">
            <span className="font-semibold" dir="auto">{h.name} <Ltr>#{h.id}</Ltr></span>
            <ul className="flex flex-col divide-y divide-line ps-4">{h.branches.map(b => (
              <li key={b.id} className="py-2 flex flex-wrap items-center gap-2" data-state={b.pending_activation ? 'pending' : b.status}>
                <span className="flex-1" dir="auto">{b.branch_name || b.name} <Ltr>#{b.id} · {b.host}</Ltr></span>
                <span className="rounded-full px-2 py-0.5 text-xs bg-surface-muted text-content">{t(b.pending_activation ? 'mb.pending' : `mb.status.${b.status}`, b.status)}</span>
                {b.pending_activation && <Button onClick={() => setActivating(b)} data-action="activate">{t('mb.activate')}</Button>}
                <Button variant="ghost" onClick={() => unlink(b)} data-action="unlink">{t('mb.unlink')}</Button>
              </li>))}</ul>
          </li>))}</ul>}
      </Card>
      <Link_ onDone={refresh} />
    </div>
  )
}

function Activate({ branch, onDone }) {
  const { t } = useTranslation()
  const detail = useQuery({ queryKey: ['super', 'institution', branch.id], queryFn: () => api.get(`/super/institutions/${branch.id}`).then(r => r.data.data) })
  const [picked, setPicked] = useState(null)
  const [busy, setBusy] = useState(false)
  const modules = detail.data?.modules ?? []
  const chosen = picked ?? modules.filter(m => m.in_type).map(m => m.key)
  const toggle = (k) => setPicked(chosen.includes(k) ? chosen.filter(x => x !== k) : [...chosen, k])
  const go = async () => {
    setBusy(true)
    try { const r = await api.post(`/super/branches/${branch.id}/activate`, { modules: chosen }); onDone({ name: branch.name, password: r.data.data.credentials.temporary_password }) }
    catch { setBusy(false) }
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="activate-form">
      <h2 className="font-semibold" dir="auto">{t('mb.activate_title', { name: branch.branch_name || branch.name })}</h2>
      <p className="text-sm text-content-muted">{t('mb.activate_hint')}</p>
      {detail.isPending ? <Loader type="skeleton" rows={2} /> : detail.isError ? <ErrorState onRetry={detail.refetch} />
        : <div className="grid gap-1 sm:grid-cols-3">{modules.map(m => (
          <label key={m.key} className="flex items-center gap-2 text-sm"><input type="checkbox" checked={chosen.includes(m.key)} onChange={() => toggle(m.key)} /><Ltr>{m.key}</Ltr></label>))}</div>}
      <div className="flex gap-2">
        <Button loading={busy} onClick={go} data-action="confirm-activate">{t('mb.activate')}</Button>
        <Button variant="ghost" onClick={() => onDone(null)}>{t('mb.cancel')}</Button>
      </div>
    </Card>
  )
}

function Link_({ onDone }) {
  const { t } = useTranslation()
  const blank = { head_office_id: '', branch_id: '', branch_name: '' }
  const [f, setF] = useState(blank)
  const [errors, setErrors] = useState({})
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })
  const save = async (e) => {
    e.preventDefault(); setErrors({})
    try {
      await api.post('/super/branches/link', { head_office_id: Number(f.head_office_id), branch_id: Number(f.branch_id), branch_name: f.branch_name || null })
      setF(blank); onDone()
    } catch (err) { setErrors(fieldErrors(err)) }
  }
  return (
    <Card>
      <form onSubmit={save} className="flex flex-wrap items-end gap-3" data-testid="link-form">
        <Input name="head_office_id" ltr inputMode="numeric" className="w-36" label={t('mb.f.head_id')} value={f.head_office_id} onChange={set('head_office_id')} error={errors.head_office_id} />
        <Input name="branch_id" ltr inputMode="numeric" className="w-36" label={t('mb.f.branch_id')} value={f.branch_id} onChange={set('branch_id')} error={errors.branch_id} />
        <Input name="branch_name" label={t('mb.f.branch_name')} value={f.branch_name} onChange={set('branch_name')} error={errors.branch_name} />
        <Button type="submit" data-action="link">{t('mb.link')}</Button>
      </form>
    </Card>
  )
}
