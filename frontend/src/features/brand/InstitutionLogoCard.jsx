import { useState } from 'react'
import { ImagePlus } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import Card from '../../components/Card'
import { useUiStore } from '../../store/uiStore'
import { useInstitutionStore } from '../../store/institutionStore'

const MAX_BYTES = 1024 * 1024   // UploadLogoRequest: png / jpg / webp, at most 1 MB
import { useInstitutionName } from './institutionName'

// owner (2026-12-10): the institution's own logo (THEMING.md "Brand"), uploaded through the existing POST /admin/theme/logo;
// the menu, login page and public website show it at once, without it the name's first letter shows (BrandLogo)
// `bare`: the website page puts it inside its own section, so it draws a plain tile instead of a card
export default function InstitutionLogoCard({ bare = false }) {
  const { t } = useTranslation()
  const theme = useInstitutionStore(s => s.theme)
  const name = useInstitutionName()
  const [busy, setBusy] = useState(false)
  const toast = (m, type) => useUiStore.getState().addToast(m, type)
  const upload = async (input) => {
    const file = input.files?.[0]
    if (!file) return
    if (file.size > MAX_BYTES || !['image/png', 'image/jpeg', 'image/webp'].includes(file.type)) { toast(t('website.logo_rule'), 'error'); input.value = ''; return }
    const body = new FormData(); body.append('logo', file)
    setBusy(true)
    try {
      const r = await api.post('/admin/theme/logo', body)
      useInstitutionStore.setState(s => ({ theme: { ...(s.theme ?? {}), logo_url: r.data.data.logo_url } }))
      toast(t('website.logo_done'))
    } catch (e) {
      toast(e.response?.data?.errors?.logo?.[0] ?? e.response?.data?.message ?? t('common.error'), 'error')
    } finally { setBusy(false); input.value = '' }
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
          <label data-write="1" className={`inline-flex w-fit cursor-pointer items-center gap-2 rounded-token px-3 h-10 text-sm font-medium bg-primary-soft text-primary-fg focus-within:ring-2 focus-within:ring-primary-fg ${busy ? 'opacity-60' : ''}`}>
            <ImagePlus aria-hidden="true" className="h-4 w-4 shrink-0" />{t(busy ? 'website.uploading' : theme?.logo_url ? 'website.logo_change' : 'website.logo_add')}
            <input type="file" className="sr-only" accept="image/png,image/jpeg,image/webp" disabled={busy} onChange={e => upload(e.target)} data-testid="logo-input" />
          </label>
          <span className="text-xs text-content-muted">{t('website.logo_hint')}</span>
        </div>
      </div>
    </Box>
  )
}
