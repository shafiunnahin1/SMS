import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useTerms } from '../../../hooks/useTerms'
import { useUiStore } from '../../../store/uiStore'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Loader from '../../../components/Loader'
import { ErrorState } from '../../../components/StateViews'
import { Input, Select } from '../../../components/FormField'
import StudentForm from '../../../features/students/StudentForm'   // D315 SF.2: the one student form
import Check from '../../../features/academic/Check'
import { toFormData, multipart } from '../../../features/students/formData'
import { useState } from 'react'
import { useAuthStore } from '../../../store/authStore'
import { useModules } from '../../../hooks/useModules'
import AdmissionDiscounts from '../../../features/fees/AdmissionDiscounts'
import { discountFields } from '../../../features/fees/discountFields'
import { batchLabel } from '../../../lib/batchLabel'

const ADMISSION = ['batch_id', 'roll_no', 'student_id']

// POST /students: admission + first enrollment; the student ID is generated when left empty; the guardian phone makes the parent account.
// D169 STW.3 `staff`: no guardian-consent boxes (staff record no consent), back to the staff list, and the batch picker only when the
// staff batch list loads (it is limited to a teacher's own batches) - otherwise the head places the student later.
export default function StudentAdd({ staff = false }) {
  const { t } = useTranslation()
  const term = useTerms()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const back = staff ? '/staff/students' : '/admin/students'
  const batches = useQuery({ queryKey: ['batches', staff], queryFn: () => api.get('/batches').then(r => r.data.data), retry: staff ? false : undefined })
  // D275 ADF.4: only the principal gives discounts with an admission (anyone else requests one later)
  const role = useAuthStore(s => s.user?.role)
  const { has } = useModules()
  const canDiscount = !staff && role === 'admin' && has('fees')
  const [discounts, setDiscounts] = useState({})
  const [discountError, setDiscountError] = useState(null)
  const [admission, setAdmission] = useState(staff ? { batch_id: '', roll_no: '', student_id: '' } : { batch_id: '', roll_no: '', student_id: '', consent_data: true, consent_sms: true })
  const [admissionErrors, setAdmissionErrors] = useState({})

  const onSubmit = async (body, photo, setError) => {
    try {
      setDiscountError(null)
      const { data } = await api.post('/students', toFormData({ ...body, ...admission, photo, ...(canDiscount ? discountFields(discounts) : {}) }), multipart)
      useUiStore.getState().addToast(data.data.admission_complete === false
        ? t('students.admission_incomplete_saved', { id: data.data.student_id }) : t('students.admitted', { id: data.data.student_id }), data.data.admission_complete === false ? 'warning' : undefined)
      qc.invalidateQueries({ queryKey: ['students'] }); qc.invalidateQueries({ queryKey: ['staff-students'] })
      navigate(back)
    } catch (e) {
      Object.entries(e.response?.data?.errors ?? {}).forEach(([f, m]) => (f.startsWith('waivers') ? setDiscountError(m[0])
        : ADMISSION.includes(f) ? setAdmissionErrors(x => ({ ...x, [f]: m[0] })) : setError(f, { message: m[0] })))
    }
  }

  if (batches.isPending) return <><PageHeader title={t('students.add')} /><Card><Loader type="form" fields={5} /></Card></>
  if (batches.isError && !staff) return <ErrorState onRetry={batches.refetch} />
  const options = (batches.data ?? []).map(b => ({ value: b.id, label: batchLabel(b) }))

  const field = k => e => setAdmission(a => ({ ...a, [k]: e.target.value }))
  // the add page's own boxes inside the one form's student section (D315 (2): the class/section stays marked as now)
  const extra = () => <>
    {batches.isError ? <p className="text-sm text-content-muted sm:col-span-2" data-testid="staff-no-batch">{t('staff_context.batch_later', { unit: term('batch') })}</p>
      : <Select label={term('batch')} placeholder={t('students.select_unit')} options={options} error={admissionErrors.batch_id} name="batch_id" value={admission.batch_id} onChange={field('batch_id')} />}
    <Input label={t('students.roll')} ltr inputMode="numeric" error={admissionErrors.roll_no} name="roll_no" value={admission.roll_no} onChange={field('roll_no')} />
    <Input label={t('students.student_id')} ltr hint={t('students.auto_id')} error={admissionErrors.student_id} name="student_id" value={admission.student_id} onChange={field('student_id')} />
    {canDiscount && <div className="sm:col-span-2"><AdmissionDiscounts value={discounts} onChange={setDiscounts} errors={{ waivers: discountError }} /></div>}
    {!staff && <fieldset className="sm:col-span-2 flex flex-col gap-1">
      <legend className="text-sm font-medium mb-1">{t('students.consent_title')}</legend>
      <Check label={t('students.consent_data')} checked={admission.consent_data} onChange={e => setAdmission(a => ({ ...a, consent_data: e.target.checked }))} />
      <Check label={t('students.consent_sms')} checked={admission.consent_sms} onChange={e => setAdmission(a => ({ ...a, consent_sms: e.target.checked }))} />
    </fieldset>}
  </>

  return (
    <div>
      <PageHeader title={t('students.add')} />
      <Card><StudentForm extra={extra} onSubmit={onSubmit} onCancel={() => navigate(back)} /></Card>
    </div>
  )
}
