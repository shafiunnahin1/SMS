import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useParams, useNavigate } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2, UserX } from 'lucide-react'
import api from '../../../api/axios'
import { fourthOptions } from '../../../features/academic/FourthSubjectEditor'
import { useTerms } from '../../../hooks/useTerms'
import { useUiStore } from '../../../store/uiStore'
import { fmtDate } from '../../../i18n/format'
import { useLocale } from '../../../ui/I18nProvider'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import StatusBadge from '../../../components/StatusBadge'
import SessionTag from '../../../components/SessionTag'
import { ErrorState } from '../../../components/StateViews'
import { Input, Select } from '../../../components/FormField'
import Ltr from '../../../components/bidi/Ltr'
import Tabs from '../../../ui/variants/Tabs'
import List from '../../../ui/variants/List'
import Modal from '../../../ui/variants/Modal'
import { toFormData, multipart } from '../../../features/students/formData'
import { usePrint } from '../../../hooks/usePrint'
import StudentForm from '../../../features/students/StudentForm'   // D315 SF.2
import StudentPassword from '../../../features/students/StudentPassword'   // D381 STPW.1
import DueBlockCard from '../../../features/fees/DueBlockCard'
import { batchLabel } from '../../../lib/batchLabel'


// Step 4.2 /admin/students/:id - profile (edit, photo), enrollments (history, another batch, move, end), consents (paper)
export default function StudentProfile() {
  const { id } = useParams()
  const { t } = useTranslation()
  const term = useTerms()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const [tab, setTab] = useState('profile')
  const [erasing, setErasing] = useState(false)
  const student = useQuery({ queryKey: ['students', 'one', id], queryFn: () => api.get(`/students/${id}`).then(r => r.data.data) })

  if (student.isPending) return <Loader type="page" />
  if (student.isError) return <ErrorState onRetry={student.refetch} />
  const s = student.data
  const refresh = () => qc.invalidateQueries({ queryKey: ['students'] })
  const remove = () => useUiStore.getState().openConfirm({
    title: t('common.delete_confirm', { name: s.name }), description: t('students.delete_hint', { unit: term('batch') }), type: 'danger', confirmLabel: t('common.delete'),
    onConfirm: async () => { await api.delete(`/students/${id}`); useUiStore.getState().addToast(t('common.deleted')); refresh(); navigate('/admin/students') },
  })
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={<span className="inline-flex items-center gap-3">
        {s.photo_url && <img src={s.photo_url} alt="" className="h-10 w-10 rounded-full object-cover" />}
        <span dir="auto">{s.name}</span> <span className="text-sm text-content-muted"><Ltr>{s.student_id}</Ltr></span> <SessionTag session={s.session} /></span>}
        actions={<>
          {!s.anonymized_at && <Button variant="secondary" onClick={() => setErasing(true)} data-action="anonymize"><UserX aria-hidden="true" className="h-4 w-4" />{t('privacy.anonymize')}</Button>}
          <Button variant="secondary" onClick={remove}><Trash2 aria-hidden="true" className="h-4 w-4" />{t('common.delete')}</Button></>}
        tabs={<Tabs items={[{ key: 'profile', label: t('students.profile') }, { key: 'enrollments', label: t('students.enrollments') }, { key: 'consents', label: t('students.consents') }, { key: 'dues', label: t('due_block.tab') }]}
        value={tab} onChange={setTab} label={s.name} />} />
      <Anonymize open={erasing} student={s} onClose={() => setErasing(false)} onDone={() => { setErasing(false); refresh() }} />
      {tab === 'profile' && <ProfileForm student={s} onSaved={refresh} />}
      {tab === 'profile' && !s.anonymized_at && <StudentPassword key={s.id} student={s} />}
      {tab === 'profile' && <Referrer student={s} onSaved={refresh} />}
      {tab === 'enrollments' && <Enrollments studentId={id} onChanged={refresh} />}
      {tab === 'consents' && <Consents studentId={id} />}
      {tab === 'dues' && <DueBlockCard studentId={id} />}
    </div>
  )
}

