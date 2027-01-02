import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useMutation } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useInstitutionStore } from '../../store/institutionStore'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'
import { Input, Select, Textarea } from '../../components/FormField'

// D294 SAF.1: the paper admission form on the student profile. Every field is optional; the server type-checks a filled one.
// The admin, any teacher, and staff with staff.student.update fill it (canEdit is decided by the page).
const ADDRESS = ['house', 'area', 'village', 'union', 'upazila', 'district']
const BOARD = ['class5', 'class8', 'ssc']
const TEXT = ['name_en', 'phone', 'study_group', 'nationality', 'father_name_en', 'father_phone', 'father_occupation', 'father_monthly_income',
  'mother_name_en', 'mother_phone', 'mother_occupation', 'mother_monthly_income', 'guardian_name', 'guardian_relation', 'birth_order', 'siblings_total', 'desired_program']
const LTR = new Set(['name_en', 'phone', 'father_name_en', 'father_phone', 'father_monthly_income', 'mother_name_en', 'mother_phone', 'mother_monthly_income', 'birth_order', 'siblings_total'])

const blank = v => v === undefined || v === null || v === ''
const fromStudent = s => ({
  ...Object.fromEntries(TEXT.map(k => [k, s[k] ?? ''])),
  marital_status: s.marital_status ?? '', guardian_type: s.guardian_type ?? '',
  board_results: Object.fromEntries(BOARD.map(k => [k, s.board_results?.[k] ?? ''])),
  permanent_address: Object.fromEntries(ADDRESS.map(k => [k, s.permanent_address?.[k] ?? ''])),
  present_address: Object.fromEntries(ADDRESS.map(k => [k, s.present_address?.[k] ?? ''])),
  siblings: { elder: s.siblings?.elder ?? [], younger: s.siblings?.younger ?? [] },
})
// empty strings become null; an object with nothing filled is sent as null
const clean = obj => { const o = Object.fromEntries(Object.entries(obj).filter(([, v]) => !blank(v))); return Object.keys(o).length ? o : null }
const toBody = f => {
  const body = Object.fromEntries([...TEXT, 'marital_status', 'guardian_type'].map(k => [k, blank(f[k]) ? null : f[k]]))
  body.board_results = clean(f.board_results)
  body.permanent_address = clean(f.permanent_address)
  body.present_address = clean(f.present_address)
  const rows = list => list.map(clean).filter(Boolean)
  const elder = rows(f.siblings.elder); const younger = rows(f.siblings.younger)
  body.siblings = elder.length || younger.length ? { elder, younger } : null
  return body
}

