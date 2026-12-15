import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useForm, useFieldArray } from 'react-hook-form'
import AltNameInput from '../altname/AltNameInput'
import { Input, Select, Textarea } from '../../components/FormField'
import FileUpload from '../../components/FileUpload'
import Button from '../../components/Button'
import Check from '../academic/Check'
import { RELIGIONS } from '../academic/religions'
import { useInstitutionStore } from '../../store/institutionStore'
import { useAuthStore } from '../../store/authStore'

// D315 SF.2: the ONE student form - the same sections for an admission and for an edit (StudentAdd, the profile).
// Required (marked *): the name (Bangla), gender, religion; the guardian phone stays optional (owner 2026-12-13, D274 kept).
// Bangla digits are accepted in every number box: the server keeps English digits (SF.1). Nothing old is lost: the one-line
// `address` shows only while it has a value and there is no present address.
const GENDERS = ['male', 'female', 'other']
const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-']
const STUDY_GROUPS = ['science', 'business', 'humanities']
const BANGLADESHI = 'Bangladeshi'
const ADDRESS = ['house', 'area', 'village', 'union', 'upazila', 'district']
const BOARD = ['class5', 'class8', 'ssc']
const TEXT = ['name', 'name_alt', 'name_en', 'guardian_phone', 'phone', 'father_name', 'father_name_en', 'father_phone', 'father_occupation',
  'father_monthly_income', 'mother_name', 'mother_name_en', 'mother_phone', 'mother_occupation', 'mother_monthly_income', 'guardian_type',
  'guardian_name', 'guardian_relation', 'gender', 'religion', 'date_of_birth', 'blood_group', 'marital_status', 'study_group', 'nationality',
  'studying_at', 'admission_date', 'address', 'board_reg_no', 'board_roll_no', 'birth_order', 'siblings_total', 'desired_program']

const blank = v => v === undefined || v === null || v === ''
const pick = (o, keys) => Object.fromEntries(keys.map(k => [k, o?.[k] ?? '']))
const sameAddress = (a, b) => ADDRESS.every(k => (a?.[k] ?? '') === (b?.[k] ?? ''))
const clean = o => { const x = Object.fromEntries(Object.entries(o ?? {}).filter(([, v]) => !blank(v))); return Object.keys(x).length ? x : null }

function formValues(s = {}) {
  const present = pick(s.present_address, ADDRESS)
  const permanent = pick(s.permanent_address, ADDRESS)
  const nat = s.nationality ?? ''
  return {
    ...Object.fromEntries(TEXT.map(k => [k, s[k] ?? ''])),
    nationality_choice: blank(nat) || nat === BANGLADESHI ? BANGLADESHI : 'other', nationality: nat === BANGLADESHI ? '' : nat,
    present_address: present, permanent_address: permanent,
    permanent_same: Boolean(clean(present)) && sameAddress(present, permanent),
    board_results: pick(s.board_results, BOARD),
    elder: s.siblings?.elder ?? [], younger: s.siblings?.younger ?? [],
  }
}

/** the form values -> the request body (no batch, roll, consent or discount: the add page adds them) */
function formBody(v) {
  const body = Object.fromEntries(TEXT.map(k => [k, blank(v[k]) ? null : v[k]]))
  body.nationality = v.nationality_choice === BANGLADESHI ? BANGLADESHI : (blank(v.nationality) ? null : v.nationality)
  body.present_address = clean(v.present_address)
  body.permanent_address = v.permanent_same ? body.present_address : clean(v.permanent_address)
  body.permanent_same = Boolean(v.permanent_same)
  body.board_results = clean(v.board_results)
  const rows = list => (list ?? []).map(clean).filter(Boolean)
  const elder = rows(v.elder); const younger = rows(v.younger)
  body.siblings = elder.length || younger.length ? { elder, younger } : null
  if (body.guardian_type !== 'other') { body.guardian_name = null; body.guardian_relation = null }
  return body
}

/**
 * `student`: the stored student (edit) or undefined (admission). `extra(register, errors, watch)`: the add page's own boxes (class/section, roll, ID,
 * discounts, consent), shown in the student section. `onSubmit(body, photo, setError)` saves.
 */