// D315 SF.2: the profile and the admission-form tab are ONE form; an edit sends empty boxes too, so a cleared box is cleared
function ProfileForm({ student, onSaved }) {
  const { t } = useTranslation()
  const onSubmit = async (body, photo, setError) => {
    try {
      await api.post(`/students/${student.id}`, toFormData({ ...body, photo: photo ?? undefined }, 'put', { keepEmpty: true }), multipart)   // D160: never the ID
      useUiStore.getState().addToast(t('common.saved'))
      onSaved()
    } catch (e) {
      Object.entries(e.response?.data?.errors ?? {}).forEach(([f, m]) => setError(f, { message: m[0] }))
    }
  }
  return (
    <Card>
      <StudentForm student={student} onSubmit={onSubmit}
        extra={() => <Input label={t('students.student_id')} ltr readOnly name="student_id" value={student.student_id ?? ''} />} />
    </Card>
  )
}

// D332 NYA.4: who referred the student; the admin can change or clear it
function Referrer({ student, onSaved }) {
  const { t } = useTranslation()
  const [value, setValue] = useState(String(student.referrer?.id ?? ''))
  const [busy, setBusy] = useState(false)
  const people = useQuery({ queryKey: ['academic-referrers'], queryFn: () => api.get('/academic/referrers').then(r => r.data.data) })
  const options = Array.isArray(people.data) ? [...people.data] : []
  if (student.referrer && !options.some(u => u.id === student.referrer.id)) options.push(student.referrer)
  const save = async () => {
    setBusy(true)
    try { await api.put(`/students/${student.id}/referrer`, { referred_by: value ? Number(value) : null }); useUiStore.getState().addToast(t('common.saved')); onSaved() }
    catch { /* the interceptor shows it */ } finally { setBusy(false) }
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="student-referrer">
      <Select label={t('next_year.referrer')} placeholder={t('students.no_referrer')} value={value} onChange={e => setValue(e.target.value)}
        options={options.map(u => ({ value: String(u.id), label: u.name }))} />
      <div data-write="1"><Button onClick={save} loading={busy} disabled={value === String(student.referrer?.id ?? '')}>{t('common.save')}</Button></div>
    </Card>
  )
}