export default function AdmissionForm({ student, canEdit = false, onSaved }) {
  const { t } = useTranslation()
  const type = useInstitutionStore(st => st.institution?.institution_type)
  const [form, setForm] = useState(null)
  const [errors, setErrors] = useState({})
  const save = useMutation({
    mutationFn: f => api.put(`/students/${student.id}`, toBody(f)).then(r => r.data.data),
    onSuccess: d => { setForm(null); setErrors({}); useUiStore.getState().addToast(t('common.saved')); onSaved?.(d) },
    onError: e => setErrors(e.response?.data?.errors ?? {}),
  })
  const err = k => errors[k]?.[0]
  const set = k => e => setForm(f => ({ ...f, [k]: e.target.value }))
  const setIn = (group, k) => e => setForm(f => ({ ...f, [group]: { ...f[group], [k]: e.target.value } }))
  const setSib = (side, i, k) => e => setForm(f => ({ ...f, siblings: { ...f.siblings, [side]: f.siblings[side].map((r, n) => n === i ? { ...r, [k]: e.target.value } : r) } }))
  const addSib = side => setForm(f => ({ ...f, siblings: { ...f.siblings, [side]: [...f.siblings[side], { name: '', detail: '', institution: '' }] } }))
  const dropSib = (side, i) => setForm(f => ({ ...f, siblings: { ...f.siblings, [side]: f.siblings[side].filter((_, n) => n !== i) } }))

  const head = (
    <div className="flex items-center justify-between gap-2">
      <h2 className="font-semibold">{t('saf.title')}</h2>
      {canEdit && !form && <Button write variant="secondary" onClick={() => { setErrors({}); setForm(fromStudent(student)) }} data-action="edit-admission-form">{t('common.edit')}</Button>}
    </div>
  )

  if (!form) {
    const val = (k, v) => blank(v) ? '—' : LTR.has(k) ? <Ltr>{v}</Ltr> : v
    const addr = a => ADDRESS.map(k => a?.[k]).filter(v => !blank(v)).join(', ')
    const rows = [
      ...['name_en', 'phone', 'study_group'].map(k => [k, val(k, student[k])]),
      ['marital_status', student.marital_status ? t(`saf.marital.${student.marital_status}`) : '—'],
      ['nationality', val('nationality', student.nationality)],
      ...BOARD.filter(k => (k === 'ssc' && type === 'college') || !blank(student.board_results?.[k])).map(k => [`board.${k}`, val(k, student.board_results?.[k])]),   // D318 (1)
      ...['father_name_en', 'father_phone', 'father_occupation', 'father_monthly_income', 'mother_name_en', 'mother_phone', 'mother_occupation', 'mother_monthly_income'].map(k => [k, val(k, student[k])]),
      ['guardian_type', student.guardian_type ? t(`saf.guardian.${student.guardian_type}`) : '—'],
      ...['guardian_name', 'guardian_relation'].map(k => [k, val(k, student[k])]),
      ['permanent_address', addr(student.permanent_address) || '—'], ['present_address', addr(student.present_address) || '—'],
      ...['birth_order', 'siblings_total'].map(k => [k, val(k, student[k])]),
      ['desired_program', val('desired_program', student.desired_program)],
    ]
    const sibs = side => (student.siblings?.[side] ?? []).map(r => [r.name, r.detail, r.institution].filter(v => !blank(v)).join(' · '))
    return (
      <Card className="flex flex-col gap-3" data-testid="admission-form">
        {head}
        <dl className="grid gap-x-6 gap-y-2 sm:grid-cols-2">
          {rows.map(([k, v]) => <div key={k}><dt className="text-xs text-content-muted">{t(`saf.f.${k}`)}</dt><dd dir="auto">{v}</dd></div>)}
          {['elder', 'younger'].map(side => (
            <div key={side} className="sm:col-span-2"><dt className="text-xs text-content-muted">{t(`saf.siblings.${side}`)}</dt>
              <dd dir="auto">{sibs(side).length ? <ul className="list-inside list-disc">{sibs(side).map((x, n) => <li key={n}>{x}</li>)}</ul> : '—'}</dd></div>
          ))}
        </dl>
      </Card>
    )
  }

  const input = (k, extra = {}) => <Input key={k} label={t(`saf.f.${k}`)} value={form[k]} onChange={set(k)} error={err(k)} ltr={LTR.has(k)} name={k} {...extra} />
  const section = (title, children) => <fieldset className="grid gap-3 sm:grid-cols-2"><legend className="mb-1 text-sm font-semibold">{title}</legend>{children}</fieldset>
  return (
    <Card className="flex flex-col gap-3" data-testid="admission-form">
      {head}
      <p className="text-sm text-content-muted">{t('saf.optional_hint')}</p>
      <form className="flex flex-col gap-5" noValidate onSubmit={e => { e.preventDefault(); save.mutate(form) }}>
        {section(t('saf.sec.student'), <>
          {input('name_en')}{input('phone', { inputMode: 'tel' })}{input('study_group')}
          <Select label={t('saf.f.marital_status')} placeholder={t('academic.pick')} value={form.marital_status} onChange={set('marital_status')} error={err('marital_status')}
            options={['unmarried', 'married'].map(v => ({ value: v, label: t(`saf.marital.${v}`) }))} />
          {input('nationality')}
          {BOARD.filter(k => (k === 'ssc' && type === 'college') || !blank(student.board_results?.[k])).map(k => <Input key={k} label={t(`saf.f.board.${k}`)} value={form.board_results[k]} onChange={setIn('board_results', k)} error={err(`board_results.${k}`)} />)}
        </>)}
        {section(t('saf.sec.father'), <>{input('father_name_en')}{input('father_phone', { inputMode: 'tel' })}{input('father_occupation')}{input('father_monthly_income', { inputMode: 'decimal' })}</>)}
        {section(t('saf.sec.mother'), <>{input('mother_name_en')}{input('mother_phone', { inputMode: 'tel' })}{input('mother_occupation')}{input('mother_monthly_income', { inputMode: 'decimal' })}</>)}
        {section(t('saf.sec.guardian'), <>
          <Select label={t('saf.f.guardian_type')} placeholder={t('academic.pick')} value={form.guardian_type} onChange={set('guardian_type')} error={err('guardian_type')}
            options={['father', 'mother', 'other'].map(v => ({ value: v, label: t(`saf.guardian.${v}`) }))} />
          {form.guardian_type === 'other' && <>{input('guardian_name')}{input('guardian_relation')}</>}
        </>)}
        {['permanent_address', 'present_address'].map(a => section(t(`saf.f.${a}`),
          ADDRESS.map(k => <Input key={k} label={t(`saf.addr.${k}`)} value={form[a][k]} onChange={setIn(a, k)} error={err(`${a}.${k}`)} />)))}
        {section(t('saf.sec.family'), <>
          {input('birth_order', { inputMode: 'numeric' })}{input('siblings_total', { inputMode: 'numeric' })}
          {['elder', 'younger'].map(side => (
            <div key={side} className="flex flex-col gap-2 sm:col-span-2" data-testid={`siblings-${side}`}>
              <span className="text-sm font-medium">{t(`saf.siblings.${side}`)}</span>
              {form.siblings[side].map((r, i) => (
                <div key={i} className="grid gap-2 sm:grid-cols-4 items-end">
                  <Input label={t('saf.sib.name')} value={r.name ?? ''} onChange={setSib(side, i, 'name')} />
                  <Input label={t(`saf.sib.detail_${side}`)} value={r.detail ?? ''} onChange={setSib(side, i, 'detail')} />
                  <Input label={t('saf.sib.institution')} value={r.institution ?? ''} onChange={setSib(side, i, 'institution')} />
                  <Button type="button" variant="ghost" onClick={() => dropSib(side, i)}>{t('saf.sib.remove')}</Button>
                </div>
              ))}
              <div><Button type="button" variant="secondary" onClick={() => addSib(side)} data-action={`add-${side}`}>{t('saf.sib.add')}</Button></div>
            </div>
          ))}
        </>)}
        <Textarea label={t('saf.f.desired_program')} value={form.desired_program} onChange={set('desired_program')} error={err('desired_program')} rows={2} />
        {save.isError && !Object.keys(errors).length && <p className="text-sm text-danger" role="alert">{save.error?.response?.data?.message ?? t('common.error')}</p>}
        <div className="flex gap-2">
          <Button type="submit" loading={save.isPending} data-action="save-admission-form">{t('common.save')}</Button>
          <Button type="button" variant="ghost" onClick={() => setForm(null)}>{t('common.cancel')}</Button>
        </div>
      </form>
    </Card>
  )
}
