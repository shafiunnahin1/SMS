import { useTranslation } from 'react-i18next'
import { useLocale } from '../../ui/I18nProvider'
import { fmtNumber } from '../../i18n/format'
import Card from '../../components/Card'

export const LETTERS = { present: 'P', absent: 'A', late: 'Lt', leave: 'Lv' }   // D403: the same in every language
const LOOK = { P: '', A: 'font-bold text-red-600', Lt: 'font-semibold text-primary-fg', Lv: 'text-content-muted' }
const EDGE = '[border:1px_solid_var(--line)]'

// D403 ATS.2: the month of one section as on the printed sheet: every day, a holiday grey, an untaken day empty, then each student's totals.
// The name stays in sight while the days scroll. data-noprint: the report has its own paper, so the page's print bar stays away.
export default function AttendanceGrid({ section, days }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const n = (v) => fmtNumber(v, locale)
  const weekday = (iso) => new Intl.DateTimeFormat(locale, { weekday: 'narrow', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, iso)))   // 1 January 2024 is a Monday
  return (
    <Card className="flex flex-col gap-2" data-testid="attendance-report" data-noprint>
      <div className="flex flex-wrap items-baseline gap-x-4 gap-y-1 text-sm">
        <h2 className="text-base font-semibold" dir="auto">{section.title}</h2>
        {section.teacher && <span>{t('attendance.report.teacher', { name: section.teacher })}</span>}
        <span className="text-content-muted">{t('attendance.report.students', { count: n(section.count) })}</span>
        <span className="text-content-muted">{t('attendance.report.taken', { count: n(section.taken) })}</span>
      </div>
      {!section.rows.length ? <p className="text-sm text-content-muted">{t('attendance.report.empty')}</p> : (
        <div className="overflow-x-auto" tabIndex={0} role="region" aria-label={section.title}>
          <table className="w-full border-collapse text-center text-xs">
            <thead className="bg-surface-muted">
              <tr>
                <th scope="col" className={`${EDGE} px-1 py-1`}>{t('attendance.report.roll')}</th>
                <th scope="col" className={`${EDGE} sticky start-0 z-10 min-w-28 bg-surface-muted px-2 py-1 text-start`}>{t('students.name')}</th>
                {days.map(d => (
                  <th key={d.day} scope="col" title={d.off ?? undefined} className={`${EDGE} min-w-5 px-0 py-1 ${d.off ? 'text-content-muted' : ''}`}>
                    <span className="block text-[0.625rem] font-normal">{weekday(d.weekday)}</span>{n(d.day)}
                  </th>
                ))}
                {Object.entries(LETTERS).map(([status, letter]) => <th key={status} scope="col" title={t(`attendance.status.${status}`)} className={`${EDGE} min-w-6 px-0.5 py-1`}>{letter}</th>)}
                <th scope="col" title={t('attendance.report.percentage')} className={`${EDGE} min-w-11 px-0.5 py-1`}>%</th>
              </tr>
            </thead>
            <tbody>
              {section.rows.map(r => (
                <tr key={r.student_id}>
                  <td className={`${EDGE} px-1 py-1.5`}>{r.roll == null ? '' : n(r.roll)}</td>
                  <th scope="row" dir="auto" className={`${EDGE} sticky start-0 z-10 bg-surface px-2 py-1.5 text-start font-normal`}>{r.name}</th>
                  {days.map(d => <td key={d.day} className={`${EDGE} py-1.5 ${d.off ? 'bg-[var(--line)]' : ''} ${LOOK[r.marks[d.day]] ?? ''}`}>{r.marks[d.day] ?? ''}</td>)}
                  {Object.keys(LETTERS).map(status => <td key={status} className={`${EDGE} bg-surface-muted px-0.5 py-1.5`}>{n(r[status])}</td>)}
                  <td className={`${EDGE} bg-surface-muted px-0.5 py-1.5 font-semibold`}>{r.total_days ? `${n(r.percentage)}%` : '—'}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </Card>
  )
}
