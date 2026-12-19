import { useTranslation } from 'react-i18next'

// D349 YE.4: the lasting SSC/HSC session of a class 9-12 student, and "SSC/HSC examinee" after the switch
export default function SessionTag({ session }) {
  const { t } = useTranslation()
  if (!session?.label) return null
  const exam = session.exam === 'hsc' ? 'hsc' : 'ssc'
  return (
    <span className="inline-flex items-center gap-1 text-xs text-content-muted" data-testid="session-tag">
      {t(`year_end.session_${exam}`, { label: session.label })}
      {session.examinee && <span className="rounded bg-primary-soft px-1.5 text-primary-fg">{t(`year_end.examinee_${exam}`)}</span>}
    </span>
  )
}
