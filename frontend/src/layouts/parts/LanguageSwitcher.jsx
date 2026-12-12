import { useTranslation } from 'react-i18next'
import { Languages } from 'lucide-react'
import { LOCALES } from '../../i18n/locales'
import { useLocale } from '../../ui/I18nProvider'

// below 640px only the icon shows (the select lies over it, invisible), so the 360px top bar keeps room for the logo
// docs/I18N.md section 1: only the enabled languages, each in its own script; hidden when only one is enabled; no page reload
export default function LanguageSwitcher({ className = '', full = false }) {
  const { t } = useTranslation()
  const { locale, setLocale, enabled } = useLocale()
  if (!enabled || enabled.length < 2) return null
  return (
    <label data-testid="language-switcher" className={`${full ? 'inline-flex items-center gap-1 text-sm' : 'relative inline-flex items-center justify-center gap-1 text-sm h-9 w-9 sm:h-auto sm:w-auto rounded-token [border:1px_solid_var(--line)] sm:[border:none]'} ${className}`}>
      <Languages aria-hidden="true" className="h-4 w-4" />
      <span className="sr-only">{t('common.language')}</span>
      <select value={locale} onChange={e => setLocale(e.target.value)} className={full ? 'bg-transparent text-inherit rounded-token h-8 px-1 [border:1px_solid_var(--line)]' : 'absolute inset-0 h-full w-full cursor-pointer opacity-0 sm:static sm:h-8 sm:w-auto sm:opacity-100 sm:cursor-auto bg-transparent text-inherit rounded-token px-1 sm:[border:1px_solid_var(--line)]'}>
        {enabled.map(l => <option key={l} value={l} className="text-content bg-surface">{LOCALES[l]?.label ?? l}</option>)}
      </select>
    </label>
  )
}
