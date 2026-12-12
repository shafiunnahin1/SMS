import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useMutation, useQueryClient } from '@tanstack/react-query'
import { useNavigate, useParams } from 'react-router-dom'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import DataTable from '../../components/DataTable'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import Button from '../../components/Button'
import { Input, Select, Textarea } from '../../components/FormField'
import { EmptyState, ErrorState } from '../../components/StateViews'
import AdmissionForm from '../../features/students/AdmissionForm'   // D294 SAF.1
import { toFormData, multipart } from '../../features/students/formData'
import { batchLabel } from '../../lib/batchLabel'

// D287 TSA.1: a teacher sees every student (the list opens on own classes, the filter can be cleared). D294 SAF.1: any teacher edits
// any student's profile fields below and the admission form; status and class stay with the admin; the API audit-logs each change
export function TeacherStudents() {
  const { t } = useTranslation()
  const nav = useNavigate()
  const term = useTerms()
  const [q, setQ] = useState('')
  const [mine, setMine] = useState(true)
  const [programId, setProgramId] = useState('')
  const [batchId, setBatchId] = useState('')
  const [page, setPage] = useState(1)
  const programs = useQuery({ queryKey: ['programs'], queryFn: () => api.get('/programs').then(r => r.data.data) })
  const batches = useQuery({ queryKey: ['batches', { program_id: programId }], queryFn: () => api.get('/batches', { params: { program_id: programId || undefined } }).then(r => r.data.data) })
  const list = useQuery({
    queryKey: ['teacher-students', q, mine, programId, batchId, page],
    queryFn: () => api.get('/students', { params: { q: q || undefined, mine: mine ? 1 : undefined, program_id: programId || undefined, batch_id: batchId || undefined, page, per_page: 50 } }).then(r => r.data),
  })
  const reset = (fn) => (e) => { fn(e.target.type === 'checkbox' ? e.target.checked : e.target.value); setPage(1) }
  const cols = [
    { key: 'student_id', label: t('students.student_id'), render: r => <Ltr>{r.student_id}</Ltr> },
    { key: 'name', label: t('students.name'), primary: true, render: r => <span dir="auto">{r.name}</span> },
    { key: 'program', label: term('program'), render: r => <span dir="auto">{r.program?.name ?? '—'}</span> },
    { key: 'batch', label: term('batch'), render: r => <span dir="auto">{r.batch?.name ?? '—'}</span> },
    { key: 'year', label: t('students.year'), render: r => <Ltr>{r.batch?.academic_year ?? '—'}</Ltr> },
    { key: 'roll_no', label: t('students.roll'), render: r => <Ltr>{r.roll_no ?? '—'}</Ltr> },
  ]
  return (
    <div className="flex flex-col gap-4" data-testid="teacher-students">
      <PageHeader title={t('students.title')} />
      <div className="grid gap-3 sm:grid-cols-3 sm:items-end">
        <Input label={t('students.search_hint')} value={q} onChange={reset(setQ)} maxLength={50} />
        <Select aria-label={term('program')} value={programId} onChange={e => { setProgramId(e.target.value); setBatchId(''); setPage(1) }} data-testid="program-filter"
          options={[{ value: '', label: `${term('program')}: ${t('common.all')}` }, ...(programs.data ?? []).map(p => ({ value: String(p.id), label: p.name }))]} />
        <Select aria-label={term('batch')} value={batchId} onChange={reset(setBatchId)} data-testid="batch-filter"
          options={[{ value: '', label: `${term('batch')}: ${t('common.all')}` }, ...(batches.data ?? []).map(b => ({ value: String(b.id), label: batchLabel(b, { withProgram: !programId }) }))]} />
      </div>
      <div className="flex flex-wrap items-center justify-between gap-2">
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" checked={mine} onChange={reset(setMine)} data-action="mine" />
          {t('students.only_mine')}
        </label>
        {list.data?.meta && <span className="text-sm text-content-muted" data-testid="student-total">{t('students.total', { count: list.data.meta.total })}</span>}
      </div>
      <Card>
        <DataTable columns={cols} data={list.data?.data ?? []} loading={list.isPending} error={list.isError} onRetry={list.refetch}
          pagination={list.data?.meta ? { page: list.data.meta.current_page, last: list.data.meta.last_page, onChange: setPage } : null}
          onRowClick={r => nav(`/teacher/students/${r.id}`)} empty={<EmptyState title={t('common.empty')} />} />
      </Card>
    </div>
  )
}

