import { useTranslation } from 'react-i18next'
import { nameIn } from '../../features/brand/institutionName'
import PlatformMark from '../../features/brand/PlatformMark'

// Layout Contract: the institution's logo + name; without a logo, its initial on bg-primary.
// D262: with no institution (the central host: Super Admin, central login) the platform's own logo shows instead
export default function BrandLogo({ institution, theme, compact = false }) {
  const { i18n } = useTranslation()
  if (!institution) return <PlatformMark compact={compact} wordClass="font-semibold truncate" />
  const name = nameIn(institution, i18n.language)
  return (
    <div className="flex items-center gap-2 min-w-0">
      {theme?.logo_url
        ? <img src={theme.logo_url} alt="" className="h-9 w-9 rounded-token object-contain" />
        : <span aria-hidden="true" className="h-9 w-9 shrink-0 rounded-token bg-primary text-on-primary inline-flex items-center justify-center font-semibold">{name.slice(0, 1)}</span>}
      {!compact && <span dir="auto" className="font-semibold truncate">{name}</span>}
    </div>
  )
}
