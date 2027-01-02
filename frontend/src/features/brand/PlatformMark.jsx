import { useEffect } from 'react'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'

// D262 LOGO.1: the platform's own brand on the central host - the Super Admin's uploaded logo, else the default SN-LMS mark.
// Institutions keep their own logos (BrandLogo); this is used only where no institution is in view.
export const DEFAULT_MARK = '/brand/snlms-mark.svg'

export function usePlatformLogo(enabled = true) {
  const q = useQuery({ queryKey: ['public', 'platform'], queryFn: () => api.get('/public/platform').then(r => r.data.data), enabled, staleTime: 5 * 60 * 1000 })
  return q.data?.logo_url || DEFAULT_MARK
}

// the browser tab icon on the central host follows the platform logo
export function usePlatformFavicon(src, enabled = true) {
  useEffect(() => {
    if (!enabled || !src) return
    let link = document.querySelector("link[rel~='icon']")
    if (!link) { link = document.createElement('link'); link.rel = 'icon'; document.head.appendChild(link) }
    link.href = src
    link.type = src.endsWith('.svg') ? 'image/svg+xml' : 'image/png'
  }, [src, enabled])
}

export default function PlatformMark({ compact = false, size = 'h-9 w-9', className = '', wordClass = 'text-lg font-bold text-primary-fg' }) {
  const src = usePlatformLogo()
  usePlatformFavicon(src)
  return (
    <span className={`inline-flex items-center gap-2 min-w-0 ${className}`} data-testid="platform-mark">
      <img src={src} alt={compact ? 'SN-LMS' : ''} className={`${size} shrink-0 rounded-token object-contain`} />
      {!compact && <span className={wordClass}>SN-LMS</span>}
    </span>
  )
}
