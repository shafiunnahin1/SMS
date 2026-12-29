import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import PageHeader from '../../components/PageHeader'
import PrintTable from '../../features/print/PrintTable'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'
import Tabs from '../../ui/variants/Tabs'
import { entryUrl } from '../../features/branches/entryUrl'
import { useAuthStore } from '../../store/authStore'
import { usePageAccess } from '../../features/admin-panel/usePageRole'

const fieldErrors = (e) => Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, m]) => [k, m[0]]))
const TYPES = ['school', 'college', 'coaching']

// D250 MB.3 /admin/settings/branches: the head office's branches (open a new one - it waits for the platform), the comparative
// report, and "enter" (work in the branch as its admin; everything there is in the branch's audit log).
export default function Branches() {
  const { t } = useTranslation()
  const [tab, setTab] = useState('branches')
  const list = useQuery({ queryKey: ['branches'], queryFn: () => api.get('/branches').then(r => r.data.data) })
  return (
    <div className="flex flex-col gap-4" data-testid="branches-page">
      <PageHeader title={t('mb.title')}
        tabs={list.data && !list.data.is_branch && <Tabs items={['branches', 'report'].map(k => ({ key: k, label: t(`mb.tabs.${k}`) }))} value={tab} onChange={setTab} label={t('mb.title')} />} />
      <p className="text-sm text-content-muted">{t('mb.hint')}</p>
      {list.isPending ? <Loader type="skeleton" rows={3} /> : list.isError ? <ErrorState onRetry={list.refetch} />
        : list.data.is_branch ? <Card><p data-testid="is-branch">{t('mb.is_branch')}</p></Card>
        : <>
          {tab === 'branches' ? <BranchList rows={list.data.branches} /> : <Report />}
        </>}
    </div>
  )
}

function BranchList({ rows }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const blank = { name: '', branch_name: '', slug: '', institution_type: 'school', admin_name: '', admin_phone: '' }
  const [f, setF] = useState(blank)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(null)
  const mayEnter = useAuthStore(s => s.user?.role) === 'admin'   // D353 / D359: a branch session is the head's own, never given with a tick
  const viewOnly = usePageAccess() === 'view'                    // D353 (3): "view" reads the list and the comparison
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })
  const save = async (e) => {
    e.preventDefault(); setErrors({})
    try {
      await api.post('/branches', { name: f.name, branch_name: f.branch_name, slug: f.slug, institution_type: f.institution_type,
        admin: { name: f.admin_name, contact: { channel: 'phone', value: f.admin_phone } } })
      setF(blank); qc.invalidateQueries({ queryKey: ['branches'] })
    } catch (err) { setErrors(fieldErrors(err)) }
  }
  const enter = async (b) => {
    setBusy(b.id)
    try { const r = await api.post(`/branches/${b.id}/enter`); window.location.assign(entryUrl(r.data.data.host, r.data.data.code)) }
    catch { setBusy(null) /* shown by the interceptor */ }
  }
  return (
    <>
    <PrintTable caption={t('mb.tabs.branches')} head={[t('mb.f.branch_name'), t('mb.f.name'), t('mb.address'), t('academic.status')]}
      rows={rows.map(b => [b.branch_name || b.name, b.name, b.host, t(b.pending_activation ? 'mb.pending' : `mb.status.${b.status}`, b.status)])} />
    <div className="grid gap-4 lg:grid-cols-2" data-noprint>
      <Card>
        {!rows.length ? <EmptyState title={t('mb.none')} /> : <ul className="flex flex-col divide-y divide-line" data-testid="branch-list">{rows.map(b => (
          <li key={b.id} className="py-2 flex flex-wrap items-center gap-2" data-state={b.pending_activation ? 'pending' : b.status}>
            <div className="flex flex-col flex-1 min-w-0">
              <span className="font-medium" dir="auto">{b.branch_name || b.name}</span>
              <span className="text-xs text-content-muted"><Ltr>{b.host}</Ltr></span>
            </div>
            <span className="rounded-full px-2 py-0.5 text-xs bg-surface-muted text-content">{t(b.pending_activation ? 'mb.pending' : `mb.status.${b.status}`, b.status)}</span>
            {mayEnter && b.status === 'active' && <Button write variant="ghost" loading={busy === b.id} onClick={() => enter(b)} data-action="enter">{t('mb.enter')}</Button>}
          </li>))}</ul>}
      </Card>
      {!viewOnly && <Card>
        <form onSubmit={save} className="flex flex-col gap-3" data-testid="branch-form">
          <h2 className="font-semibold">{t('mb.open')}</h2>
          <Input name="name" label={t('mb.f.name')} value={f.name} onChange={set('name')} error={errors.name} />
          <Input name="branch_name" label={t('mb.f.branch_name')} value={f.branch_name} onChange={set('branch_name')} error={errors.branch_name} />
          <Input name="slug" ltr label={t('mb.f.slug')} value={f.slug} onChange={set('slug')} error={errors.slug} />
          <Select name="institution_type" label={t('mb.f.type')} value={f.institution_type} onChange={set('institution_type')} error={errors.institution_type}>
            {TYPES.map(k => <option key={k} value={k}>{t(`mb.types.${k}`)}</option>)}
          </Select>
          <Input name="admin_name" label={t('mb.f.admin_name')} value={f.admin_name} onChange={set('admin_name')} error={errors['admin.name']} />
          <Input name="admin_phone" ltr inputMode="tel" label={t('mb.f.admin_phone')} value={f.admin_phone} onChange={set('admin_phone')} error={errors['admin.contact.value']} />
          <p className="text-xs text-content-muted">{t('mb.open_hint')}</p>
          <Button type="submit" data-action="open">{t('mb.open')}</Button>
        </form>
      </Card>}
    </div>
    </>
  )
}

function Report() {
  const { t } = useTranslation()
  const r = useQuery({ queryKey: ['branches', 'report'], queryFn: () => api.get('/branches/report').then(x => x.data.data) })
  if (r.isPending) return <Loader type="skeleton" rows={3} />
  if (r.isError) return <ErrorState onRetry={r.refetch} />
  return (
    <Card className="overflow-x-auto">
      <p className="text-sm text-content-muted mb-2">{t('mb.report_hint', { month: r.data.month })}</p>
      <table className="w-full text-sm" data-testid="branch-report">
        <thead><tr className="text-start">{['name', 'students', 'attendance', 'collected', 'dues'].map(k => <th key={k} className="text-start p-2">{t(`mb.cols.${k}`)}</th>)}</tr></thead>
        <tbody>{r.data.rows.map(x => (
          <tr key={x.id} className="border-t border-line">
            <td className="p-2" dir="auto">{x.is_head_office ? t('mb.head_office') : (x.branch_name || x.name)}</td>
            <td className="p-2"><Ltr>{x.students}</Ltr></td>
            <td className="p-2"><Ltr>{x.attendance_today.rate === null ? '—' : `${x.attendance_today.rate}%`}</Ltr></td>
            <td className="p-2"><Ltr>{x.collected_this_month}</Ltr></td>
            <td className="p-2"><Ltr>{x.dues}</Ltr></td>
          </tr>))}</tbody>
      </table>
    </Card>
  )
}