// `limited` (a teacher or staff member, D294 (2)): no admission date or board numbers - the server keeps those for the admin
export default function StudentForm({ student, initial, extra = null, onSubmit, onCancel, submitting = false, limited = false }) {
  const { t } = useTranslation()
  const type = useInstitutionStore(s => s.institution?.institution_type)
  const edit = Boolean(student)
  const [photo, setPhoto] = useState(null)
  // owner 2026-12-15: a new admission's marital status starts as unmarried (it can be changed)
  const { register, handleSubmit, setError, watch, setValue, getValues, control, formState: { errors, isSubmitting } } = useForm({ defaultValues: { ...formValues(student ?? initial), ...(student || initial?.marital_status ? {} : { marital_status: 'unmarried' }) } })   // D318 UPC.1: `initial` starts a sibling's admission with the family's details
  const elder = useFieldArray({ control, name: 'elder' })
  const younger = useFieldArray({ control, name: 'younger' })
  // owner 2026-12-13 / 2026-12-15: a new admission's present address starts with the institution's union / upazila / district (general settings,
  // sent with the signed-in user to the admin, teachers and staff alike). Only empty boxes are filled; an edit is never prefilled.
  const area = useAuthStore(st => st.user?.institution_location)
  useEffect(() => {
    if (edit || !area) return
    for (const k of ['union', 'upazila', 'district']) if (area[k] && !getValues(`present_address.${k}`)) setValue(`present_address.${k}`, area[k])
  }, [area?.union, area?.upazila, area?.district])   // eslint-disable-line react-hooks/exhaustive-deps
  const same = watch('permanent_same')
  const present = watch('present_address')
  // D315 (6): while ticked, the permanent address follows the present address
  useEffect(() => { if (same) setValue('permanent_address', { ...present }) }, [same, JSON.stringify(present)])   // eslint-disable-line react-hooks/exhaustive-deps
  const err = k => k.split('.').reduce((o, p) => o?.[p], errors)?.message
  const need = t('sf.required')
  const req = "[&_label]:after:text-danger [&_label]:after:content-['_*']"   // the * after a required label (screen readers read aria-required)
  const input = (k, opts = {}, rules) => <Input key={k} label={t(`sf.f.${k}`)} error={err(k)} aria-required={rules ? true : undefined}
    className={rules ? req : ''} {...opts} {...register(k, rules)} />
  const choice = (k, values, label, rules) => <Select key={k} label={label} placeholder={t('academic.pick')} error={err(k)} className={rules ? req : ''}
    aria-required={rules ? true : undefined} options={values} {...register(k, rules)} />
  const section = (key, children) => <fieldset className="grid gap-3 sm:grid-cols-2" data-section={key}>
    <legend className="mb-1 text-base font-semibold">{t(`sf.sec.${key}`)}</legend>{children}</fieldset>
  const showOldAddress = edit && !blank(student.address) && !clean(student.present_address)
  const type2 = type === 'coaching' || type === 'private_batch'
  // D318 (1): class 5 / 8 board boxes are gone (scholarship exams replaced them); SSC only for a college. A stored value still shows
  // (and is sent back unchanged), so nothing is lost.
  const showBoard = k => (k === 'ssc' && type === 'college') || !blank(student?.board_results?.[k])
  // a box that is not shown is not sent, so a hidden stored value stays as it is (nothing is lost)
  const hidden = body => { const b = { ...body }; if (!type2) delete b.studying_at; if (!showOldAddress) delete b.address; if (limited) { delete b.admission_date; delete b.board_reg_no; delete b.board_roll_no } return b }
  const nat = watch('nationality_choice')
  const gtype = watch('guardian_type')
  const studyGroups = STUDY_GROUPS.map(v => ({ value: v, label: t(`sf.group.${v}`) }))
  const storedGroup = student?.study_group
  if (!blank(storedGroup) && !STUDY_GROUPS.includes(storedGroup)) studyGroups.push({ value: storedGroup, label: storedGroup })   // an old free-text group stays
  const bloods = BLOOD_GROUPS.map(v => ({ value: v, label: v }))
  if (!blank(student?.blood_group) && !BLOOD_GROUPS.includes(student.blood_group)) bloods.push({ value: student.blood_group, label: student.blood_group })

  const sib = (side, arr) => (
    <div className="flex flex-col gap-2 sm:col-span-2" data-testid={`siblings-${side}`}>
      <span className="text-sm font-medium">{t(`saf.siblings.${side}`)}</span>
      {arr.fields.map((r, i) => (
        <div key={r.id} className="grid items-end gap-2 sm:grid-cols-4">
          <Input label={t('saf.sib.name')} {...register(`${side}.${i}.name`)} />
          <Input label={t(`saf.sib.detail_${side}`)} {...register(`${side}.${i}.detail`)} />
          <Input label={t('saf.sib.institution')} {...register(`${side}.${i}.institution`)} />
          {side === 'younger' && <>   {/* D318 UPC.1: the birth date and class feed the dashboard's admission reminders */}
            <Input label={t('upc.dob')} type="date" ltr error={err(`younger.${i}.dob`)} {...register(`younger.${i}.dob`)} />
            <Input label={t('upc.class_label')} hint={t('upc.class_hint')} {...register(`younger.${i}.class`)} />
          </>}
          <Button type="button" variant="ghost" onClick={() => arr.remove(i)}>{t('saf.sib.remove')}</Button>
        </div>
      ))}
      <div><Button type="button" variant="secondary" onClick={() => arr.append(side === 'younger' ? { name: '', detail: '', institution: '', dob: '', class: '' } : { name: '', detail: '', institution: '' })} data-action={`add-${side}`}>{t('saf.sib.add')}</Button></div>
    </div>
  )

  return (
    <form onSubmit={handleSubmit(v => onSubmit(hidden(formBody(v)), photo, setError))} className="flex flex-col gap-6" noValidate data-testid="student-form">
      <p className="text-sm text-content-muted">{t('sf.required_hint')}</p>
      {section('student', <>
        <div className="grid gap-3 sm:col-span-2 sm:grid-cols-2">
          {input('name', {}, { required: need })}
          {input('name_en', { ltr: true })}
        </div>
        <AltNameInput register={register} error={errors.name_alt?.message} />
        {choice('gender', GENDERS.map(g => ({ value: g, label: t(`students.genders.${g}`) })), t('sf.f.gender'), { required: need })}
        {choice('religion', RELIGIONS.map(k => ({ value: k, label: t(`religions.${k}`) })), t('sf.f.religion'), { required: need })}
        {input('date_of_birth', { type: 'date', ltr: true })}
        {choice('blood_group', bloods, t('sf.f.blood_group'))}
        {input('phone', { ltr: true, inputMode: 'tel' })}
        {choice('marital_status', ['unmarried', 'married'].map(v => ({ value: v, label: t(`saf.marital.${v}`) })), t('sf.f.marital_status'))}
        <Select label={t('saf.f.nationality')} options={[{ value: BANGLADESHI, label: t('sf.bangladeshi') }, { value: 'other', label: t('sf.other_nationality') }]} {...register('nationality_choice')} />
        {nat === 'other' && input('nationality')}
        {type2 && input('studying_at')}
        {!limited && input('admission_date', { type: 'date', ltr: true })}
        {extra?.(register, errors, watch)}
        <div className="flex flex-col gap-1">
          <span className="text-sm font-medium">{t('students.photo')}</span>
          <FileUpload accept="image/jpeg,image/png,image/webp" maxSize={2} preview onUpload={files => setPhoto(files[0])} />
          {errors.photo && <p className="text-xs text-danger">{errors.photo.message}</p>}
        </div>
      </>)}
      {section('parents', <>
        {input('father_name')}{input('father_name_en', { ltr: true })}
        {input('father_phone', { ltr: true, inputMode: 'tel' })}{input('father_occupation')}{input('father_monthly_income', { inputMode: 'decimal' })}
        <span className="hidden sm:block" />
        {input('mother_name')}{input('mother_name_en', { ltr: true })}
        {input('mother_phone', { ltr: true, inputMode: 'tel' })}{input('mother_occupation')}{input('mother_monthly_income', { inputMode: 'decimal' })}
      </>)}
      {section('guardian', <>
        {choice('guardian_type', ['father', 'mother', 'other'].map(v => ({ value: v, label: t(`saf.guardian.${v}`) })), t('sf.f.guardian_type'))}
        {input('guardian_phone', { ltr: true, inputMode: 'tel', placeholder: '01XXXXXXXXX', hint: t('students.guardian_phone_optional') })}
        {gtype === 'other' && <>{input('guardian_name')}{input('guardian_relation')}</>}
      </>)}
      {section('address', <>
        <span className="text-sm font-medium sm:col-span-2">{t('saf.f.present_address')}</span>
        {ADDRESS.map(k => <Input key={k} label={t(`saf.addr.${k}`)} error={err(`present_address.${k}`)} {...register(`present_address.${k}`)} />)}
        <div className="sm:col-span-2"><Check label={t('sf.permanent_same')} {...register('permanent_same')} /></div>
        {!same && <>
          <span className="text-sm font-medium sm:col-span-2">{t('saf.f.permanent_address')}</span>
          {ADDRESS.map(k => <Input key={k} label={t(`saf.addr.${k}`)} error={err(`permanent_address.${k}`)} {...register(`permanent_address.${k}`)} />)}
        </>}
        {showOldAddress && input('address', { hint: t('sf.old_address') })}
      </>)}
      {section('previous', <>
        {BOARD.filter(showBoard).map(k => <Input key={k} label={t(`saf.f.board.${k}`)} error={err(`board_results.${k}`)} {...register(`board_results.${k}`)} />)}
        {choice('study_group', studyGroups, t('sf.f.study_group'))}
        {!limited && <>{input('board_reg_no', { ltr: true })}{input('board_roll_no', { ltr: true })}</>}
        <Textarea className="sm:col-span-2" label={t('sf.f.desired_program')} error={err('desired_program')} rows={2} {...register('desired_program')} />
      </>)}
      {section('siblings', <>
        {input('birth_order', { inputMode: 'numeric' })}{input('siblings_total', { inputMode: 'numeric' })}
        {sib('elder', elder)}{sib('younger', younger)}
      </>)}
      <div className="flex justify-end gap-2">
        {onCancel && <Button type="button" variant="secondary" onClick={onCancel}>{t('common.cancel')}</Button>}
        <Button type="submit" loading={submitting || isSubmitting} data-action="save-student">{t('common.save')}</Button>
      </div>
    </form>
  )
}
