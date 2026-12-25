import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import api from '../../../api/axios'
import { useLocale } from '../../../ui/I18nProvider'
import { useUiStore } from '../../../store/uiStore'
import { useAuthStore } from '../../../store/authStore'
import { usePageEdit } from '../../../features/admin-panel/usePageRole'
import { useStaffDepartmentStore } from '../../../store/staffDepartmentStore'
import { RequireDepartment } from '../../../features/staff/StaffDepartment'
import { fmtMoney } from '../../../i18n/format'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import StatusBadge from '../../../components/StatusBadge'
import Loader from '../../../components/Loader'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import List from '../../../ui/variants/List'
import Modal from '../../../ui/variants/Modal'
import { Input, Select, Textarea } from '../../../components/FormField'
import Check from '../../../features/academic/Check'
import Ltr from '../../../components/bidi/Ltr'

const STATUSES = ['pending', 'approved', 'rejected']
const BASES = ['amount', 'percent']
const VALIDITIES = ['year', 'until', 'always']
const monthly = (period) => /^\d{4}-\d{2}$/.test(period ?? '')

// D275 ADF.4 /admin/fees/waivers (also the accountant's and the staff's): the discounts and discount requests. The principal
// (admin) gives one directly and decides requests (approve at most the requested value, reject with a reason, end a running one);
// anyone else who collects fees requests one on a due of a student - it changes nothing until approved. The server computes amounts.
export default function FeeWaivers({ canRequest = true }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const toast = useUiStore.getState().addToast
  const role = useAuthStore(s => s.user?.role)
  const isAdmin = usePageEdit()   // D353 (3): the admin, or a person with this page ticked "edit"
  const gives = isAdmin || role === 'accountant'   // D317 (H): a fee collector gives directly
  const [status, setStatus] = useState('')
  const [giver, setGiver] = useState('')   // D317 (H): the head teacher reviews by giver
  const [givers, setGivers] = useState({})
  const [page, setPage] = useState(1)
  const [form, setForm] = useState(null)      // { mode: 'new' | 'approve' | 'reject', row? }
  const list = useQuery({ queryKey: ['fees/waivers', status, giver, page], placeholderData: (p) => p,
    queryFn: () => api.get('/fees/waivers', { params: { status: status || undefined, given_by: giver || undefined, page } }).then(r => {
      const seen = Object.fromEntries((r.data.data ?? []).filter(w => w.given_by).map(w => [String(w.given_by.id), w.given_by.name]))
      setGivers(g => ({ ...g, ...seen }))
      return r.data
    }) })

  const send = async (method, url, body) => {
    try {
      await api[method](url, body)
      toast(t('common.saved'))
      qc.invalidateQueries({ queryKey: ['fees/waivers'] })
      setForm(null)
      return null
    } catch (e) { return e.response?.data?.errors ?? {} }
  }
  const end = (r) => useUiStore.getState().openConfirm({ title: t('fees.waivers.end'), description: t('fees.waivers.end_confirm'), type: 'danger',
    confirmLabel: t('fees.waivers.end'), onConfirm: () => send('patch', `/fees/waivers/${r.id}/end`, {}) })

  const shown = (r) => (r.basis === 'percent' ? <Ltr>{`${r.value}%`}</Ltr> : <Ltr>{fmtMoney(r.value, locale)}</Ltr>)
  const span = (r) => (r.period ? <Ltr>{r.period === 'once' ? t('fees.frequencies.once') : r.period}</Ltr>
    : <Ltr>{`${r.valid_from ?? ''} – ${r.valid_until ?? '∞'}`}</Ltr>)
  const columns = [
    { key: 'student', label: t('fees.waivers.student'), primary: true, render: r => <span><bdi>{r.student?.name}</bdi> <span className="text-xs text-content-muted"><Ltr>{r.student?.student_id}</Ltr></span></span> },
    { key: 'category', label: t('fees.waivers.category'), render: r => <bdi>{r.fee_category?.name}</bdi> },
    { key: 'value', label: t('fees.waivers.value'), numeric: true, render: shown },
    { key: 'given_by', label: t('fees.waivers.given_by'), render: r => <bdi>{r.given_by?.name ?? '—'}</bdi> },
    { key: 'period', label: t('fees.waivers.period'), render: span },
    { key: 'status', label: t('fees.waivers.status'), render: r => <span className="inline-flex flex-wrap items-center gap-1"><StatusBadge status={r.status} />
      {r.status === 'approved' && <span className="text-xs text-content-muted">{t(r.running ? 'fees.waivers.running' : 'fees.waivers.ended')}</span>}</span> },
    { key: 'reason', label: t('fees.waivers.reason'), render: r => <span dir="auto">{r.rejection_reason ?? r.reason ?? '—'}</span> },
    ...(isAdmin ? [{ key: 'actions', label: t('common.actions'), action: true, render: r => <div className="flex flex-wrap gap-1">
      {r.status === 'pending' && <Button variant="ghost" onClick={() => setForm({ mode: 'approve', row: r })} data-action="approve">{t('fees.waivers.approve')}</Button>}
      {r.status === 'pending' && <Button variant="danger" onClick={() => setForm({ mode: 'reject', row: r })} data-action="reject">{t('fees.waivers.reject')}</Button>}
      {r.status === 'approved' && r.running && <Button variant="ghost" onClick={() => end(r)} data-action="end">{t('fees.waivers.end')}</Button>}
    </div> }] : []),
  ]
  const meta = list.data?.meta
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('fees.waivers.title')} subtitle={t('fees.waivers.intro')}
        actions={canRequest && <Button onClick={() => setForm({ mode: 'new' })} data-action="new"><Plus aria-hidden="true" className="h-4 w-4" />{t(gives ? 'fees.waivers.new' : 'fees.waivers.request')}</Button>} />
      <Card className="flex flex-col gap-3">
        <Select label={t('fees.waivers.status')} value={status} onChange={e => { setStatus(e.target.value); setPage(1) }} className="sm:w-60" data-testid="status-filter"
          options={[{ value: '', label: t('fees.waivers.all') }, ...STATUSES.map(s => ({ value: s, label: t(`fees.waivers.statuses.${s}`) }))]} />
        <Select label={t('fees.waivers.given_by')} value={giver} onChange={e => { setGiver(e.target.value); setPage(1) }} className="sm:w-60" data-testid="giver-filter"
          options={[{ value: '', label: t('fees.waivers.all') }, ...Object.entries(givers).map(([value, label]) => ({ value, label }))]} />
        {list.isSuccess && !list.data.data.length ? <EmptyState title={t('fees.waivers.none')} /> : (
          <List columns={columns} rows={list.data?.data ?? []} loading={list.isPending} error={list.isError} onRetry={list.refetch}
            pagination={meta ? { page: meta.current_page, last: meta.last_page, onChange: setPage } : null} />)}
      </Card>
      {form?.mode === 'new' && <RequestModal isAdmin={gives} onClose={() => setForm(null)} onSubmit={(b) => send('post', '/fees/waivers', b)} />}
      {form?.mode === 'approve' && <DecideModal title={t('fees.waivers.approve')} field="value" label={t('fees.waivers.approve_value')} ltr
        onClose={() => setForm(null)} onSubmit={(v) => send('patch', `/fees/waivers/${form.row.id}/approve`, v ? { value: v } : {})} />}
      {form?.mode === 'reject' && <DecideModal title={t('fees.waivers.reject')} field="rejection_reason" label={t('fees.waivers.rejection_reason')} required
        onClose={() => setForm(null)} onSubmit={(v) => send('patch', `/fees/waivers/${form.row.id}/reject`, { rejection_reason: v })} />}
    </div>
  )
}

