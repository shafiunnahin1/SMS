import { useState } from 'react'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '../../../api/axios'
import PageHeader from '../../../components/PageHeader'
import Loader from '../../../components/Loader'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import { Select } from '../../../components/FormField'
import { useUiStore } from '../../../store/uiStore'
import PageGrants from '../../../features/access/PageGrants'

const list = (r) => (Array.isArray(r.data.data) ? r.data.data : r.data.data?.data ?? [])

// D322 ACC.2 /admin/access: pick one teacher, staff member or accountant, then the admin menu with none / view / edit per page.
// The older teacher switches, per-teacher exceptions and department duties are no longer set here; their saved values keep working.
export default function PeopleAccess() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const toast = (m) => useUiStore.getState().addToast(m)
  const [person, setPerson] = useState('')
  const teachers = useQuery({ queryKey: ['teachers', 'access'], queryFn: () => api.get('/teachers', { params: { per_page: 100 } }).then(list) })
  const staff = useQuery({ queryKey: ['admin-staff', 'access'], queryFn: () => api.get('/admin/staff', { params: { per_page: 100 } }).then(list) })
  const grants = useQuery({ queryKey: ['page-grants'], queryFn: () => api.get('/admin/page-grants').then(r => r.data.data) })   // D312 DLG.4
  const people = [...(teachers.data ?? []).filter(x => x.user_id).map(x => ({ value: String(x.user_id), label: `${x.name} · ${t('access.teacher')}` })),
    ...(staff.data ?? []).map(x => ({ value: String(x.id), label: `${x.name} · ${t('access.staff')}` })),
    ...(grants.data?.people ?? []).filter(x => x.role === 'accountant').map(x => ({ value: String(x.user_id), label: `${x.name} · ${t('access.accountant')}` }))]
  const grantee = (grants.data?.people ?? []).find(x => String(x.user_id) === person) ?? (person ? { user_id: Number(person), pages: [], access: {} } : null)
  const run = async (fn) => { try { await fn(); toast(t('common.saved')); qc.invalidateQueries({ queryKey: ['page-grants'] }) } catch { /* the interceptor shows it */ } }
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('access.title')} />
      <p className="text-sm text-content-muted">{t('access.hint')}</p>
      <div className="max-w-md">
        <Select label={t('access.person')} placeholder={t('access.pick')} value={person} onChange={e => setPerson(e.target.value)} options={people} />
      </div>
      {!person ? <EmptyState title={t('access.pick_hint')} /> : grants.isPending ? <Loader type="cards" count={1} /> : grants.isError ? <ErrorState onRetry={grants.refetch} />
        : <PageGrants key={person} groups={grants.data.groups} person={grantee} run={run} />}
    </div>
  )
}
