import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'

// D295 (4)(6): edit a whole section's rolls, preview the changes and duplicates, save once (one transaction on the server)
export default function RollEditor({ batchId, members, onDone, onCancel }) {
  const { t } = useTranslation()
  const [rolls, setRolls] = useState(() => Object.fromEntries(members.map(m => [m.enrollment_id, m.roll_no == null ? '' : String(m.roll_no)])))
  const [saving, setSaving] = useState(false)
  const [error, setError] = useState(null)

  const dupes = useMemo(() => {
    const seen = {}
    Object.values(rolls).forEach(r => { if (r !== '') seen[r] = (seen[r] ?? 0) + 1 })
    return new Set(Object.keys(seen).filter(r => seen[r] > 1))
  }, [rolls])
  const bad = Object.values(rolls).some(r => r !== '' && !/^[1-9][0-9]*$/.test(r))
  const changes = members.filter(m => (m.roll_no == null ? '' : String(m.roll_no)) !== rolls[m.enrollment_id])

  const byName = () => {
    const sorted = [...members].sort((a, b) => (a.name ?? '').localeCompare(b.name ?? ''))
    setRolls(Object.fromEntries(sorted.map((m, i) => [m.enrollment_id, String(i + 1)])))
  }
  const save = async () => {
    setSaving(true); setError(null)
    try {
      const res = await api.put(`/batches/${batchId}/rolls`, { rolls: changes.map(m => ({ enrollment_id: m.enrollment_id, roll_no: rolls[m.enrollment_id] === '' ? null : Number(rolls[m.enrollment_id]) })) })
      useUiStore.getState().addToast(t('rolls.saved', { n: res.data.data.changed }))
      onDone()
    } catch (e) {
      const errs = e.response?.data?.errors
      setError(errs ? Object.values(errs).flat()[0] : (e.response?.data?.message ?? t('rolls.error')))
    } finally { setSaving(false) }
  }

  return (
    <div className="flex flex-col gap-3" data-testid="roll-editor">
      <div className="flex flex-wrap items-center gap-2">
        <Button variant="secondary" onClick={byName}>{t('rolls.by_name')}</Button>
        <span className="text-xs text-content-muted">{t('rolls.by_name_hint')}</span>
      </div>
      <ul className="flex flex-col divide-y divide-line">
        {members.map(m => {
          const v = rolls[m.enrollment_id]
          const wrong = dupes.has(v) || (v !== '' && !/^[1-9][0-9]*$/.test(v))
          return (
            <li key={m.enrollment_id} className="flex items-center gap-3 py-2">
              <input aria-label={m.name} dir="ltr" inputMode="numeric" value={v} onChange={e => setRolls(r => ({ ...r, [m.enrollment_id]: e.target.value.trim() }))}
                aria-invalid={wrong} className={`w-20 rounded-token border px-2 py-1 bg-surface ${wrong ? 'border-danger' : 'border-line'}`} />
              <span dir="auto" className="flex-1 min-w-0 truncate">{m.name}</span>
              <Ltr className="text-xs text-content-muted">{m.code}</Ltr>
            </li>
          )
        })}
      </ul>
      <div className="rounded-token border border-line p-3 text-sm" aria-live="polite">
        <p className="font-medium mb-1">{t('rolls.preview')}</p>
        {[...dupes].map(r => <p key={r} role="alert" className="text-danger">{t('rolls.duplicate', { roll: r })}</p>)}
        {changes.length === 0 ? <p className="text-content-muted">{t('rolls.none_changed')}</p>
          : changes.map(m => <p key={m.enrollment_id} dir="auto">{t('rolls.change', { name: m.name, from: m.roll_no ?? t('rolls.empty'), to: rolls[m.enrollment_id] || t('rolls.empty') })}</p>)}
      </div>
      {error && <p role="alert" className="text-danger text-sm">{error}</p>}
      <div className="flex justify-end gap-2">
        <Button variant="secondary" onClick={onCancel}>{t('rolls.cancel')}</Button>
        <Button write onClick={save} loading={saving} disabled={dupes.size > 0 || bad || changes.length === 0}>{t('rolls.save')}</Button>
      </div>
    </div>
  )
}
