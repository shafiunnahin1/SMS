import { useTranslation } from 'react-i18next'
import { useNavigate, useSearchParams } from 'react-router-dom'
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
import { usePageEdit } from '../../../features/admin-panel/usePageRole'
import { useModules } from '../../../hooks/useModules'
import AdmissionDiscounts from '../../../features/fees/AdmissionDiscounts'
import { discountFields } from '../../../features/fees/discountFields'
import { batchLabel } from '../../../lib/batchLabel'
import { useClassMonthly, classAmountFor, ownFeeValue } from '../../../features/fees/ownFee'

const ADMISSION = ['batch_id', 'roll_no', 'student_id', 'fee_override']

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
  // D275 ADF.4: only the principal gives discounts with an admission (anyone else requests one later); D353 (3): also a person with
  // the students page ticked "edit"
  const head = usePageEdit()
  const { has } = useModules()
  const canDiscount = !staff && head && has('fees')
  const [discounts, setDiscounts] = useState({})
  const [discountError, setDiscountError] = useState(null)
  const [admission, setAdmission] = useState(staff ? { batch_id: '', roll_no: '', student_id: '' } : { batch_id: '', roll_no: '', student_id: '', consent_data: true, consent_sms: true })
  const [admissionErrors, setAdmissionErrors] = useState({})
  // D324 FEE.3: "মাসিক বেতন" starts as the class amount (boys / girls by the chosen gender); a different amount is this student's own
  // fee. Never for staff (D169 (3)).
  const ownFee = !staff && has('fees')
  const [fee, setFee] = useState(null)   // null = not typed: shows the class amount
  const monthly = useClassMonthly(admission.batch_id, ownFee)
  // D318 UPC.1: "Admit" on a dashboard sibling reminder opens this page with ?sibling_of=<elder>&sib=<row>; the form starts with the
  // family's details (the same guardian phone links the same parent account) and the reminder turns off once saved
  const [params] = useSearchParams()
  const siblingOf = params.get('sibling_of'); const sibIndex = params.get('sib')
  const upcoming = useQuery({ queryKey: ['upcoming-siblings'], enabled: Boolean(siblingOf), queryFn: () => api.get('/students/upcoming-siblings').then(r => r.data.data) })
  const sibling = siblingOf ? (upcoming.data ?? []).find(r => String(r.elder_id) === siblingOf && String(r.index) === sibIndex) : null

  const onSubmit = async (body, photo, setError) => {
    try {
      setDiscountError(null)
      const own = ownFee ? ownFeeValue(fee, classAmountFor(monthly.data, body.gender)) : undefined
      const { data } = await api.post('/students', toFormData({ ...body, ...admission, ...(own !== undefined ? { fee_override: own } : {}), ...(sibling ? { sibling_of: sibling.elder_id, sibling_index: sibling.index } : {}), photo, ...(canDiscount ? discountFields(discounts) : {}) }), multipart)
      useUiStore.getState().addToast(data.data.admission_complete === false
        ? t('students.admission_incomplete_saved', { id: data.data.student_id }) : t('students.admitted', { id: data.data.student_id }), data.data.admission_complete === false ? 'warning' : undefined)
      qc.invalidateQueries({ queryKey: ['students'] }); qc.invalidateQueries({ queryKey: ['staff-students'] }); qc.invalidateQueries({ queryKey: ['upcoming-siblings'] })
      navigate(back)
    } catch (e) {
      Object.entries(e.response?.data?.errors ?? {}).forEach(([f, m]) => (f.startsWith('waivers') ? setDiscountError(m[0])
        : ADMISSION.includes(f) ? setAdmissionErrors(x => ({ ...x, [f]: m[0] })) : setError(f, { message: m[0] })))
    }
  }

  if (batches.isPending || (siblingOf && upcoming.isPending)) return <><PageHeader title={t('students.add')} /><Card><Loader type="form" fields={5} /></Card></>
  if (batches.isError && !staff) return <ErrorState onRetry={batches.refetch} />
  const options = (batches.data ?? []).map(b => ({ value: b.id, label: batchLabel(b) }))

  const field = k => e => setAdmission(a => ({ ...a, [k]: e.target.value }))
  // the add page's own boxes inside the one form's student section (D315 (2): the class/section stays marked as now)
  const extra = (register, errors, watch) => { const classAmount = classAmountFor(monthly.data, watch?.('gender')); return <>
    {batches.isError ? <p className="text-sm text-content-muted sm:col-span-2" data-testid="staff-no-batch">{t('staff_context.batch_later', { unit: term('batch') })}</p>
      : <Select label={term('batch')} placeholder={t('students.select_unit')} options={options} error={admissionErrors.batch_id} name="batch_id" value={admission.batch_id} onChange={e => { setFee(null); field('batch_id')(e) }} />}
    <Input label={t('students.roll')} ltr inputMode="numeric" error={admissionErrors.roll_no} name="roll_no" value={admission.roll_no} onChange={field('roll_no')} />
    <Input label={t('students.student_id')} ltr hint={t('students.auto_id')} error={admissionErrors.student_id} name="student_id" value={admission.student_id} onChange={field('student_id')} />
    {ownFee && admission.batch_id && <Input label={t('fees.own_fee.label')} ltr inputMode="decimal" name="fee_override" data-testid="own-fee"
      hint={classAmount !== null ? t('fees.own_fee.class_amount', { amount: classAmount }) : t('fees.own_fee.hint')} error={admissionErrors.fee_override}
      value={fee ?? classAmount ?? ''} onChange={e => setFee(e.target.value)} />}
    {canDiscount && <div className="sm:col-span-2"><AdmissionDiscounts value={discounts} onChange={setDiscounts} errors={{ waivers: discountError }} /></div>}
    {!staff && <fieldset className="sm:col-span-2 flex flex-col gap-1">
      <legend className="text-sm font-medium mb-1">{t('students.consent_title')}</legend>
      <Check label={t('students.consent_data')} checked={admission.consent_data} onChange={e => setAdmission(a => ({ ...a, consent_data: e.target.checked }))} />
      <Check label={t('students.consent_sms')} checked={admission.consent_sms} onChange={e => setAdmission(a => ({ ...a, consent_sms: e.target.checked }))} />
    </fieldset>}
  </> }

  return (
    <div>
      <PageHeader title={t('students.add')} />
      <Card><StudentForm key={sibling ? 'sib' : 'new'} initial={sibling?.prefill ?? undefined} extra={extra} onSubmit={onSubmit} onCancel={() => navigate(back)} /></Card>
    </div>
  )
}
