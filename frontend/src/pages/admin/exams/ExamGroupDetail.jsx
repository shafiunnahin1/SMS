import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Pencil, Plus, Trash2, Users } from 'lucide-react'
import api from '../../../api/axios'
import { useUiStore } from '../../../store/uiStore'
import { useTerms } from '../../../hooks/useTerms'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import StatusBadge from '../../../components/StatusBadge'
import Loader from '../../../components/Loader'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import Modal from '../../../ui/variants/Modal'
import { Input, Select } from '../../../components/FormField'
import Ltr from '../../../components/bidi/Ltr'
import { useExamBase } from '../../../features/exams/examBase'
import ExamBatches from '../../../features/exams/ExamBatches'
import { studentsYear } from '../../../features/exams/studentsYear'
import { GroupForm } from './ExamGroups'

// D297 EXG.3 /admin/exams/groups/:id: one exam group - each class with its exam routine (name, date, time, subjects); a new
// exam takes the chosen subjects of that class (a teacher: only their own).
export default function ExamGroupDetail() {
  const { id } = useParams()
  const { t } = useTranslation()
  const { base, isAdmin } = useExamBase()   // D299: a teacher edits and deletes groups too
  const term = useTerms()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [editing, setEditing] = useState(false)
  const [batches, setBatches] = useState(false)     // D398 BRD.2
  const [adding, setAdding] = useState(null)        // the class (program) a new exam goes into
  const group = useQuery({ queryKey: ['exam-groups', id], queryFn: () => api.get(`/exam-groups/${id}`).then(r => r.data.data) })

  if (group.isPending) return <Loader type="page" />
  if (group.isError) return <ErrorState onRetry={group.refetch} />
  const g = group.data
  const remove = () => useUiStore.getState().openConfirm({
    title: t('common.delete_confirm', { name: g.name }), description: t('common.delete_hint'), type: 'danger', confirmLabel: t('common.delete'),
    onConfirm: async () => {
      try {
        await api.delete(`/exam-groups/${g.id}`)
        qc.invalidateQueries({ queryKey: ['exam-groups'] })
        navigate(`${base}?year=${g.academic_year}`)
      } catch (e) { if (e.response?.status === 422) useUiStore.getState().addToast(e.response.data.message, 'error') }
    },
  })
  // D341 EXF.3 / D340: a class leaves the group with its exams; marks only after a warning naming how many (a published exam: admin only, server)
  const removeClass = async (p) => {
    const exams = g.exams.filter(e => e.program?.id === p.id)
    let marks = 0
    try {
      for (const e of exams) marks += (await api.get(`/exams/${e.id}/subjects`)).data.data.reduce((a, s) => a + (s.progress?.entered ?? 0), 0)
    } catch { useUiStore.getState().addToast(t('common.error'), 'error'); return }
    const published = exams.some(e => e.status === 'published')
    useUiStore.getState().openConfirm({
      title: t('exam_groups.remove_class_confirm', { name: p.name }), type: 'danger', confirmLabel: t('exam_groups.remove_class'),
      description: [exams.length ? t('exam_groups.remove_class_exams', { n: exams.length, unit: term('program') }) : '', marks ? t('exams.marks_will_go', { count: marks }) : '',
        published ? t('exams.published_delete_warn') : ''].filter(Boolean).join(' ') || undefined,
      onConfirm: async () => {
        try {
          for (const e of exams) await api.delete(`/exams/${e.id}`, { params: { confirm: 1 } })
          await api.put(`/exam-groups/${g.id}`, { name: g.name, academic_year: g.academic_year, kind: g.kind ?? 'main', note: g.note, program_ids: g.programs.filter(x => x.id !== p.id).map(x => x.id) })
          useUiStore.getState().addToast(t('common.deleted'))
        } catch (e) { useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error') }
        qc.invalidateQueries({ queryKey: ['exam-groups'] }); qc.invalidateQueries({ queryKey: ['exams'] })
      },
    })
  }
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={<span dir="auto">{g.name}</span>} actions={(
        <span className="flex flex-wrap gap-2">
          {isAdmin && g.exams.some(e => e.students_year) && <Button variant="secondary" onClick={() => setBatches(true)} data-action="group-batches"><Users aria-hidden="true" className="h-4 w-4" />{t('exam_students.title')}</Button>}
          <Button variant="secondary" onClick={() => setEditing(true)} data-action="edit-group"><Pencil aria-hidden="true" className="h-4 w-4" />{t('exam_groups.edit')}</Button>
          {g.exams_count === 0 && <Button variant="ghost" onClick={remove} aria-label={`${t('common.delete')} ${g.name}`}><Trash2 aria-hidden="true" className="h-4 w-4" /></Button>}
        </span>)} />
      <p className="text-sm text-content-muted"><Link to={base} className="underline">{t('exam_groups.title_merged')}</Link> · <Link to={`${base}?year=${g.academic_year}`} className="underline"><Ltr>{g.academic_year}</Ltr></Link> · <span data-testid="group-kind-label">{t(`exam_groups.kind_${g.kind ?? 'main'}`)}</span>{g.note ? <> · <span dir="auto">{g.note}</span></> : null}</p>
      {!g.programs.length && <EmptyState title={t('exam_groups.no_classes')} />}
      {g.programs.map(p => {
        const exams = g.exams.filter(e => e.program?.id === p.id)
        return (
          <Card key={p.id} data-program={p.id}>
            <div className="flex flex-wrap items-center justify-between gap-2">
              <h2 className="font-semibold" dir="auto">{p.name}</h2>
              <span className="flex flex-wrap gap-2">
                <Button write variant="secondary" onClick={() => setAdding(p)} data-action="add-exam"><Plus aria-hidden="true" className="h-4 w-4" />{t('exam_groups.add_exam')}</Button>
                <Button write variant="ghost" onClick={() => removeClass(p)} data-action="remove-class"><Trash2 aria-hidden="true" className="h-4 w-4" />{t('exam_groups.remove_class')}</Button>
              </span>
            </div>
            {!exams.length ? <p className="py-3 text-sm text-content-muted">{t('exam_groups.no_exams')}</p> : (
              <ul className="mt-2 flex flex-col divide-y divide-line">
                {exams.map(e => (
                  <li key={e.id}>
                    <Link to={`${base}/${e.id}`} className="flex flex-wrap items-center gap-3 py-2 hover:bg-primary-soft">
                      <span className="min-w-40 flex-1"><span className="block font-semibold" dir="auto">{e.name}</span>
                        {e.students_year && !e.students_year.current && <span className="block text-xs text-content-muted">{studentsYear(e.students_year)}</span>}</span>
                      <span className="text-sm text-content-muted"><Ltr>{e.start_date ?? '—'}</Ltr>{e.start_time ? <> · <Ltr>{e.start_time}{e.end_time ? `–${e.end_time}` : ''}</Ltr></> : null}</span>
                      <span className="text-sm">{t('exam_groups.subjects_n', { n: e.subjects_count ?? 0 })}</span>
                      <StatusBadge status={e.status} />
                    </Link>
                  </li>
                ))}
              </ul>
            )}
          </Card>
        )
      })}
      <ExamBatches open={batches} onClose={() => setBatches(false)} params={{ exam_group_id: g.id }} />
      <GroupForm open={editing} onClose={() => setEditing(false)} group={g} onSaved={() => qc.invalidateQueries({ queryKey: ['exam-groups', id] })} />
      <NewExam group={g} program={adding} onClose={() => setAdding(null)} onSaved={e => navigate(`${base}/${e.id}`)} />
    </div>
  )
}

