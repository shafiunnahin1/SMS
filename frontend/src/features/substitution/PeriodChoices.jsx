import { useTranslation } from 'react-i18next'
import { Select } from '../../components/FormField'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import { dayName } from '../../pages/calendar/WeekdayBoxes'
import Ltr from '../../components/bidi/Ltr'

// D366 LCR.4: an approver's choice for each period, day by day: a free teacher or an explicit gap, and under it what will happen.
// `periods`: { key, occurrence_date, source_start_time, source_end_time, subject, batch, over, current, status, free (a query) }.
export default function PeriodChoices({ periods, chosen, onPick }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const says = (p, v) => (!v ? (p.current ? 'removed' : 'gap') : v !== String(p.current?.id) ? 'new' : p.status === 'confirmed' ? 'agreed' : p.status === 'offered' ? 'waiting' : 'new')
  return [...new Set(periods.map(p => p.occurrence_date))].sort().map(d => (
    <section key={d}>
      <h4 className="text-sm font-medium">{dayName(new Date(`${d}T00:00:00Z`).getUTCDay() || 7, locale)}, {fmtDate(d, locale)}</h4>
      <ul className="flex flex-col divide-y divide-line">{periods.filter(p => p.occurrence_date === d).map(p => {
        const free = p.free?.data ?? []
        // who was asked stays on the list even when no longer free: the server then leaves a gap and says why
        const people = p.current && !free.some(c => c.id === p.current.id) ? [p.current, ...free] : free
        return (
          <li key={p.key} className="grid items-center gap-2 py-2 sm:grid-cols-2" data-testid="period-choice">
            <p className="text-sm"><Ltr>{p.source_start_time}–{p.source_end_time}</Ltr> · <span dir="auto">{p.subject}</span>{p.batch && <> · <span dir="auto">{p.batch}</span></>}</p>
            {p.over ? <p className="text-sm text-content-muted">{t('substitution.plan.over')}</p> : <div>
              <Select label={t('substitution.pick')} value={chosen(p)} onChange={e => onPick(p, e.target.value)}
                options={[{ value: '', label: t('substitution.leave_gap') }, ...people.map(c => ({ value: String(c.id), label: c.name }))]} />
              <p className="mt-1 text-xs text-content-muted">{p.free?.isLoading ? '…' : p.free?.isSuccess && !people.length ? t('substitution.nobody_free') : t(`substitution.choice.${says(p, chosen(p))}`)}</p>
            </div>}
          </li>
        )
      })}</ul>
    </section>
  ))
}
