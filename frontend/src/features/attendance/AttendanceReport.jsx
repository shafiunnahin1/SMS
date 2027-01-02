import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { Download, Printer } from 'lucide-react'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import { usePrint } from '../../hooks/usePrint'
import Button from '../../components/Button'
import Card from '../../components/Card'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import { Input } from '../../components/FormField'
import AttendanceGrid, { LETTERS } from './AttendanceGrid'

export const thisMonth = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' }).slice(0, 7)

// Step 4.3 month report, D403 ATS.2: GET /attendance/report?batch_id=&month=&whole= - one section or every section of the class that the
// person may see, in the grid of the printed sheet; print and PDF are the same paper (format=pdf)
export default function AttendanceReport({ batchSelect, batchId }) {
  const { t } = useTranslation()
  const term = useTerms()
  const [month, setMonth] = useState(thisMonth)
  const [whole, setWhole] = useState(false)
  const print = usePrint()
  const params = { batch_id: batchId, month, whole: whole ? 1 : 0 }
  const report = useQuery({ queryKey: ['attendance', 'report', batchId, month, whole], enabled: Boolean(batchId && month),
    queryFn: () => api.get('/attendance/report', { params }).then(r => r.data.data) })
  const grid = report.data?.grid
  const paper = { ...params, format: 'pdf' }
  const names = { batch: term('batch'), program: term('program') }
  return (
    <>
      <Card className="flex flex-col gap-3">
        <div className="grid gap-3 sm:grid-cols-2">
          {batchSelect}
          <Input label={t('attendance.month')} type="month" ltr value={month} max={thisMonth()} onChange={e => setMonth(e.target.value)} />
        </div>
        <div className="flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap gap-x-4">
            {[false, true].map(v => (
              <label key={String(v)} className="flex min-h-11 items-center gap-2 text-sm">
                <input type="radio" name="report-whole" checked={whole === v} onChange={() => setWhole(v)} className="h-4 w-4 accent-[var(--color-primary)]" />
                {t(v ? 'attendance.report.whole' : 'attendance.report.one', names)}
              </label>
            ))}
          </div>
          {grid && <div className="flex flex-wrap gap-2">
            <Button variant="secondary" loading={print.loading} onClick={() => print.preview('/attendance/report', paper)}><Printer aria-hidden="true" className="h-4 w-4" />{t('attendance.report.print')}</Button>
            <Button variant="secondary" loading={print.loading} onClick={() => print.download('/attendance/report', `attendance-report-${month}.pdf`, paper)}><Download aria-hidden="true" className="h-4 w-4" />{t('attendance.report.pdf')}</Button>
          </div>}
        </div>
      </Card>
      {!month ? null : report.isPending ? <Card><Loader type="skeleton" rows={6} /></Card> : report.isError || !grid ? <ErrorState onRetry={report.refetch} /> : (
        <>
          <div className="flex flex-col gap-1 text-sm">
            <p className="flex flex-wrap gap-x-4">{Object.entries(LETTERS).map(([status, letter]) => <span key={status}><b>{letter}</b> = {t(`attendance.status.${status}`)}</span>)}</p>
            {grid.holidays.length > 0 && <p className="text-content-muted"><b>{t('attendance.report.holidays')}:</b> {grid.holidays.join(' · ')}</p>}
          </div>
          {grid.sections.map(s => <AttendanceGrid key={s.id} section={s} days={grid.days} />)}
        </>
      )}
    </>
  )
}
