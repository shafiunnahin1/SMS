import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import AltNameInput, { useAltName } from '../../../features/altname/AltNameInput'
import { useForm } from 'react-hook-form'
import api from '../../../api/axios'
import { useQuery } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import { useTerms } from '../../../hooks/useTerms'
import { useInstitutionStore } from '../../../store/institutionStore'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import List from '../../../ui/variants/List'
import Modal from '../../../ui/variants/Modal'
import { Input, Select } from '../../../components/FormField'
import { SUBJECT_RELIGIONS } from '../../../features/academic/religions'
import Ltr from '../../../components/bidi/Ltr'
import Check from '../../../features/academic/Check'
import RowActions from '../../../features/academic/RowActions'
import { useCrud, clean } from '../../../features/academic/useCrud'

// Step 4.1 /admin/academic/subjects: each subject belongs to one program; its teacher is optional
// D308: every ticked group; group_id keeps the single group for older readers (null for none or several)
const groupBody = (ids) => ({ group_ids: ids, group_id: ids.length === 1 ? ids[0] : null })

export default function Subjects() {
  const { t } = useTranslation()
  const term = useTerms()
  const hasTeachers = (useInstitutionStore(s => s.roles) ?? []).includes('teacher')
  const [programId, setProgramId] = useState('')
  const programs = useCrud('programs')
  const teachers = useCrud('teachers', { enabled: hasTeachers })
  const { list, save, remove } = useCrud('subjects', { params: programId ? { program_id: programId } : undefined })
  const [editing, setEditing] = useState(null)
  const { register, handleSubmit, reset, watch, setError, formState: { errors, isSubmitting } } = useForm()
  // D296 GRP.3, D308: a subject of a class with groups may belong to one or more groups (none ticked = every group)
  const formProgram = watch('program_id')
  const hasGroups = Boolean((programs.list.data ?? []).find(p => String(p.id) === String(formProgram))?.has_groups)
  const groups = useQuery({ queryKey: ['academic-groups'], queryFn: () => api.get('/academic-groups', { params: { active: 1 } }).then(r => r.data.data), enabled: hasGroups || (programs.list.data ?? []).some(p => p.has_groups) })   // D309: also names the groups on the cards
  const open = (row) => { reset(row?.id ? { ...row, teacher_id: row.teacher_id ?? '', religion: row.religion ?? '', group_ids: (row.group_ids ?? (row.group_id ? [row.group_id] : [])).map(String) } : { program_id: programId, full_marks: 100, pass_marks: 33 }); setEditing(row ?? {}) }
  const alt = useAltName()   // D214 MAD.3
  const onSubmit = async (v) => {
    const body = clean({ program_id: v.program_id, name: v.name, ...(alt.on ? { name_alt: v.name_alt ?? '' } : {}), code: v.code, full_marks: v.full_marks, pass_marks: v.pass_marks,
      is_optional: Boolean(v.is_optional), religion: v.religion || null, ...groupBody(hasGroups ? [].concat(v.group_ids || []).filter(x => typeof x === 'string').map(Number) : []), ...(hasTeachers ? { teacher_id: v.teacher_id } : {}) })
    if (await save(body, editing?.id, setError)) setEditing(null)
  }
  const programOptions = (programs.list.data ?? []).map(p => ({ value: p.id, label: p.name }))
  // D309: every detail on every row; phones show 3 columns per card, so the rest sits in a line under the name
  const groupNames = (r) => {
    const ids = r.group_ids ?? []
    if (!ids.length) return t('groups.all_groups')
    return ids.map(id => (groups.data ?? []).find(g => g.id === id)?.name ?? `#${id}`).join(', ')
  }
  const details = (r) => [r.program?.name, r.code ? `${t('academic.code')}: ${r.code}` : null, `${t('academic.group')}: ${groupNames(r)}`, r.is_optional ? t('academic.optional') : null, r.religion ? t('religions.subject_of', { religion: t(`religions.${r.religion}`) }) : null].filter(Boolean)
  const columns = [
    { key: 'name', label: t('academic.name'), primary: true, render: r => (
      <span className="flex flex-col gap-1">
        <span dir="auto">{r.name}</span>
        <span className="md:hidden text-xs text-content-muted flex flex-wrap gap-x-2" dir="auto">{details(r).map((d, i) => <span key={i}>{d}</span>)}</span>
      </span>) },
    { key: 'marks', label: `${t('academic.full_marks')} / ${t('academic.pass_marks')}`, render: r => <Ltr>{r.full_marks} / {r.pass_marks}</Ltr> },
    ...(hasTeachers ? [{ key: 'teacher', label: t('academic.teacher'), render: r => <span dir="auto">{r.teacher?.name ?? t('academic.no_teacher')}</span> }] : []),
    { key: 'program', label: term('program'), render: r => <span dir="auto">{r.program?.name}</span> },
    { key: 'code', label: t('academic.code'), render: r => <Ltr>{r.code}</Ltr> },
    { key: 'groups', label: t('academic.group'), render: r => <span dir="auto">{groupNames(r)}</span> },
    { key: 'optional', label: t('groups.fourth'), render: r => r.is_optional ? t('groups.yes') : t('groups.no') },
    { key: 'actions', label: t('common.actions'), action: true, render: r => <RowActions name={r.name} onEdit={() => open(r)} onDelete={() => remove(r)} /> },
  ]
  return (
    <div>
      <PageHeader title={t('academic.subjects_title')} actions={<Button onClick={() => open()}><Plus aria-hidden="true" className="h-4 w-4" />{t('common.add')}</Button>} />
      <Card className="flex flex-col gap-3">
        <Select label={term('program')} placeholder={t('common.all')} options={programOptions} value={programId} onChange={e => setProgramId(e.target.value)} className="sm:w-64" />
        <List columns={columns} rows={list.data ?? []} loading={list.isPending} error={list.isError} onRetry={list.refetch} />
      </Card>
      <Modal open={editing !== null} onClose={() => setEditing(null)} title={editing?.id ? t('common.edit') : t('common.add')}>
        <form onSubmit={handleSubmit(onSubmit)} className="grid gap-3 sm:grid-cols-2" noValidate>
          <Select label={term('program')} placeholder={t('academic.pick')} options={programOptions} error={errors.program_id?.message} {...register('program_id', { required: term('program') })} />
          <Input label={t('academic.name')} error={errors.name?.message} {...register('name', { required: t('academic.name') })} />
          <AltNameInput register={register} error={errors.name_alt?.message} />
          <Input label={t('academic.code')} ltr error={errors.code?.message} {...register('code')} />
          {hasTeachers && <Select label={t('academic.teacher')} placeholder={t('academic.no_teacher')} options={(teachers.list.data ?? []).map(x => ({ value: x.id, label: x.name }))} error={errors.teacher_id?.message} {...register('teacher_id')} />}
          <Input label={t('academic.full_marks')} ltr inputMode="numeric" error={errors.full_marks?.message} {...register('full_marks')} />
          <Input label={t('academic.pass_marks')} ltr inputMode="numeric" error={errors.pass_marks?.message} {...register('pass_marks')} />
          {hasGroups && <fieldset className="sm:col-span-2 flex flex-col gap-1">
            <legend className="text-sm text-content-muted">{t('academic.group')}</legend>
            <p className="text-xs text-content-muted">{t('groups.subject_groups_hint')}</p>
            <div className="flex flex-wrap gap-3">{(groups.data ?? []).map(g => (
              <label key={g.id} className="flex items-center gap-2 text-sm"><input type="checkbox" value={String(g.id)} {...register('group_ids')} /><span dir="auto">{g.name}</span></label>))}</div>
            {errors.group_ids?.message && <p className="text-sm text-danger">{errors.group_ids.message}</p>}
          </fieldset>}
          <Check label={t('academic.optional')} {...register('is_optional')} />
          <div className="flex flex-col gap-1">
            <Select label={t('religions.subject')} placeholder={t('religions.subject_none')} options={SUBJECT_RELIGIONS.map(k => ({ value: k, label: t(`religions.${k}`) }))} error={errors.religion?.message} {...register('religion')} />
            <p className="text-xs text-content-muted">{t('religions.subject_hint')}</p>
          </div>
          <div className="sm:col-span-2 flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setEditing(null)}>{t('common.cancel')}</Button>
            <Button type="submit" loading={isSubmitting}>{t('common.save')}</Button>
          </div>
        </form>
      </Modal>
    </div>
  )
}
