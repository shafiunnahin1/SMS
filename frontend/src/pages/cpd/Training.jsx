import FileUpload from '../../components/FileUpload'
import { useUploadProgress } from '../../features/upload/useUploadProgress'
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
import { Input, Select } from '../../components/FormField'
import { useStaffCan } from '../../features/staff/StaffDepartment'
import Tabs from '../../ui/variants/Tabs'
import { dhakaDay } from '../../i18n/format'

const fieldErrors = (e) => Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, m]) => [k, m[0]]))
const NOT_DONE = { hours: '', date: '', file: null }
const TYPES = ['workshop', 'seminar', 'online', 'conference', 'certification']
const FIELDS = ['title', 'provider', 'type', 'start_date', 'end_date', 'duration_hours', 'venue', 'cost', 'funded_by']

// D244 CPD.2 /admin/hr/training and /staff/training: programmes (add, edit; cost recorded only), one programme's teachers (enrol many,
// complete with hours and a certificate, cancel; a self-reported entry is corrected from the teacher's history), and the printable
// per-teacher report for a date range. Read-only staff see, change nothing.
export default function Training() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const canManage = useStaffCan('staff.cpd.manage')
  const [tab, setTab] = useState('programs')
  const [open, setOpen] = useState(null)
  const [range, setRange] = useState(() => ({ from: dhakaDay(-365), to: dhakaDay() }))
  const programs = useQuery({ queryKey: ['cpd', 'programs'], enabled: tab === 'programs', queryFn: () => api.get('/training-programs').then(r => r.data.data) })
  const program = useQuery({ queryKey: ['cpd', 'program', open], enabled: !!open, queryFn: () => api.get(`/training-programs/${open}`).then(r => r.data.data) })
  const report = useQuery({ queryKey: ['cpd', 'report', range.from, range.to], enabled: tab === 'report' || (!!open && canManage), queryFn: () => api.get('/hr/cpd-report', { params: range }).then(r => r.data.data) })
  const blank = { ...Object.fromEntries(FIELDS.map(k => [k, ''])), type: 'workshop', funded_by: 'institution' }
  const [f, setF] = useState(blank)
  const [editing, setEditing] = useState(null)
  const [errors, setErrors] = useState({})
  const [picked, setPicked] = useState([])
  const [typed, setDone] = useState(NOT_DONE)   // of one teacher (`id`): a certificate must not show under, or go to, another one
  const of = (row) => (typed.id === row.id ? typed : { ...NOT_DONE, id: row.id })
  const up = useUploadProgress()
  const [who, setWho] = useState(null)
  const [fix, setFix] = useState({})
  const history = useQuery({ queryKey: ['cpd', 'history', who], enabled: !!who, queryFn: () => api.get(`/teachers/${who}/trainings`).then(r => r.data.data) })
  const correct = async (row) => {
    if (fix[row.id] === undefined || fix[row.id] === '') return
    try { await api.put(`/teacher-trainings/${row.id}`, { duration_hours: fix[row.id] }); setFix({ ...fix, [row.id]: undefined }); refresh(); toast(t('cpd.saved')) } catch { /* interceptor */ }
  }
  const refresh = () => qc.invalidateQueries({ queryKey: ['cpd'] })
  const toast = (m) => useUiStore.getState().addToast(m)
  const set = (k) => (e) => setF({ ...f, [k]: e.target.value })

  const save = async (e) => {
    e.preventDefault(); setErrors({})
    const body = Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v === '' ? null : v]))
    try {
      if (editing) await api.put(`/training-programs/${editing}`, body); else await api.post('/training-programs', body)
      setF(blank); setEditing(null); refresh(); toast(t('cpd.saved')); setTab('programs')
    } catch (err) { setErrors(fieldErrors(err)) }
  }
  const edit = (p) => { setEditing(p.id); setF(Object.fromEntries(FIELDS.map(k => [k, p[k] ?? '']))); setErrors({}); setTab('add') }
  const enroll = async () => {
    try { const r = await api.post(`/training-programs/${open}/enroll`, { teacher_ids: picked }); setPicked([]); refresh(); toast(t('cpd.enrolled', { n: r.data.data.enrolled ?? picked.length })) } catch { /* interceptor */ }
  }
  const complete = async (row) => {
    const done = of(row)
    const fd = new FormData()
    fd.append('_method', 'PATCH'); fd.append('teacher_id', row.teacher_id)
    if (done.hours !== '') fd.append('duration_hours', done.hours)
    if (done.date) fd.append('completed_date', done.date)
    if (done.file) fd.append('certificate', done.file)
    try { await up.track(done.file, config => api.post(`/training-programs/${open}/complete`, fd, config)); setDone(NOT_DONE); refresh(); toast(t('cpd.completed')) } catch { /* interceptor */ }
  }
  const cancel = (row) => useUiStore.getState().openConfirm({ title: t('cpd.cancel'), description: t('cpd.cancel_hint', { name: row.teacher_name ?? '' }), confirmLabel: t('cpd.cancel'), type: 'danger',
    onConfirm: async () => { try { await api.patch(`/teacher-trainings/${row.id}/cancel`); refresh() } catch { /* interceptor */ } } })

  const enrolled = new Set((program.data?.trainings ?? []).filter(r => r.status !== 'cancelled').map(r => r.teacher_id))
  const tabs = ['programs', ...(canManage ? ['add'] : []), 'report']
  return (
    <div className="flex flex-col gap-4" data-testid="cpd">
      <PageHeader title={t('cpd.title')}
        tabs={<Tabs items={tabs.map(k => ({ key: k, label: t(`cpd.tabs.${k}`) }))} value={tab} onChange={(k) => { setTab(k); setOpen(null) }} label={t('cpd.title')} />} />
      {tab === 'programs' && !open && <Card>
        {programs.isPending ? <Loader type="skeleton" rows={3} /> : programs.isError ? <ErrorState onRetry={programs.refetch} /> : !programs.data.length ? <EmptyState title={t('cpd.none')} /> : (
          <ul className="flex flex-col divide-y divide-line" data-testid="programs">{programs.data.map(p => (
            <li key={p.id} className="py-2 flex flex-col gap-1" data-testid="program">
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-medium" dir="auto">{p.title}</span>
                <span className="text-xs text-content-muted">{t(`cpd.types.${p.type}`, { defaultValue: p.type ?? '' })}</span>
                <Ltr className="text-sm text-content-muted">{p.start_date} – {p.end_date}</Ltr>
              </div>
              <p className="text-sm text-content-muted" dir="auto">{[p.provider, p.venue].filter(Boolean).join(' · ')}{p.duration_hours != null && <> · {t('cpd.hours_n', { n: p.duration_hours })}</>} · {t('cpd.cost')}: <Ltr>{p.cost}</Ltr> ({t(`cpd.funded.${p.funded_by}`, { defaultValue: p.funded_by ?? '' })})</p>
              <p className="text-xs">{t('cpd.counts', { planned: p.planned_count, completed: p.completed_count })}</p>
              <div className="flex flex-wrap gap-2">
                <Button variant="ghost" onClick={() => setOpen(p.id)} data-action="open">{t('cpd.open')}</Button>
                {canManage && <Button variant="ghost" onClick={() => edit(p)} data-action="edit">{t('cpd.edit')}</Button>}
              </div>
            </li>
          ))}</ul>
        )}
      </Card>}
      {tab === 'programs' && open && <div className="grid gap-4 lg:grid-cols-2">
        <Card className="flex flex-col gap-3">
          <Button variant="ghost" onClick={() => setOpen(null)}>{t('cpd.back')}</Button>
          {program.isPending ? <Loader type="skeleton" rows={3} /> : program.isError ? <ErrorState onRetry={program.refetch} /> : <>
            <h2 className="font-semibold" dir="auto">{program.data.title}</h2>
            {!program.data.trainings.length ? <EmptyState title={t('cpd.no_teachers')} /> : (
              <ul className="flex flex-col divide-y divide-line" data-testid="trainees">{program.data.trainings.map(r => (
                <li key={r.id} className="py-2 flex flex-col gap-1" data-testid="trainee">
                  <div className="flex flex-wrap items-center gap-2">
                    <span dir="auto">{r.teacher_name}</span>
                    <span className="rounded-full bg-surface-muted px-2 py-0.5 text-xs">{t(`cpd.status.${r.status}`)}</span>
                    {r.completed_date && <Ltr className="text-xs text-content-muted">{r.completed_date}</Ltr>}
                    {r.duration_hours != null && <span className="text-xs text-content-muted">{t('cpd.hours_n', { n: r.duration_hours })}</span>}
                    {r.certificate_url && <a className="text-xs text-primary-fg underline" href={r.certificate_url} target="_blank" rel="noreferrer">{t('cpd.certificate')}</a>}
                  </div>
                  {canManage && r.status === 'planned' && <div className="flex flex-wrap items-end gap-2">
                    <Input name="hours" type="number" ltr label={t('cpd.f.duration_hours')} placeholder={String(program.data.duration_hours ?? '')} value={of(r).hours} onChange={(e) => setDone({ ...of(r), hours: e.target.value })} />
                    <Input name="date" type="date" ltr label={t('cpd.f.completed_date')} value={of(r).date} onChange={(e) => setDone({ ...of(r), date: e.target.value })} />
                    <FileUpload compact name="certificate" accept=".pdf,.jpg,.jpeg,.png,.webp" maxSize={5} label={t('cpd.certificate')} area={`${t('cpd.certificate')}: ${r.teacher_name}`} value={of(r).file} onChange={file => setDone({ ...of(r), file })} sent={typed.id === r.id ? up.sent : null} />
                    <Button onClick={() => complete(r)} data-action="complete">{t('cpd.complete')}</Button>
                  </div>}
                  {canManage && r.status !== 'cancelled' && <div><Button variant="ghost" onClick={() => cancel(r)} data-action="cancel">{t('cpd.cancel')}</Button></div>}
                </li>
              ))}</ul>
            )}
          </>}
        </Card>
        {canManage && <Card className="flex flex-col gap-3">
          <h2 className="font-semibold">{t('cpd.enroll_title')}</h2>
          {report.isPending ? <Loader type="skeleton" rows={3} /> : report.isError ? <ErrorState onRetry={report.refetch} /> : <>
            <ul className="flex flex-col divide-y divide-line text-sm" data-testid="enroll-list">{report.data.teachers.filter(x => !enrolled.has(x.teacher_id)).map(x => (
              <li key={x.teacher_id} className="py-1"><label className="flex items-center gap-2">
                <input type="checkbox" checked={picked.includes(x.teacher_id)} data-teacher={x.teacher_id}
                  onChange={() => setPicked(p => (p.includes(x.teacher_id) ? p.filter(y => y !== x.teacher_id) : [...p, x.teacher_id]))} />
                <span dir="auto">{x.name}</span>{x.employee_id && <Ltr className="text-content-muted">{x.employee_id}</Ltr>}
              </label></li>
            ))}</ul>
            <Button onClick={enroll} disabled={!picked.length} data-action="enroll">{t('cpd.enroll_n', { n: picked.length })}</Button>
          </>}
        </Card>}
      </div>}
      {tab === 'add' && canManage && <Card>
        <form className="flex flex-col gap-2" onSubmit={save} data-testid="program-form">
          <h2 className="font-semibold">{editing ? t('cpd.edit') : t('cpd.new')}</h2>
          <div className="grid gap-2 sm:grid-cols-2">
            <Input name="title" label={t('cpd.f.title')} value={f.title} onChange={set('title')} error={errors.title} required />
            <Input name="provider" label={t('cpd.f.provider')} value={f.provider} onChange={set('provider')} error={errors.provider} />
            <Select name="type" label={t('cpd.f.type')} value={f.type} onChange={set('type')} options={TYPES.map(k => ({ value: k, label: t(`cpd.types.${k}`) }))} />
            <Input name="venue" label={t('cpd.f.venue')} value={f.venue} onChange={set('venue')} error={errors.venue} />
            <Input name="start_date" type="date" ltr label={t('cpd.f.start_date')} value={f.start_date} onChange={set('start_date')} error={errors.start_date} required />
            <Input name="end_date" type="date" ltr label={t('cpd.f.end_date')} value={f.end_date} onChange={set('end_date')} error={errors.end_date} required />
            <Input name="duration_hours" type="number" ltr label={t('cpd.f.duration_hours')} value={f.duration_hours} onChange={set('duration_hours')} error={errors.duration_hours} />
            <Input name="cost" inputMode="decimal" ltr label={t('cpd.f.cost')} value={f.cost} onChange={set('cost')} error={errors.cost} />
            <Select name="funded_by" label={t('cpd.f.funded_by')} value={f.funded_by} onChange={set('funded_by')} options={['institution', 'teacher', 'external'].map(k => ({ value: k, label: t(`cpd.funded.${k}`) }))} />
          </div>
          <p className="text-xs text-content-muted">{t('cpd.cost_hint')}</p>
          <div className="flex gap-2"><Button type="submit" data-action="save-program">{t('common.save')}</Button>
            {editing && <Button variant="ghost" onClick={() => { setEditing(null); setF(blank); setTab('programs') }}>{t('common.cancel')}</Button>}</div>
        </form>
      </Card>}
      {tab === 'report' && <Card className="flex flex-col gap-3">
        <div className="flex flex-wrap items-end gap-2 print:hidden">
          <Input name="from" type="date" ltr label={t('cpd.from')} value={range.from} onChange={(e) => setRange({ ...range, from: e.target.value })} />
          <Input name="to" type="date" ltr label={t('cpd.to')} value={range.to} onChange={(e) => setRange({ ...range, to: e.target.value })} />
          <Button variant="secondary" onClick={() => window.print()} data-action="print">{t('cpd.print')}</Button>
        </div>
        {report.isPending ? <Loader type="skeleton" rows={3} /> : report.isError ? <ErrorState onRetry={report.refetch} /> : !report.data.teachers.length ? <EmptyState title={t('cpd.no_teachers')} /> : <>
          <p className="font-semibold" data-testid="cpd-total">{t('cpd.report_total', { hours: report.data.total_hours, n: report.data.total_trainings })}</p>
          <table className="w-full text-sm" data-testid="cpd-report"><thead><tr className="text-start text-content-muted">
            <th className="text-start">{t('cpd.teacher')}</th><th className="text-start">{t('cpd.trainings')}</th><th className="text-start">{t('cpd.hours')}</th></tr></thead>
            <tbody>{report.data.teachers.map(x => <tr key={x.teacher_id} className="border-t border-line"><td dir="auto">
              <button type="button" className="underline print:no-underline" onClick={() => setWho(x.teacher_id)} data-history={x.teacher_id}>{x.name}</button></td><td><Ltr>{x.trainings}</Ltr></td><td><Ltr>{x.hours}</Ltr></td></tr>)}</tbody>
          </table>
        </>}
        {who && <div className="flex flex-col gap-2 border-t border-line pt-3 print:hidden" data-testid="history">
          {history.isPending ? <Loader type="skeleton" rows={2} /> : history.isError ? <ErrorState onRetry={history.refetch} /> : <>
            <h2 className="font-semibold" dir="auto">{history.data.teacher.name} · {t('cpd.hours_n', { n: history.data.total_hours })}</h2>
            {!history.data.trainings.length ? <EmptyState title={t('cpd.none')} /> : <ul className="flex flex-col divide-y divide-line text-sm">{history.data.trainings.map(r => (
              <li key={r.id} className="py-2 flex flex-wrap items-end gap-2" data-testid="history-row">
                <span dir="auto">{r.title}</span>
                <span className="rounded-full bg-surface-muted px-2 py-0.5 text-xs">{t(`cpd.status.${r.status}`)}</span>
                {r.self_reported && <span className="text-xs text-content-muted">{t('cpd.self_reported')}</span>}
                {r.duration_hours != null && <span className="text-xs text-content-muted">{t('cpd.hours_n', { n: r.duration_hours })}</span>}
                {canManage && r.status !== 'cancelled' && <>
                  <Input name={`fix-${r.id}`} type="number" ltr label={t('cpd.f.duration_hours')} value={fix[r.id] ?? ''} onChange={(e) => setFix({ ...fix, [r.id]: e.target.value })} />
                  <Button variant="ghost" onClick={() => correct(r)} data-action="correct">{t('cpd.correct')}</Button>
                  <Button variant="ghost" onClick={() => cancel(r)} data-action="cancel">{t('cpd.cancel')}</Button>
                </>}
              </li>
            ))}</ul>}
          </>}
        </div>}
      </Card>}
    </div>
  )
}
