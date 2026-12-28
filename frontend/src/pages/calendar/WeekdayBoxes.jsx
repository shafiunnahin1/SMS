// ISO weekday 1 = Monday; 2024-01-01 was one
export const dayName = (n, locale) => new Intl.DateTimeFormat(locale === 'bn' ? 'bn-BD' : locale, { weekday: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2024, 0, n)))
export const WEEK = [6, 7, 1, 2, 3, 4, 5]   // from Saturday, as schools here count it

export default function WeekdayBoxes({ legend, hint, days, onChange, locale, error }) {
  const flip = (n) => onChange(days.includes(n) ? days.filter(x => x !== n) : [...days, n].sort())
  return (
    <fieldset className="flex flex-col gap-1" data-write="1">
      <legend className="text-sm font-medium">{legend}</legend>
      <div className="flex flex-wrap gap-x-4 gap-y-2">{WEEK.map(n => (
        <label key={n} className="flex items-center gap-2 text-sm"><input type="checkbox" className="h-4 w-4 accent-[var(--color-primary)]" checked={days.includes(n)} onChange={() => flip(n)} />{dayName(n, locale)}</label>))}</div>
      <p className="text-xs text-content-muted">{hint}</p>
      {error && <p className="text-xs" role="alert">{error}</p>}
    </fieldset>
  )
}
