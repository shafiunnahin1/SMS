import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import { useUiStore } from '../../store/uiStore'
import { Select } from '../../components/FormField'
import StudentForm from '../students/StudentForm'
import Check from '../academic/Check'
import { toFormData, multipart } from '../students/formData'
import { batchName } from '../../lib/batchLabel'

// D335 FAF.2: admitting from an application opens the full admission form, started with the application's details; saving creates
// the student (POST `url`: /leads/{id}/convert or /admission/leads/{id}/admit) - a tap alone creates nothing
export default function LeadAdmitForm({ lead, url, batches, onDone, onCancel }) {
  const { t } = useTranslation()
  const term = useTerms()
  const [batchId, setBatchId] = useState(lead.interested_batch_id ? String(lead.interested_batch_id) : '')
  const [consent, setConsent] = useState({ consent_data: true, consent_sms: true })
  const initial = { name: lead.name ?? '', guardian_phone: lead.phone ?? '', guardian_email: lead.email ?? '', father_name: lead.guardian_name ?? '', studying_at: lead.current_class ?? '' }
  const onSubmit = async (body, photo, setError) => {
    try {
      await api.post(url, toFormData({ ...body, ...consent, ...(batchId ? { batch_ids: [Number(batchId)] } : {}), photo }), multipart)
      useUiStore.getState().addToast(t('common.saved')); onDone()
    } catch (e) {
      Object.entries(e.response?.data?.errors ?? {}).forEach(([f, m]) => { if (!f.startsWith('batch_ids')) setError(f, { message: m[0] }) })
    }
  }
  const extra = () => <>
    <Select label={term('batch')} placeholder={t('leads.no_batch')} value={batchId} onChange={e => setBatchId(e.target.value)} name="lead_batch"
      options={batches.map(b => ({ value: String(b.id), label: batchName(b) }))} />
    <fieldset className="sm:col-span-2 flex flex-col gap-1">
      <legend className="text-sm font-medium mb-1">{t('students.consent_title')}</legend>
      <Check label={t('students.consent_data')} checked={consent.consent_data} onChange={e => setConsent(c => ({ ...c, consent_data: e.target.checked }))} />
      <Check label={t('students.consent_sms')} checked={consent.consent_sms} onChange={e => setConsent(c => ({ ...c, consent_sms: e.target.checked }))} />
    </fieldset>
  </>
  return <div data-testid="lead-admit"><StudentForm initial={initial} extra={extra} onSubmit={onSubmit} onCancel={onCancel} /></div>
}
