import FileUpload from '../../components/FileUpload'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import Card from '../../components/Card'
import { useUiStore } from '../../store/uiStore'
import { useInstitutionStore } from '../../store/institutionStore'

import { useInstitutionName } from './institutionName'

// owner (2026-12-10): the institution's own logo (THEMING.md "Brand"), uploaded through the existing POST /admin/theme/logo;
// the menu, login page and public website show it at once, without it the name's first letter shows (BrandLogo)
// `bare`: the website page puts it inside its own section, so it draws a plain tile instead of a card
export default function InstitutionLogoCard({ bare = false }) {
  const { t } = useTranslation()
  const theme = useInstitutionStore(s => s.theme)
  const name = useInstitutionName()
  const toast = (m, type) => useUiStore.getState().addToast(m, type)
  const upload = async ([file], config) => {
    const body = new FormData(); body.append('logo', file)
    try {
      const r = await api.post('/admin/theme/logo', body, config)
      useInstitutionStore.setState(s => ({ theme: { ...(s.theme ?? {}), logo_url: r.data.data.logo_url } }))
      toast(t('website.logo_done'))
      return true
    } catch (e) {
      toast(e.response?.data?.errors?.logo?.[0] ?? e.response?.data?.message ?? t('common.error'), 'error')
      return false
    }
  }
  const Box = bare ? 'div' : Card
  return (
    <Box className={bare ? 'flex flex-col gap-3 rounded-token p-3 [border:1px_solid_var(--line)]' : 'flex flex-col gap-3'} data-testid="institution-logo">
      <h2 className={bare ? 'text-sm font-medium' : 'font-semibold'}>{t('website.logo_title')}</h2>
      <div className="flex flex-wrap items-center gap-4">
        {theme?.logo_url
          ? <img src={theme.logo_url} alt={t('website.logo_title')} className="h-16 w-16 rounded-token object-contain border border-border" data-testid="institution-logo-img" />
          : <span aria-hidden="true" className="h-16 w-16 rounded-token bg-primary text-on-primary inline-flex items-center justify-center text-2xl font-semibold">{name.slice(0, 1)}</span>}
        <div className="flex min-w-0 flex-1 flex-col gap-1">
          {/* UploadLogoRequest: png / jpg / webp, at most 1 MB */}
          <FileUpload accept="image/png,image/jpeg,image/webp" maxSize={1} area={t('website.logo_title')} label={t(theme?.logo_url ? 'website.logo_change' : 'website.logo_add')} hint={t('website.logo_hint')}
            onUpload={upload} onWrong={() => toast(t('website.logo_rule'), 'error')} inputProps={{ 'data-testid': 'logo-input' }} />
        </div>
      </div>
    </Box>
  )
}
