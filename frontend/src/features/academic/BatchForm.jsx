import { useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { useForm, useFieldArray } from 'react-hook-form'
import AltNameInput, { useAltName } from '../altname/AltNameInput'
import { useQuery } from '@tanstack/react-query'
import { Plus, X } from 'lucide-react'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import { useInstitutionStore } from '../../store/institutionStore'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { Input, Select } from '../../components/FormField'
import { useCrud, clean } from './useCrud'
import { useYears } from './useYears'

const STATUSES = ['upcoming', 'running', 'completed', 'archived']
const SHIFTS = ['morning', 'day', 'evening']

// POST/PUT /batches. The program field exists only where the institution uses programs (a private batch gets its default one);
// teacher fields only where the institution type has teachers. Subject teachers: one row per (subject, teacher); "all subjects" = 0.
// D399 YR.2: onWhole(program, year) - a school's or college's class that has students gets its new section from the whole-class page,
// by choosing them; a class without students yet is made here.
export default function BatchForm({ batch, yearId, onDone, onCancel, onWhole }) {
  const { t } = useTranslation()
  const term = useTerms()
  const school = ['school', 'college'].includes(useInstitutionStore(s => s.institution?.institution_type))   // D401 NAM.1: no batch name to type
  const usePrograms = useInstitutionStore(s => s.settings?.use_programs) !== false
  const hasTeachers = (useInstitutionStore(s => s.roles) ?? []).includes('teacher')
  const payOn = useInstitutionStore(s => s.hasModule)('teacher_payouts')   // D223 (1): how each teacher is paid for this batch
  const { save } = useCrud('batches')
  const alt = useAltName()   // D214 MAD.3
  const drawn = useRef(false)
  const programs = useCrud('programs', { enabled: usePrograms })
  const years = useYears()   // D300 (1): a section belongs to an academic year
  const teachers = useCrud('teachers', { enabled: hasTeachers })
  const { register, handleSubmit, control, watch, setError, formState: { errors, isSubmitting } } = useForm({
    defaultValues: batch?.id
      ? { ...batch, academic_year_id: batch.academic_year_id ?? '', group_id: batch.group_id ?? '', teacher_id: batch.teacher_id ?? '', shift: batch.shift ?? '', subject_teachers: (batch.subject_teachers ?? []).map(r => ({ subject_id: String(r.subject_id), teacher_id: String(r.teacher_id), pay_type: r.pay_type ?? 'salary', pay_rate: r.pay_rate ?? '' })) }
      : { status: 'running', max_capacity: 40, subject_teachers: [], academic_year_id: yearId ?? '' },
  })
  const rows = useFieldArray({ control, name: 'subject_teachers' })
  const programId = watch('program_id')
  const groupId = watch('group_id')
  // D296 (3): a class with groups needs a group; the group list shows only there
  const hasGroups = Boolean((programs.list.data ?? []).find(p => String(p.id) === String(programId))?.has_groups)
  const groups = useQuery({ queryKey: ['academic-groups'], queryFn: () => api.get('/academic-groups', { params: { active: 1 } }).then(r => r.data.data), enabled: hasGroups })
  const pickedYear = watch('academic_year_id')
  const taken = useQuery({ queryKey: ['batches', 'taken', programId, pickedYear], queryFn: () => api.get('/batches', { params: { program_id: programId, academic_year_id: pickedYear } }).then(r => r.data.data), enabled: Boolean(onWhole && programId && pickedYear) })
  const byWhole = (taken.data ?? []).some(b => b.students_count > 0 && (!hasGroups || String(b.group_id) === String(groupId)))
  const subjects = useQuery({ queryKey: ['subjects', { program_id: programId }], queryFn: () => api.get('/subjects', { params: { program_id: programId } }).then(r => r.data.data), enabled: hasTeachers && Boolean(programId) })

  const onSubmit = async (v) => {
    const body = clean({
      ...(usePrograms ? { program_id: v.program_id } : {}), ...(hasGroups ? { group_id: v.group_id } : { group_id: null }), name: v.name ?? '', ...((years.data ?? []).length ? { academic_year_id: v.academic_year_id || null } : {}), ...(alt.on ? { name_alt: v.name_alt ?? '' } : {}), shift: v.shift, room: v.room, max_capacity: v.max_capacity,
      monthly_fee: v.monthly_fee, start_date: v.start_date, end_date: v.end_date, status: v.status,
      ...(hasTeachers ? { teacher_id: v.teacher_id, subject_teachers: v.subject_teachers.filter(r => r.teacher_id !== '').map(r => ({ subject_id: Number(r.subject_id || 0), teacher_id: Number(r.teacher_id), ...(payOn ? { pay_type: r.pay_type || 'salary', pay_rate: r.pay_type && r.pay_type !== 'salary' ? (r.pay_rate || '0') : '0' } : {}) })) } : {}),
    })
    const saved = await save(body, batch?.id, setError)
    if (saved) onDone(saved)
  }
  const teacherOptions = (teachers.list.data ?? []).filter(x => x.status !== 'inactive').map(x => ({ value: x.id, label: x.name }))
  const subjectOptions = [{ value: '0', label: t('academic.all_subjects') }, ...(subjects.data ?? []).map(s => ({ value: String(s.id), label: s.name }))]

  // A select keeps its saved value only if its options are there when it first draws: wait for the lists (otherwise the course and the
  // subject teachers look empty and saving would drop them - found in the D223 browser check)
  const ready = years.data && (!usePrograms || programs.list.data) && (!hasTeachers || (teachers.list.data && (!programId || subjects.data)))
  if (ready && !drawn.current) drawn.current = true   // once drawn it stays (a course change refetches the subjects)
  if (batch?.id && !drawn.current) return <Loader />

  return (
    <form onSubmit={handleSubmit(onSubmit)} className="grid gap-3 sm:grid-cols-2" noValidate>
      {usePrograms && <Select label={term('program')} placeholder={t('academic.pick')} options={(programs.list.data ?? []).map(p => ({ value: p.id, label: p.name }))}
        error={errors.program_id?.message} {...register('program_id', { required: term('program') })} />}
      {(years.data ?? []).length > 0 && <Select label={t('academic.years.year')} placeholder={t('common.none')} options={years.data.map(y => ({ value: String(y.id), label: y.name }))}
        error={errors.academic_year_id?.message} {...register('academic_year_id')} />}
      {hasGroups && <Select label={t('academic.group')} placeholder={t('academic.pick')} options={(groups.data ?? []).map(g => ({ value: g.id, label: g.name }))}
        error={errors.group_id?.message} {...register('group_id', { required: t('academic.group') })} />}
      {byWhole ? <>
        <p role="note" className="sm:col-span-2">{t('year_sections.from_whole')}</p>
        <div className="sm:col-span-2 flex justify-end gap-2">
          <Button variant="secondary" onClick={onCancel}>{t('common.cancel')}</Button>
          <Button onClick={() => onWhole(programId, pickedYear)}>{t('year_sections.open_whole')}</Button>
        </div>
      </> : <>
      {/* the list without sections has no name to change */}
      {!batch?.whole_class && <Input label={school ? t('academic.section') : t('academic.name')} hint={school ? t('academic.section_empty_hint') : hasGroups ? t('academic.section_name_hint') : undefined} error={errors.name?.message}
        {...register('name', { required: school || (hasGroups && groupId) ? false : t('academic.name') })} />}
      <AltNameInput register={register} error={errors.name_alt?.message} />
      {hasTeachers && <Select label={t('academic.class_teacher')} placeholder={t('academic.no_teacher')} options={teacherOptions} error={errors.teacher_id?.message} {...register('teacher_id')} />}
      <Select label={t('academic.shift')} placeholder={t('common.none')} options={SHIFTS.map(s => ({ value: s, label: t(`academic.shifts.${s}`) }))} {...register('shift')} />
      <Input label={t('academic.room')} error={errors.room?.message} {...register('room')} />
      <Input label={t('academic.capacity')} ltr inputMode="numeric" error={errors.max_capacity?.message} {...register('max_capacity')} />
      <Input label={t('academic.monthly_fee')} ltr inputMode="decimal" error={errors.monthly_fee?.message} {...register('monthly_fee')} />
      <Select label={t('academic.status')} options={STATUSES.map(s => ({ value: s, label: t(`academic.statuses.${s}`) }))} {...register('status')} />
      <Input label={t('academic.start_date')} type="date" ltr error={errors.start_date?.message} {...register('start_date')} />
      <Input label={t('academic.end_date')} type="date" ltr error={errors.end_date?.message} {...register('end_date')} />

      {hasTeachers && (
        <fieldset className="sm:col-span-2 flex flex-col gap-2" data-testid="subject-teachers">
          <legend className="text-sm font-medium mb-1">{t('academic.subject_teachers')}</legend>
          {rows.fields.map((f, i) => (
            <div key={f.id} className="flex flex-wrap items-end gap-2">
              <Select label={t('academic.subject')} options={subjectOptions} className="flex-1 min-w-40" error={errors[`subject_teachers.${i}.subject_id`]?.message} {...register(`subject_teachers.${i}.subject_id`)} />
              <Select label={t('academic.teacher')} placeholder={t('academic.pick')} options={teacherOptions} className="flex-1 min-w-40" {...register(`subject_teachers.${i}.teacher_id`)} />
              {payOn && <Select label={t('payouts.pay_type')} className="min-w-36" options={['salary', 'fixed_monthly', 'per_class', 'percentage'].map(v => ({ value: v, label: t(`payouts.types.${v}`) }))} {...register(`subject_teachers.${i}.pay_type`)} />}
              {payOn && watch(`subject_teachers.${i}.pay_type`) && watch(`subject_teachers.${i}.pay_type`) !== 'salary' &&
                <Input label={watch(`subject_teachers.${i}.pay_type`) === 'percentage' ? t('payouts.rate_percent') : t('payouts.rate_taka')} inputMode="decimal" ltr className="w-32"
                  error={errors[`subject_teachers.${i}.pay_rate`]?.message} {...register(`subject_teachers.${i}.pay_rate`)} />}
              <button type="button" onClick={() => rows.remove(i)} aria-label={t('academic.remove_row')} className="h-10 w-10 inline-flex items-center justify-center rounded-token hover:bg-primary-soft">
                <X aria-hidden="true" className="h-4 w-4" />
              </button>
            </div>
          ))}
          <div><Button variant="ghost" onClick={() => rows.append({ subject_id: '0', teacher_id: '', pay_type: 'salary', pay_rate: '' })}><Plus aria-hidden="true" className="h-4 w-4" />{t('academic.add_row')}</Button></div>
        </fieldset>
      )}
      <div className="sm:col-span-2 flex justify-end gap-2">
        <Button variant="secondary" onClick={onCancel}>{t('common.cancel')}</Button>
        <Button type="submit" loading={isSubmitting}>{t('common.save')}</Button>
      </div>
      </>}
    </form>
  )
}
