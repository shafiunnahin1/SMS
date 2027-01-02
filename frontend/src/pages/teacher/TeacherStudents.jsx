import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useNavigate, useParams } from 'react-router-dom'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import DataTable from '../../components/DataTable'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { Input, Select } from '../../components/FormField'
import { EmptyState, ErrorState } from '../../components/StateViews'
import StudentPassword from '../../features/students/StudentPassword'   // D381 STPW.1
import StudentFormCard from '../../features/students/StudentFormCard'   // D315 SF.2: the one form
import { batchLabel, batchName } from '../../lib/batchLabel'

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
    { key: 'batch', label: term('batch'), render: r => <span dir="auto">{batchName(r.batch) || '—'}</span> },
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
  const one = useQuery({ queryKey: ['teacher-student', id], queryFn: () => api.get(`/students/${id}`).then(r => ({ ...r.data.data, can_manage_password: r.data.can_manage_password })) })
  if (one.isPending) return <Loader type="form" fields={6} />
  if (one.isError) return <ErrorState onRetry={one.refetch} />
  const s = one.data
  const canEdit = true   // D294 SAF.1: any teacher edits any student's profile and admission form (status and class stay with the admin)
  const rows = [
    ['students.student_id', <Ltr key="i">{s.student_id}</Ltr>], ['students.guardian_phone', <Ltr key="p">{s.guardian_phone}</Ltr>],
    ['students.date_of_birth', s.date_of_birth && <Ltr key="d">{s.date_of_birth}</Ltr>], ['students.address', s.address],
  ]
  return (
    <div className="flex flex-col gap-4" data-testid="teacher-student-profile">
      <PageHeader title={<span dir="auto">{s.name}</span>} />
      <Card className="flex flex-col gap-4 sm:flex-row">
        {s.photo_url && <img src={s.photo_url} alt={s.name} className="h-28 w-28 rounded-token object-cover" />}
        <dl className="grid flex-1 gap-x-6 gap-y-2 sm:grid-cols-2">
          {rows.map(([k, v]) => (
            <div key={k}><dt className="text-xs text-content-muted">{t(k)}</dt><dd dir="auto">{v || '—'}</dd></div>
          ))}
        </dl>
      </Card>
      {s.can_manage_password && !s.anonymized_at && <StudentPassword key={s.id} student={s} />}
      <StudentFormCard student={s} canEdit={canEdit} onSaved={() => qc.invalidateQueries({ queryKey: ['teacher-student', id] })} />
      <Card>
        <h2 className="mb-2 font-semibold">{t('students.enrollments')}</h2>
        {(s.enrollments ?? []).length === 0 ? <EmptyState title={t('common.empty')} /> : (
          <ul className="flex flex-col gap-1 text-sm">
            {s.enrollments.map(e => <li key={e.id} dir="auto">{e.program?.name} — {term('batch')}: {batchName(e.batch)}</li>)}
          </ul>
        )}
      </Card>
    </div>
  )
}
