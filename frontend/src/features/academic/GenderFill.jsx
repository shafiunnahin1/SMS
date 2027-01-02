import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'

// D399 YR.2: boy or girl for the students of a class who miss it, all on one list and saved once. rows = [{ id, roll, name }]
export default function GenderFill({ rows, busy, onSave, onCancel }) {
  const { t } = useTranslation()
  const [set, setSet] = useState({})
  const rest = (g) => setSet(s => Object.fromEntries(rows.map(r => [r.id, s[r.id] ?? g])))
  const ids = (g) => rows.filter(r => set[r.id] === g).map(r => r.id)
  const done = ids('male').length + ids('female').length
  const pick = (r, g) => (
    <button key={g} type="button" aria-pressed={set[r.id] === g} onClick={() => setSet(s => ({ ...s, [r.id]: s[r.id] === g ? undefined : g }))}
      aria-label={`${r.name}: ${t(`year_sections.one_${g}`)}`}
      className={`rounded-token px-3 h-9 text-sm [border:1px_solid_var(--line)] focus-visible:ring-2 focus-visible:ring-primary-fg ${set[r.id] === g ? 'bg-primary text-on-primary' : 'bg-surface text-content'}`}>
      {t(`year_sections.one_${g}`)}</button>)
  return (
    <div className="flex flex-col gap-3">
      <p className="text-sm text-content-muted">{t('year_sections.gender_hint')}</p>
      <div className="flex flex-wrap gap-2">
        <Button variant="secondary" onClick={() => rest('male')}>{t('year_sections.rest_male')}</Button>
        <Button variant="secondary" onClick={() => rest('female')}>{t('year_sections.rest_female')}</Button>
      </div>
      <ul className="flex max-h-96 flex-col overflow-y-auto">
        {rows.map(r => (
          <li key={r.id} className="flex items-center justify-between gap-2 border-b py-1">
            <span className="min-w-0 text-sm"><Ltr>{r.roll ?? '—'}</Ltr> <span dir="auto">{r.name}</span></span>
            <span className="flex shrink-0 gap-1">{pick(r, 'male')}{pick(r, 'female')}</span>
          </li>))}
      </ul>
      <div className="flex flex-wrap gap-2">
        <Button write onClick={() => onSave({ male: ids('male'), female: ids('female') })} loading={busy} disabled={!done}>{t('year_sections.save_n', { n: done })}</Button>
        <Button variant="secondary" onClick={onCancel}>{t('common.cancel')}</Button>
      </div>
    </div>
  )
}