function Enrollments({ studentId, onChanged }) {
  const { t } = useTranslation()
  const term = useTerms()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const list = useQuery({ queryKey: ['students', 'enrollments', studentId], queryFn: () => api.get(`/students/${studentId}/enrollments`).then(r => r.data.data) })
  const batches = useQuery({ queryKey: ['batches', {}], queryFn: () => api.get('/batches').then(r => r.data.data) })
  const [action, setAction] = useState(null)        // { kind: 'add' | 'transfer' | 'end', row? }
  const { register, handleSubmit, reset, setError, formState: { errors, isSubmitting } } = useForm()
  const open = (kind, row) => { reset(kind === 'end' ? { status: 'dropped' } : kind === 'edit' ? { roll_no: row.roll_no ?? '', fee_override: row.fee_override ?? '', optional_subject_id: row.optional_subject_id ?? '', note: row.note ?? '' } : {}); setAction({ kind, row }) }
  // D296 GRP.3: the 4th subject list = optional subjects of this class (common + this section's group)
  const editRow = action?.kind === 'edit' ? action.row : null
  const subjects = useQuery({ queryKey: ['subjects', 'optional', editRow?.program?.id, editRow?.group_id], enabled: Boolean(editRow),
    queryFn: () => api.get('/subjects', { params: { program_id: editRow.program?.id, group_id: editRow.group_id || undefined } }).then(r => fourthOptions(r.data.data, editRow.group_id)) })   // D310: no group-only subject for a section without that group
  const done = () => { setAction(null); qc.invalidateQueries({ queryKey: ['students', 'enrollments', studentId] }); onChanged() }
  const submit = async (v) => {
    try {
      if (action.kind === 'add') await api.post('/enrollments', { student_id: Number(studentId), batch_id: v.batch_id, roll_no: v.roll_no || null })
      if (action.kind === 'transfer') await api.post(`/enrollments/${action.row.id}/transfer`, { batch_id: v.batch_id, roll_no: v.roll_no || null })
      // D295: roll, 4th subject and note; a class change stays a transfer
      if (action.kind === 'edit') await api.put(`/enrollments/${action.row.id}`, { roll_no: v.roll_no === '' ? null : Number(v.roll_no), optional_subject_id: v.optional_subject_id ? Number(v.optional_subject_id) : null, note: v.note || null,
        fee_override: v.fee_override === '' || v.fee_override == null ? null : String(v.fee_override).trim() })   // D324 FEE.3: empty = the class amount
      if (action.kind === 'end') await api.post(`/enrollments/${action.row.id}/end`, { status: v.status })
      useUiStore.getState().addToast(t('common.saved'))
      done()
    } catch (e) {
      Object.entries(e.response?.data?.errors ?? {}).forEach(([f, m]) => setError(f, { message: m[0] }))
      if (e.response?.status === 422 && !e.response.data.errors) useUiStore.getState().addToast(e.response.data.message, 'error')
    }
  }
  const batchOptions = (batches.data ?? []).map(b => ({ value: b.id, label: batchLabel(b) }))
  const columns = [
    { key: 'batch', label: term('batch'), primary: true, render: r => <span dir="auto">{r.label ?? `${r.program?.name} — ${r.batch?.name}`}</span> },
    { key: 'roll_no', label: t('academic.roll'), numeric: true },
    { key: 'status', label: t('academic.status'), render: r => <span className="inline-flex gap-1"><StatusBadge status={r.status === 'active' ? 'active' : r.status} />{r.is_primary && <span className="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium bg-primary-soft text-primary-fg">{t('students.primary')}</span>}</span> },
    // D324 FEE.3: the monthly fee history (own fee or the class amount) per class/section
    { key: 'monthly_fee', label: t('fees.own_fee.label'), numeric: true, render: r => r.monthly_fee == null ? '—' : <span className="inline-flex items-center gap-1" data-testid="monthly-fee">
      <Ltr>{r.monthly_fee}</Ltr><span className="text-xs text-content-muted">{t(r.monthly_fee_own ? 'fees.own_fee.own' : 'fees.own_fee.from_class')}</span></span> },
    { key: 'since', label: t('students.since'), render: r => r.enrolled_at ? <Ltr>{fmtDate(r.enrolled_at, locale)}{r.left_at ? ` – ${fmtDate(r.left_at, locale)}` : ''}</Ltr> : '—' },
    { key: 'actions', label: t('common.actions'), action: true, render: r => r.status === 'active' && (
      <span data-write="1" className="inline-flex gap-1" onClick={e => e.stopPropagation()}>
        <Button variant="ghost" onClick={() => open('edit', r)}>{t('common.edit')}</Button>
        <Button variant="ghost" onClick={() => open('transfer', r)}>{t('students.transfer')}</Button>
        <Button variant="ghost" onClick={() => open('end', r)}>{t('students.end')}</Button>
      </span>) },
  ]
  return (
    <Card className="flex flex-col gap-3">
      <div className="flex justify-end"><Button write variant="secondary" onClick={() => open('add')}>{t('students.enroll_more', { unit: term('batch') })}</Button></div>
      <List columns={columns} rows={list.data ?? []} loading={list.isPending} error={list.isError} onRetry={list.refetch} />
      <Modal open={action !== null} onClose={() => setAction(null)} title={action?.kind === 'edit' ? t('rolls.edit_enrollment') : action?.kind === 'end' ? t('students.end') : action?.kind === 'transfer' ? t('students.transfer') : t('students.enroll_more', { unit: term('batch') })}>
        <form onSubmit={handleSubmit(submit)} className="grid gap-3" noValidate>
          {action?.kind === 'edit'
            ? <>
                <Input label={t('academic.roll')} ltr inputMode="numeric" error={errors.roll_no?.message} {...register('roll_no', { pattern: { value: /^[1-9][0-9]*$/, message: t('rolls.positive') } })} />
                <Select label={t('rolls.optional_subject')} placeholder={t('academic.pick')} options={(subjects.data ?? []).map(s => ({ value: s.id, label: s.name }))} error={errors.optional_subject_id?.message} {...register('optional_subject_id')} />
                <Input label={t('fees.own_fee.label')} ltr inputMode="decimal" hint={t('fees.own_fee.empty_class')} error={errors.fee_override?.message} {...register('fee_override')} />
                <Input label={t('rolls.note')} error={errors.note?.message} {...register('note')} />
              </>
            : action?.kind === 'end'
            ? <Select label={t('academic.status')} options={[{ value: 'dropped', label: t('students.end_dropped') }, { value: 'completed', label: t('students.end_completed') }]} {...register('status')} />
            : <>
                <Select label={term('batch')} placeholder={t('academic.pick')} options={batchOptions} error={errors.batch_id?.message ?? errors.student_id?.message} {...register('batch_id', { required: term('batch') })} />
                <Input label={t('academic.roll')} ltr inputMode="numeric" error={errors.roll_no?.message} {...register('roll_no')} />
              </>}
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={() => setAction(null)}>{t('common.cancel')}</Button>
            <Button type="submit" loading={isSubmitting}>{t('common.save')}</Button>
          </div>
        </form>
      </Modal>
    </Card>
  )
}

