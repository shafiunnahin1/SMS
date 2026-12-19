import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useAuthStore } from '../../../store/authStore'
import { useUiStore } from '../../../store/uiStore'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import Ltr from '../../../components/bidi/Ltr'
import { Input } from '../../../components/FormField'
import { ErrorState } from '../../../components/StateViews'

const errorOf = (e, t) => e?.response?.data?.message ?? t('common.error')

// D287 (4) ADH.1: hand the institution to a new admin - create their account (temporary password, shown once, changed at the
// first login), then step down (deactivated, never deleted). The last active admin cannot step down.
export default function AdminHandover() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const st = useQuery({ queryKey: ['admin-handover'], queryFn: () => api.get('/admin/handover').then(r => r.data.data) })
  const [f, setF] = useState({ name: '', phone: '', email: '' })
  const [temp, setTemp] = useState(null)   // only in memory; a reload loses it (the API never shows it again)
  const [sure, setSure] = useState(false)
  const create = useMutation({
    mutationFn: () => api.post('/admin/handover/new-admin', { name: f.name, phone: f.phone || null, email: f.email || null }).then(r => r.data.data),
    onSuccess: d => { setTemp(d); setF({ name: '', phone: '', email: '' }); qc.invalidateQueries({ queryKey: ['admin-handover'] }) },
  })
  const stepDown = useMutation({
    mutationFn: () => api.post('/admin/handover/step-down', { confirm: true }),
    onSuccess: () => { useUiStore.getState().addToast(t('adh.stepped_down')); useAuthStore.getState().clearAuth() },
  })
  if (st.isPending) return <Loader type="form" fields={4} />
  if (st.isError) return <ErrorState onRetry={st.refetch} />
  const set = k => e => setF({ ...f, [k]: e.target.value })
  return (
    <div className="flex flex-col gap-4" data-testid="admin-handover">
      <PageHeader title={t('adh.title')} subtitle={t('adh.subtitle')} />
      <Card>
        <h2 className="mb-2 font-semibold">{t('adh.active_admins')}</h2>
        <ul className="flex flex-col divide-y divide-line text-sm">
          {st.data.admins.map(a => (
            <li key={a.id} className="h-row flex items-center justify-between gap-2">
              <span dir="auto">{a.name}{a.is_me && ` (${t('adh.me')})`}{a.first_login_pending && ` · ${t('adh.first_login_pending')}`}</span>
              <Ltr>{a.phone ?? a.email}</Ltr>
            </li>
          ))}
        </ul>
      </Card>

      <Card>
        <h2 className="font-semibold">{t('adh.step1')}</h2>
        <p className="mb-2 text-sm text-content-muted">{t('adh.step1_hint')}</p>
        {temp ? (
          <div className="flex flex-col gap-2" role="alert" data-testid="temp-password">
            <p className="text-sm">{t('adh.temp_hint', { name: temp.admin.name })}</p>
            <Ltr className="select-all rounded-token bg-surface-muted px-3 py-2 font-mono text-lg">{temp.temporary_password}</Ltr>
            <div><Button onClick={() => setTemp(null)} data-action="temp-done">{t('adh.temp_done')}</Button></div>
          </div>
        ) : (
          <form className="grid gap-3 sm:grid-cols-3 sm:items-end" onSubmit={e => { e.preventDefault(); create.mutate() }}>
            <Input label={t('adh.name')} value={f.name} onChange={set('name')} required maxLength={100} />
            <Input label={t('adh.phone')} value={f.phone} onChange={set('phone')} ltr type="tel" maxLength={20} />
            <Input label={t('adh.email')} value={f.email} onChange={set('email')} ltr type="email" maxLength={100} />
            {create.isError && <p className="text-sm text-danger sm:col-span-3" role="alert">{errorOf(create.error, t)}</p>}
            <div className="sm:col-span-3"><Button type="submit" loading={create.isPending} data-action="create-admin">{t('adh.create')}</Button></div>
          </form>
        )}
      </Card>

      <Card>
        <h2 className="font-semibold">{t('adh.step2')}</h2>
        {!st.data.can_step_down ? <p className="text-sm text-content-muted" data-testid="last-admin">{t('adh.last_admin')}</p> : (
          <div className="flex flex-col gap-2">
            <p className="text-sm text-content-muted">{t('adh.step2_hint')}</p>
            <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={sure} onChange={e => setSure(e.target.checked)} data-action="sure" />{t('adh.sure')}</label>
            {stepDown.isError && <p className="text-sm text-danger" role="alert">{errorOf(stepDown.error, t)}</p>}
            <div><Button variant="danger" disabled={!sure} loading={stepDown.isPending} onClick={() => stepDown.mutate()} data-action="step-down">{t('adh.step_down')}</Button></div>
          </div>
        )}
      </Card>
    </div>
  )
}
