import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'

// D310: the optional subjects a student of this section may take = optional, and common or of the section's group (D308)
export const fourthOptions = (subjects, groupId) => (subjects ?? []).filter(s => s.is_optional && (!(s.group_ids ?? []).length || (groupId != null && s.group_ids.includes(Number(groupId)))))

// D310: set every student's 4th subject of one section; saves only the changed rows through PUT /enrollments/{id}
export default function FourthSubjectEditor({ batch, members, onDone, onCancel }) {
  const { t } = useTranslation()
  const subjects = useQuery({ queryKey: ['subjects', 'fourth', batch.program_id, batch.group_id],
    queryFn: () => api.get('/subjects', { params: { program_id: batch.program_id } }).then(r => fourthOptions(r.data.data, batch.group_id)) })
  const [picks, setPicks] = useState(() => Object.fromEntries(members.map(m => [m.enrollment_id, m.optional_subject_id ? String(m.optional_subject_id) : ''])))
  const [all, setAll] = useState('')
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState(null)
  const options = subjects.data ?? []
  const changes = members.filter(m => (m.optional_subject_id ? String(m.optional_subject_id) : '') !== picks[m.enrollment_id])

  const save = async () => {
    setSaving(true); setError(null)
    let done = 0
    for (const m of changes) {
      try {
        await api.put(`/enrollments/${m.enrollment_id}`, { optional_subject_id: picks[m.enrollment_id] ? Number(picks[m.enrollment_id]) : null })
        done++
      } catch (e) {
        const errs = e.response?.data?.errors
        setError(t('fourth.failed', { name: m.name, reason: errs ? Object.values(errs).flat()[0] : (e.response?.data?.message ?? '') }))
        break
      }
    }
    setSaving(false)
    if (done) useUiStore.getState().addToast(t('fourth.saved', { n: done }))
    if (done === changes.length) onDone()
  }

  if (subjects.isPending) return <p className="text-sm text-content-muted">{t('common.loading')}</p>
  if (!options.length) return (
    <div className="flex flex-col gap-3"><p className="text-sm text-content-muted">{t('fourth.none')}</p>
      <div className="flex justify-end"><Button variant="secondary" onClick={onCancel}>{t('rolls.cancel')}</Button></div></div>)
  const select = (value, onChange, label) => (
    <select aria-label={label} value={value} onChange={e => onChange(e.target.value)} className="rounded-token border border-line px-2 py-1 bg-surface min-w-0">
      <option value="">{t('fourth.no_subject')}</option>
      {options.map(s => <option key={s.id} value={String(s.id)}>{s.name}</option>)}
    </select>)

  return (
    <div className="flex flex-col gap-3" data-testid="fourth-editor">
      <div className="flex flex-wrap items-center gap-2">
        {select(all, setAll, t('fourth.for_all'))}
        <Button variant="secondary" onClick={() => setPicks(Object.fromEntries(members.map(m => [m.enrollment_id, all])))}>{t('fourth.apply_all')}</Button>
        <span className="text-xs text-content-muted">{t('fourth.apply_hint')}</span>
      </div>
      <ul className="flex flex-col divide-y divide-line">
        {members.map(m => (
          <li key={m.enrollment_id} className="flex flex-wrap items-center gap-3 py-2">
            <Ltr className="w-10 text-sm text-content-muted">{m.roll_no ?? '—'}</Ltr>
            <span dir="auto" className="flex-1 min-w-0 truncate">{m.name}</span>
            {select(picks[m.enrollment_id], v => setPicks(p => ({ ...p, [m.enrollment_id]: v })), m.name)}
          </li>
        ))}
      </ul>
      <p className="text-sm text-content-muted" aria-live="polite">{t('fourth.changed', { n: changes.length })}</p>
      {error && <p role="alert" className="text-danger text-sm">{error}</p>}
      <div className="flex justify-end gap-2">
        <Button variant="secondary" onClick={onCancel}>{t('rolls.cancel')}</Button>
        <Button write onClick={save} loading={saving} disabled={changes.length === 0}>{t('fourth.save')}</Button>
      </div>
    </div>
  )
}
