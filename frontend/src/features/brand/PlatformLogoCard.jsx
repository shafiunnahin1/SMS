import FileUpload from '../../components/FileUpload'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { DEFAULT_MARK, usePlatformLogo } from './PlatformMark'

// D262 LOGO.1: the Super Admin uploads the platform logo (PNG/JPG/WebP, max 1 MB); "default" brings back the SN-LMS mark
export default function PlatformLogoCard() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const src = usePlatformLogo()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const done = () => { qc.invalidateQueries({ queryKey: ['public', 'platform'] }); qc.invalidateQueries({ queryKey: ['super', 'landing'] }); useUiStore.getState().addToast(t('common.saved')) }
  const upload = async ([file], config) => {
    setBusy(true); setError(null)
    const fd = new FormData(); fd.append('logo', file)
    try { await api.post('/super/settings/logo', fd, config); done(); return true } catch (e) { setError(e.response?.data?.errors?.logo?.[0] ?? t('common.error')); return false } finally { setBusy(false) }
  }
  const reset = async () => {
    setBusy(true); setError(null)
    try { await api.delete('/super/settings/logo'); done() } catch { setError(t('common.error')) } finally { setBusy(false) }
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="platform-logo-card">
      <h2 className="font-semibold">{t('plogo.title')}</h2>
      <p className="text-sm text-content-muted">{t('plogo.hint')}</p>
      <div className="flex flex-wrap items-center gap-4">
        <img src={src} alt={t('plogo.preview')} className="h-20 w-20 rounded-token object-contain bg-surface-muted p-1" />
        <div className="min-w-0 flex-1 basis-60"><FileUpload accept="image/png,image/jpeg,image/webp" maxSize={1} label={t('plogo.choose')} name="logo" onUpload={upload} inputProps={{ 'data-testid': 'platform-logo-input' }} /></div>
        {src !== DEFAULT_MARK && <Button variant="secondary" onClick={reset} disabled={busy}>{t('plogo.reset')}</Button>}
      </div>
      {error && <p className="text-sm text-danger" role="alert">{error}</p>}
    </Card>
  )
}
