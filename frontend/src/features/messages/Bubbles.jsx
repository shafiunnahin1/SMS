import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtTime } from '../../i18n/format'

/** The messages of one conversation in time order; `own` puts the writer's own at the end side, `who` names the writer */
export default function Bubbles({ rows, who }) {
  const { locale } = useLocale()
  return (
    <ul className="flex flex-col gap-2" data-testid="bubbles">
      {rows.map(m => (
        <li key={m.id} className={`flex flex-col max-w-[85%] ${m.mine ? 'self-end items-end' : 'self-start items-start'}`} data-mine={m.mine ? '1' : '0'}>
          {who && <span className="text-xs font-semibold">{who(m)}</span>}
          <span dir="auto" className={`rounded-token px-3 py-2 text-sm whitespace-pre-line break-words max-w-full ${m.mine ? 'bg-primary-soft' : 'bg-surface-muted'}`}>{m.body}</span>
          <span className="text-xs text-content-muted">{fmtDate(m.at, locale)} · {fmtTime(m.at, locale)}</span>
        </li>
      ))}
    </ul>
  )
}
