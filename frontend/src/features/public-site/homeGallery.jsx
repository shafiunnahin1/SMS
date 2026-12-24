import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'

// D368 GAL.2: what the gallery section of a public home page shows: the newest photos of the institution's public albums, or, only
// while there are none, five default drawings (no people, no names) marked as samples. Nothing while loading or when the request fails.
const DRAWINGS = ['school', 'classroom', 'library', 'science', 'field']

export function useHomeGallery() {
  const { t } = useTranslation()
  const q = useQuery({ queryKey: ['public', 'gallery'], retry: false, queryFn: () => api.get('/public/gallery').then(r => r.data.data) })
  const latest = q.data?.latest ?? []
  if (latest.length > 0) return { latest, items: latest.map(p => ({ key: `g${p.id}`, url: p.url, title: p.caption || t('gallery.photo'), caption: p.caption })) }
  return { latest, items: q.isSuccess ? DRAWINGS.map(k => ({ key: k, url: `/default-gallery/${k}.svg`, title: t(`gallery.drawings.${k}`), sample: true })) : [] }
}

export function SampleTag() {
  const { t } = useTranslation()
  return <span className="absolute bottom-3 start-3 rounded-full bg-surface px-3 py-1 text-xs text-content" data-testid="sample-picture">{t('gallery.sample')}</span>
}
