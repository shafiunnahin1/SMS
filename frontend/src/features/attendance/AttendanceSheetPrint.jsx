import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useTerms } from '../../hooks/useTerms'
import Card from '../../components/Card'
import PrintButton from '../../components/PrintButton'
import { Input } from '../../components/FormField'
import { thisMonth } from './AttendanceReport'

/** '2027-01' and -1 -> '2026-12' */
export const addMonths = (month, n) => {
  const [y, m] = month.split('-').map(Number)
  return new Date(Date.UTC(y, m - 1 + n, 1)).toISOString().slice(0, 7)
}

// D403 ATS.1: the monthly attendance sheet on paper (GET /attendance/sheet, PDF): empty for the whole month, or with the days already saved
export default function AttendanceSheetPrint({ batchSelect, batchId }) {
  const { t } = useTranslation()
  const term = useTerms()
  const now = thisMonth()
  const [month, setMonth] = useState(now)
  const [filled, setFilled] = useState(false)
  const [whole, setWhole] = useState(false)
  const [from, to] = [addMonths(now, -1), addMonths(now, 1)]
  const choice = (name, checked, onChange, label, hint) => (
    <label className="flex min-h-11 items-start gap-2 py-1 text-sm">
      <input type="radio" name={name} checked={checked} onChange={onChange} className="mt-1 h-4 w-4 shrink-0 accent-[var(--color-primary)]" />
      <span><span className="font-semibold">{label}</span>{hint && <span className="block text-content-muted">{hint}</span>}</span>
    </label>
  )
  const names = { batch: term('batch'), program: term('program') }
  return (
    <Card className="flex flex-col gap-4" data-testid="attendance-sheet-print">
      <p className="text-sm text-content-muted">{t('attendance.sheet.intro')}</p>
      <div className="grid gap-3 sm:grid-cols-2">
        {batchSelect}
        <Input label={t('attendance.month')} type="month" ltr value={month} min={from} max={to} onChange={e => setMonth(e.target.value)} />
      </div>
      <div className="grid gap-3 sm:grid-cols-2">
        <fieldset>
          <legend className="mb-1 text-sm text-content-muted">{t('attendance.sheet.marks')}</legend>
          {choice('sheet-filled', !filled, () => setFilled(false), t('attendance.sheet.blank'), t('attendance.sheet.blank_hint'))}
          {choice('sheet-filled', filled, () => setFilled(true), t('attendance.sheet.filled'), t('attendance.sheet.filled_hint'))}
        </fieldset>
        <fieldset>
          <legend className="mb-1 text-sm text-content-muted">{t('attendance.sheet.whose')}</legend>
          {choice('sheet-whole', !whole, () => setWhole(false), t('attendance.sheet.one', names))}
          {choice('sheet-whole', whole, () => setWhole(true), t('attendance.sheet.whole', names), t('attendance.sheet.whole_hint', names))}
        </fieldset>
      </div>
      <p className="text-sm text-content-muted">{t('attendance.sheet.holidays')}</p>
      {month >= from && month <= to
        ? <div><PrintButton variant="primary" label={t('attendance.sheet.print')} url="/attendance/sheet" filename={`attendance-sheet-${month}.pdf`}
            params={{ batch_id: batchId, month, filled: filled ? 1 : 0, whole: whole ? 1 : 0 }} /></div>
        : <p role="alert" className="text-sm text-danger">{t('attendance.sheet.months')}</p>}
    </Card>
  )
}