function DecideModal({ title, field, label, ltr = false, required = false, onClose, onSubmit }) {
  const { t } = useTranslation()
  const [value, setValue] = useState('')
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const submit = async (e) => {
    e.preventDefault()
    if (required && !value.trim()) { setError(label); return }
    setBusy(true)
    const errors = await onSubmit(value.trim())
    setBusy(false)
    if (errors) setError(errors[field]?.[0] ?? null)
  }
  return (
    <Modal open onClose={onClose} title={title}>
      <form onSubmit={submit} className="flex flex-col gap-3" noValidate data-testid="decide-form">
        {ltr ? <Input label={label} ltr inputMode="decimal" value={value} onChange={e => setValue(e.target.value)} error={error} name={field} />
          : <Textarea label={label} value={value} onChange={e => setValue(e.target.value)} error={error} name={field} />}
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button>
          <Button type="submit" loading={busy}>{title}</Button>
        </div>
      </form>
    </Modal>
  )
}

// A discount (or request) on one due of a student: find the student, pick a due line (its fee head and month / year); a monthly
// line can instead cover every month of a validity. GET /fees/dues is readable by everyone who collects fees.
function RequestModal({ isAdmin, onClose, onSubmit }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [q, setQ] = useState('')
  const [student, setStudent] = useState(null)
  const [f, setF] = useState({ key: '', basis: 'percent', value: '', every: false, validity: 'year', valid_until: '', reason: '' })
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(false)
  const set = (k) => (e) => setF(v => ({ ...v, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value }))
  const search = useQuery({ queryKey: ['students', 'find', q], enabled: q.length >= 2 && !student,
    queryFn: () => api.get('/students', { params: { q, per_page: 8 } }).then(r => r.data.data) })
  const dues = useQuery({ queryKey: ['dues', student?.id], enabled: Boolean(student),
    queryFn: () => api.get('/fees/dues', { params: { student_id: student.id } }).then(r => r.data.data) })
  const line = (dues.data?.lines ?? []).find(l => l.key === f.key)
  const every = Boolean(line && monthly(line.period) && f.every)

  const submit = async (e) => {
    e.preventDefault()
    if (!line) { setErrors({ key: [t('fees.category')] }); return }
    setBusy(true)
    const body = { student_id: student.id, fee_category_id: line.fee_category_id, basis: f.basis, value: f.value, reason: f.reason || undefined,
      ...(every ? { validity: f.validity, valid_until: f.validity === 'until' ? f.valid_until : undefined } : { period: line.period }) }
    const errs = await onSubmit(body)
    setBusy(false)
    if (errs) setErrors(errs)
  }
  const err = (k) => errors[k]?.[0]
  return (
    <Modal open onClose={onClose} title={t(isAdmin ? 'fees.waivers.new' : 'fees.waivers.request')}>
      <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2" noValidate data-testid="waiver-form">
        {!student ? (
          <div className="sm:col-span-2 flex flex-col gap-2">
            <Input type="search" label={t('fees.waivers.find_student')} placeholder={t('students.search_hint')} value={q} onChange={e => setQ(e.target.value)} error={err('student_id')} />
            {q.length >= 2 && (search.isPending ? <Loader type="skeleton" rows={2} /> : search.isError ? <ErrorState onRetry={search.refetch} />
              : !search.data.length ? <EmptyState /> : (
                <ul className="flex flex-col gap-1" data-testid="waiver-students">
                  {search.data.map(s => <li key={s.id}><button type="button" onClick={() => setStudent(s)} className="w-full text-start px-3 h-row rounded-token hover:bg-primary-soft flex items-center justify-between gap-2">
                    <span dir="auto">{s.name}</span><span className="text-sm text-content-muted"><Ltr>{s.student_id}</Ltr></span></button></li>)}
                </ul>))}
          </div>
        ) : (
          <>
            <p className="sm:col-span-2 font-medium"><bdi>{student.name}</bdi> <span className="text-sm text-content-muted"><Ltr>{student.student_id}</Ltr></span></p>
            {dues.isPending ? <div className="sm:col-span-2"><Loader type="skeleton" rows={2} /></div> : dues.isError ? <div className="sm:col-span-2"><ErrorState onRetry={dues.refetch} /></div>
              : !dues.data.lines.length ? <div className="sm:col-span-2"><EmptyState title={t('fees.no_dues')} /></div> : (
                <Select className="sm:col-span-2" label={t('fees.waivers.category')} placeholder="—" value={f.key} onChange={set('key')} name="key" error={err('key') ?? err('fee_category_id')}
                  options={dues.data.lines.map(l => ({ value: l.key, label: `${l.category} · ${l.period} · ${fmtMoney(l.amount, locale)}` }))} />)}
            <Select label={t('fees.waivers.basis')} value={f.basis} onChange={set('basis')} name="basis" error={err('basis')}
              options={BASES.map(b => ({ value: b, label: t(`fees.waivers.bases.${b}`) }))} />
            <Input label={t('fees.waivers.value')} ltr inputMode="decimal" value={f.value} onChange={set('value')} name="value" error={err('value')} />
            {line && monthly(line.period) && <div className="sm:col-span-2"><Check label={t('fees.waivers.every_month')} checked={f.every} onChange={set('every')} name="every" /></div>}
            {every && <Select label={t('fees.waivers.validity')} value={f.validity} onChange={set('validity')} name="validity" error={err('validity')}
              options={VALIDITIES.map(v => ({ value: v, label: t(`fees.waivers.validities.${v}`) }))} />}
            {every && f.validity === 'until' && <Input label={t('fees.waivers.valid_until')} type="date" ltr value={f.valid_until} onChange={set('valid_until')} name="valid_until" error={err('valid_until')} />}
            <Textarea className="sm:col-span-2" label={t('fees.waivers.reason')} value={f.reason} onChange={set('reason')} name="reason" error={err('reason')} />
            {err('period') && <p className="sm:col-span-2 text-xs text-red-600">{err('period')}</p>}
          </>
        )}
        <div className="sm:col-span-2 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button>
          <Button type="submit" loading={busy} disabled={!student} data-action="save">{t('common.save')}</Button>
        </div>
      </form>
    </Modal>
  )
}

/** D275 ADF.4: the staff list needs staff.fee_waiver.index; asking needs .request plus finding the student and reading the dues */
export function StaffFeeWaivers() {
  const keys = useStaffDepartmentStore(s => s.permissions)
  const canRequest = ['staff.fee_waiver.request', 'staff.student.index', 'staff.fee.dues'].every(k => keys.includes(k))
  return <RequireDepartment permission="staff.fee_waiver.index"><FeeWaivers canRequest={canRequest} /></RequireDepartment>
}
