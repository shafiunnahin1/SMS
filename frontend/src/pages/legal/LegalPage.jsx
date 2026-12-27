import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useLocale } from '../../ui/I18nProvider'
import { useInstitutionStore } from '../../store/institutionStore'
import api from '../../api/axios'
import { fmtDate } from '../../i18n/format'
import LegalText from '../../features/legal/LegalText'
import { legalValues, platformText } from '../../features/legal/legalSource'
import { parseLegal } from '../../features/legal/renderLegal'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import LanguageSwitcher from '../../layouts/parts/LanguageSwitcher'

// Step 8.1 (D27, D379 LGL.1): /privacy and /terms on every host, no login. The institution's own published text comes first; until it is
// published, and on the platform's host, the platform's file public/legal/{doc}.{locale}.md shows with its "draft" note.
export default function LegalPage({ doc }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const institution = useInstitutionStore(s => s.institution)
  const q = useQuery({
    queryKey: ['legal', doc, locale, institution?.id ?? null],
    queryFn: async () => {
      const own = institution ? (await api.get(`/public/legal/${doc}`, { params: { locale } })).data.data : null
      return own ?? { text: await platformText(doc, locale) }
    },
  })
  const values = legalValues(institution, locale)
  const name = values.institution_name
  const parsed = q.data ? parseLegal(q.data.text, values) : null
  return (
    <div className="min-h-screen bg-surface-muted text-content">
      <div className="max-w-3xl mx-auto p-4 sm:p-8 flex flex-col gap-4">
        <div className="flex items-center justify-between gap-2">
          <Link to="/" className="text-sm text-primary-fg underline">{name}</Link>
          <LanguageSwitcher />
        </div>
        <article className="bg-surface rounded-token p-4 sm:p-8 [border:1px_solid_var(--line)] flex flex-col gap-3" data-testid={`legal-${doc}`}>
          {q.isPending ? <Loader type="skeleton" rows={8} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : <>
            {parsed.draft && <p className="text-sm rounded-token p-3 bg-amber-100 text-amber-800" role="note" data-testid="legal-draft">{t('legal.draft')}</p>}
            <LegalText blocks={parsed.blocks} />
            {q.data.published_at && <p className="text-sm text-content-muted" data-testid="legal-date">{t('legal.updated', { date: fmtDate(q.data.published_at, locale) })}</p>}
          </>}
        </article>
        <nav className="flex gap-4 text-sm"><Link to="/privacy" className="underline">{t('legal.privacy')}</Link><Link to="/terms" className="underline">{t('legal.terms')}</Link></nav>
      </div>
    </div>
  )
}
