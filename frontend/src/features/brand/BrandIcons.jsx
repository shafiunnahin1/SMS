import FileUpload from '../../components/FileUpload'
import { ImagePlus } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useInstitutionStore } from '../../store/institutionStore'

// D364 LOGO.2: the square icon (phone home screen, web app) and the browser tab icon, beside the header logo; while one is empty the
// header logo is shown in its place. The server checks the size in pixels and makes the smaller pictures.
const KINDS = {
  icon: { mb: 2, rule: 'website.icon_rule', own: s => s.settings?.public_site?.icon_urls?.['192'], cls: 'h-16 w-16' },
  favicon: { mb: 1, rule: 'website.logo_rule', own: s => s.theme?.favicon_url, cls: 'h-8 w-8' },
}

function Tile({ kind }) {
  const { t } = useTranslation()
  const { mb, rule, own, cls } = KINDS[kind]
  const theme = useInstitutionStore(s => s.theme)
  const toast = (m, type) => useUiStore.getState().addToast(m, type)
  const mine = useInstitutionStore(own)
  const shown = mine || theme?.logo_url
  const upload = async ([file], config) => {
    const body = new FormData(); body.append(kind, file)
    try {
      const r = await api.post(`/admin/settings/website/${kind}`, body, config)
      useInstitutionStore.setState(s => (kind === 'icon'
        ? { settings: { ...s.settings, public_site: { ...s.settings?.public_site, ...r.data.data } } }
        : { theme: { ...(s.theme ?? {}), ...r.data.data } }))
      toast(t('website.logo_done'))
      return true
    } catch (e) {
      toast(e.response?.data?.errors?.[kind]?.[0] ?? e.response?.data?.message ?? t('common.error'), 'error')
      return false
    }
  }
  return (
    <div className="flex flex-col gap-3 rounded-token p-3 [border:1px_solid_var(--line)]" data-testid={`brand-${kind}`}>
      <h3 className="text-sm font-medium">{t(`website.${kind}_title`)}</h3>
      <div className="flex flex-wrap items-center gap-4">
        <span className="inline-flex h-16 w-16 items-center justify-center rounded-token bg-surface-muted">
          {shown ? <img src={shown} alt={t(`website.${kind}_title`)} className={`${cls} object-contain ${mine ? '' : 'opacity-50'}`} data-testid={`brand-${kind}-img`} /> : <ImagePlus aria-hidden="true" className="h-6 w-6 text-content-muted" />}
        </span>
        <div className="flex min-w-0 flex-1 flex-col gap-1">
          <FileUpload accept="image/png,image/jpeg,image/webp" maxSize={mb} area={t(`website.${kind}_title`)} label={t(mine ? 'website.icon_change' : 'website.icon_add')} hint={t(`website.${kind}_hint`)}
            onUpload={upload} onWrong={() => toast(t(rule), 'error')} inputProps={{ 'data-testid': `${kind}-input` }} />
          {!mine && theme?.logo_url && <span className="text-xs">{t('website.brand_fallback')}</span>}
        </div>
      </div>
    </div>
  )
}

export default function BrandIcons() {
  return <><Tile kind="icon" /><Tile kind="favicon" /></>
}
