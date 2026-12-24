import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'
import { RELIGIONS } from './religions'

// D316: set the religion (D314 keys) of every student of one section; saves only the changed rows through PUT /students/{id}
export default function ReligionEditor({ members, onDone, onCancel }) {
  const { t } = useTranslation()
  const [picks, setPicks] = useState(() => Object.fromEntries(members.map(m => [m.student_id, RELIGIONS.includes(m.religion) ? m.religion : ''])))
  const [all, setAll] = useState('')
  const [onlyEmpty, setOnlyEmpty] = useState(false)
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState(null)
  const was = (m) => (RELIGIONS.includes(m.religion) ? m.religion : '')
  const changes = members.filter(m => picks[m.student_id] && was(m) !== picks[m.student_id])
  const shown = onlyEmpty ? members.filter(m => !was(m)) : members

  const save = async () => {
    setSaving(true); setError(null)
    let done = 0
    for (const m of changes) {
      try {
        await api.put(`/students/${m.student_id}`, { religion: picks[m.student_id] })
        done++
      } catch (e) {
        const errs = e.response?.data?.errors
        setError(t('religions.failed', { name: m.name, reason: errs ? Object.values(errs).flat()[0] : (e.response?.data?.message ?? '') }))
        break
      }
    }
    setSaving(false)
    if (done) useUiStore.getState().addToast(t('religions.saved', { n: done }))
    if (done === changes.length) onDone()
  }

  const select = (value, onChange, label) => (
    <select aria-label={label} value={value} onChange={e => onChange(e.target.value)} className="rounded-token border border-line px-2 py-1 bg-surface min-w-0">
      <option value="">{t('religions.not_set')}</option>
      {RELIGIONS.map(k => <option key={k} value={k}>{t(`religions.${k}`)}</option>)}
    </select>)

  return (
    <div className="flex flex-col gap-3" data-testid="religion-editor">
      <div className="flex flex-wrap items-center gap-2">
        {select(all, setAll, t('religions.for_all'))}
        <Button variant="secondary" disabled={!all} onClick={() => setPicks(p => ({ ...p, ...Object.fromEntries(shown.map(m => [m.student_id, all])) }))}>{t('religions.apply_all')}</Button>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={onlyEmpty} onChange={e => setOnlyEmpty(e.target.checked)} />{t('religions.only_empty')}</label>
      </div>
      <p className="text-xs text-content-muted">{t('religions.apply_hint')}</p>
      <ul className="flex flex-col divide-y divide-line">
        {shown.map(m => (
          <li key={m.student_id} className="flex flex-wrap items-center gap-3 py-2">
            <Ltr className="w-10 text-sm text-content-muted">{m.roll_no ?? '—'}</Ltr>
            <span dir="auto" className="flex-1 min-w-0 truncate">{m.name}</span>
            {select(picks[m.student_id], v => setPicks(p => ({ ...p, [m.student_id]: v })), m.name)}
          </li>
        ))}
      </ul>
      <p className="text-sm text-content-muted" aria-live="polite">{t('religions.changed', { n: changes.length })}</p>
      {error && <p role="alert" className="text-danger text-sm">{error}</p>}
      <div className="flex justify-end gap-2">
        <Button variant="secondary" onClick={onCancel}>{t('rolls.cancel')}</Button>
        <Button write onClick={save} loading={saving} disabled={changes.length === 0}>{t('religions.save')}</Button>
      </div>
    </div>
  )
}