/** A new exam of one class inside the group: name, date, time and the subjects it covers */
function NewExam({ group, program, onClose, onSaved }) {
  const { t } = useTranslation()
  const term = useTerms()
  const { isTeacher } = useExamBase()
  const qc = useQueryClient()
  const open = Boolean(program)
  const subjects = useQuery({ queryKey: ['subjects', { program_id: program?.id }], enabled: open && !isTeacher,   // a teacher gets their own subjects (server)
    queryFn: () => api.get('/subjects', { params: { program_id: program.id } }).then(r => r.data.data) })
  // D397 (2) BRD.2: this year's students or the examinees; asked only where the class has both
  const who = useQuery({ queryKey: ['exams', 'batch-options', program?.id, group.id], enabled: open,
    queryFn: () => api.get('/exams/batch-options', { params: { program_id: program.id, exam_group_id: group.id } }).then(r => r.data.data) })
  const years = who.data?.options ?? []
  const [picked, setPicked] = useState(null)        // { program, year }: a choice belongs to the class it was made for
  const year = picked && picked.program === program?.id ? picked.year : who.data?.first
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm({
    values: open ? { name: '', start_date: '', start_time: '', end_time: '', subject_ids: [] } : undefined,
  })
  const onSubmit = async (v) => {
    const ids = (v.subject_ids || []).map(Number)
    const body = { name: v.name, program_id: program.id, academic_year: group.academic_year, exam_group_id: group.id, start_date: v.start_date || null,
      start_time: v.start_time || null, end_time: v.end_time || null, ...(years.length > 1 && year ? { academic_year_id: Number(year) } : {}), ...(ids.length ? { subject_ids: ids } : {}) }
    try {
      const { data } = await api.post('/exams', body)
      useUiStore.getState().addToast(t('common.saved'))
      qc.invalidateQueries({ queryKey: ['exam-groups'] }); qc.invalidateQueries({ queryKey: ['exams'] })
      setPicked(null); onClose(); onSaved(data.data)
    } catch (e) {
      Object.entries(e.response?.data?.errors ?? {}).forEach(([f, m]) => setError(f.startsWith('subject_ids') ? 'subject_ids' : f, { message: m[0] }))
      if ([403, 422].includes(e.response?.status) && e.response.data?.error) useUiStore.getState().addToast(e.response.data.message, 'error')
    }
  }
  return (
    <Modal open={open} onClose={onClose} title={program ? `${t('exam_groups.add_exam')} — ${program.name}` : ''}>
      <form onSubmit={handleSubmit(onSubmit)} className="grid gap-3 sm:grid-cols-2" noValidate data-testid="exam-form">
        <Input className="sm:col-span-2" label={t('exam_groups.exam_name')} hint={t('exam_groups.exam_name_hint')} error={errors.name?.message} {...register('name', { required: t('exam_groups.exam_name') })} />
        {years.length > 1 && <Select className="sm:col-span-2" label={t('exam_students.of')} value={year ?? ''} error={errors.academic_year_id?.message} data-testid="exam-students"
          options={years.map(y => ({ value: y.id, label: studentsYear(y) }))} onChange={e => setPicked({ program: program.id, year: e.target.value })} />}
        <Input label={t('exams.date')} type="date" ltr error={errors.start_date?.message} {...register('start_date')} />
        <span />
        <Input label={t('exams.start_time')} type="time" ltr error={errors.start_time?.message} {...register('start_time')} />
        <Input label={t('exams.end_time')} type="time" ltr error={errors.end_time?.message} {...register('end_time')} />
        <fieldset className="sm:col-span-2 flex flex-col gap-2">
          {!isTeacher && <legend className="text-sm text-content-muted">{t('exam_groups.pick_subjects')}</legend>}
          {isTeacher ? null : subjects.isPending ? <Loader type="form" fields={2} /> : (
            <div className="grid gap-2 sm:grid-cols-2">
              {(subjects.data ?? []).map(s => (
                <label key={s.id} className="flex items-center gap-2 text-sm"><input type="checkbox" value={String(s.id)} {...register('subject_ids')} /><span dir="auto">{s.name}</span></label>
              ))}
            </div>
          )}
          <span className="text-xs text-content-muted">{isTeacher ? t('exam_groups.pick_hint_teacher') : t('exam_groups.pick_hint', { unit: term('program') })}</span>
          {errors.subject_ids && <span className="text-sm text-danger">{errors.subject_ids.message}</span>}
        </fieldset>
        <div className="sm:col-span-2 flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button>
          <Button type="submit" loading={isSubmitting}>{t('common.save')}</Button>
        </div>
      </form>
    </Modal>
  )
}