function Consents({ studentId }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const { preview, loading } = usePrint()
  const list = useQuery({ queryKey: ['students', 'consents', studentId], queryFn: () => api.get(`/students/${studentId}/consents`).then(r => r.data.data) })
  const set = async (type, status) => {
    await api.post(`/students/${studentId}/consents`, { type, status })
    useUiStore.getState().addToast(t('common.saved'))
    qc.invalidateQueries({ queryKey: ['students', 'consents', studentId] })
  }
  if (list.isPending) return <Card><Loader type="skeleton" rows={4} /></Card>
  if (list.isError) return <ErrorState onRetry={list.refetch} />
  return (
    <Card>
      <div className="flex flex-wrap items-center justify-between gap-2 mb-3">
        <p className="text-sm text-content-muted">{t('students.consent_paper')}</p>
        <Button variant="secondary" loading={loading} onClick={() => preview(`/students/${studentId}/consent-form.pdf`)}>{t('students.consent_form_pdf')}</Button>
      </div>
      <ul className="flex flex-col divide-y divide-line">
        {list.data.map(c => (
          <li key={c.type} className="flex flex-wrap items-center justify-between gap-2 py-3">
            <span>
              <span className="font-medium">{t(`consent.${c.type}.title`)}</span>
              <span className="block text-xs text-content-muted">
                {c.status ? `${t(c.status === 'granted' ? 'students.grant' : 'students.revoke')} · ${t('students.via', { method: t(`students.methods.${c.method}`) })}${(c.granted_at ?? c.revoked_at) ? ` · ${fmtDate(c.granted_at ?? c.revoked_at, locale)}` : ''}` : t('students.not_recorded')}
              </span>
            </span>
            <span data-write="1" className="inline-flex gap-1" role="group" aria-label={t(`consent.${c.type}.title`)}>
              <Button variant={c.status === 'granted' ? 'primary' : 'secondary'} onClick={() => set(c.type, 'granted')} aria-pressed={c.status === 'granted'}>{t('students.grant')}</Button>
              <Button variant={c.status === 'revoked' ? 'primary' : 'secondary'} onClick={() => set(c.type, 'revoked')} aria-pressed={c.status === 'revoked'}>{t('students.revoke')}</Button>
            </span>
          </li>
        ))}
      </ul>
    </Card>
  )
}

// Step 8.1 (D27, privacy-and-consent.md 5.1): cannot be undone - the admin types the student's name to confirm
function Anonymize({ open, student, onClose, onDone }) {
  const { t } = useTranslation()
  const [name, setName] = useState('')
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(false)
  const go = async () => {
    setBusy(true); setError(null)
    try {
      await api.post(`/students/${student.id}/anonymize`, { confirm_name: name })
      useUiStore.getState().addToast(t('privacy.anonymized'))
      setName(''); onDone()
    } catch (e) { setError(e.response?.data?.message ?? t('privacy.failed')) } finally { setBusy(false) }
  }
  return (
    <Modal open={open} onClose={onClose} title={t('privacy.anonymize')}>
      <div className="flex flex-col gap-3" data-testid="anonymize">
        <p className="text-sm">{t('privacy.anonymize_hint')}</p>
        <Input label={t('privacy.type_name', { name: student.name })} value={name} onChange={e => setName(e.target.value)} error={error} name="confirm_name" />
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button>
          <Button variant="danger" onClick={go} loading={busy} disabled={name.trim() !== (student.name ?? '').trim()} data-action="confirm-anonymize">{t('privacy.anonymize')}</Button>
        </div>
      </div>
    </Modal>
  )
}