export function TeacherStudentProfile() {
  const { t } = useTranslation()
  const term = useTerms()
  const { id } = useParams()
  const qc = useQueryClient()
  const [form, setForm] = useState(null)
  const one = useQuery({ queryKey: ['teacher-student', id], queryFn: () => api.get(`/students/${id}`).then(r => r.data.data) })
  const save = useMutation({
    mutationFn: v => api.post(`/students/${id}`, toFormData(v, 'put'), multipart),
    onSuccess: () => { setForm(null); qc.invalidateQueries({ queryKey: ['teacher-student', id] }) },
  })
  if (one.isPending) return <Loader type="form" fields={6} />
  if (one.isError) return <ErrorState onRetry={one.refetch} />
  const s = one.data
  const canEdit = true   // D294 SAF.1: any teacher edits any student's profile and admission form (status and class stay with the admin)
  const rows = [
    ['students.student_id', <Ltr key="i">{s.student_id}</Ltr>], ['students.guardian_phone', <Ltr key="p">{s.guardian_phone}</Ltr>],
    ['students.date_of_birth', s.date_of_birth && <Ltr key="d">{s.date_of_birth}</Ltr>], ['students.address', s.address],
  ]
  const set = k => e => setForm(f => ({ ...f, [k]: k === 'photo' ? e.target.files?.[0] : e.target.value }))
  return (
    <div className="flex flex-col gap-4" data-testid="teacher-student-profile">
      <PageHeader title={<span dir="auto">{s.name}</span>}
        actions={canEdit && !form && <Button onClick={() => setForm({ name: s.name ?? '', address: s.address ?? '', date_of_birth: s.date_of_birth ?? '', guardian_phone: s.guardian_phone ?? '' })} data-action="edit">{t('common.edit')}</Button>} />
      {form ? (
        <Card>
          <form className="flex flex-col gap-3" data-testid="teacher-student-form" onSubmit={e => { e.preventDefault(); save.mutate(form) }}>
            <Input label={t('students.name')} value={form.name} onChange={set('name')} required maxLength={150} />
            <Input label={t('students.guardian_phone')} value={form.guardian_phone} onChange={set('guardian_phone')} ltr required />
            <Input label={t('students.date_of_birth')} type="date" value={form.date_of_birth} onChange={set('date_of_birth')} ltr />
            <Textarea label={t('students.address')} value={form.address} onChange={set('address')} rows={2} />
            <Input label={t('students.photo')} type="file" accept="image/*" onChange={set('photo')} />
            {save.isError && <p className="text-sm text-danger" role="alert">{save.error?.response?.data?.message ?? t('common.error')}</p>}
            <div className="flex gap-2">
              <Button type="submit" loading={save.isPending} data-action="save">{t('common.save')}</Button>
              <Button type="button" variant="ghost" onClick={() => setForm(null)}>{t('common.cancel')}</Button>
            </div>
          </form>
        </Card>
      ) : (
        <Card className="flex flex-col gap-4 sm:flex-row">
          {s.photo_url && <img src={s.photo_url} alt={s.name} className="h-28 w-28 rounded-token object-cover" />}
          <dl className="grid flex-1 gap-x-6 gap-y-2 sm:grid-cols-2">
            {rows.map(([k, v]) => (
              <div key={k}><dt className="text-xs text-content-muted">{t(k)}</dt><dd dir="auto">{v || '—'}</dd></div>
            ))}
          </dl>
        </Card>
      )}
      <AdmissionForm student={s} canEdit onSaved={() => qc.invalidateQueries({ queryKey: ['teacher-student', id] })} />
      <Card>
        <h2 className="mb-2 font-semibold">{t('students.enrollments')}</h2>
        {(s.enrollments ?? []).length === 0 ? <EmptyState title={t('common.empty')} /> : (
          <ul className="flex flex-col gap-1 text-sm">
            {s.enrollments.map(e => <li key={e.id} dir="auto">{e.program?.name} — {term('batch')}: {e.batch?.name}</li>)}
          </ul>
        )}
      </Card>
    </div>
  )
}
