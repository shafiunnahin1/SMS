import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'

// D263 WQR.2: the Super Admin's Bangla QR, read with the signed-in request (it sits on the private disk) and shown as an image
export default function BanglaQrImage({ url, version = 0, className = '' }) {
  const { t } = useTranslation()
  const [src, setSrc] = useState(null)
  const [failed, setFailed] = useState(false)
  useEffect(() => {
    let href = null
    let live = true
    api.get(url, { responseType: 'blob' })
      .then((r) => { if (!live) return; href = URL.createObjectURL(r.data); setSrc(href) })
      .catch(() => { if (live) setFailed(true) })
    return () => { live = false; if (href) URL.revokeObjectURL(href) }
  }, [url, version])
  if (failed) return <p className="text-sm text-content-muted">{t('wallet.qr_unavailable')}</p>
  if (!src) return <div className={`aspect-square w-48 rounded-token bg-surface-muted ${className}`} aria-busy="true" />
  return <img src={src} alt={t('wallet.qr_alt')} className={`w-48 max-w-full rounded-token border border-line bg-surface p-2 ${className}`} data-testid="bangla-qr" />
}
