import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import Loader from '../../components/Loader'
import DirIcon from '../../components/DirIcon'
import { useLocale } from '../../ui/I18nProvider'
import { digits } from '../../features/cashbook/register'
import { EmptyState, ErrorState } from '../../components/StateViews'
import Lightbox from '../../features/public-site/Lightbox'
import { PublicLayout } from './PublicSite'

// D364 GAL.1: /gallery - the public albums; /gallery?album=ID - one album's photos, opened large in the lightbox
const get = (url) => api.get(url).then(r => r.data.data)
const gone = (q) => q.isError && q.error?.response?.status === 404

function Albums({ onOpen }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const q = useQuery({ queryKey: ['public', 'gallery'], retry: false, queryFn: () => get('/public/gallery') })
  if (q.isPending) return <Loader type="skeleton" rows={4} />
  if (q.isError && !gone(q)) return <ErrorState onRetry={() => q.refetch()} />
  if (!q.data?.albums?.length) return <EmptyState title={t('gallery.none')} />
  return (
    <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3" data-testid="gallery-albums">
      {q.data.albums.map(a => (
        <li key={a.id}>
          <button type="button" onClick={() => onOpen(a.id)} className="flex h-full w-full flex-col overflow-hidden rounded-token bg-surface text-start shadow-card">
            <img src={a.cover_url} alt="" loading="lazy" className="aspect-[4/3] w-full object-cover" />
            <span className="flex flex-col gap-1 p-3">
              <span className="font-semibold" dir="auto">{a.title}</span>
              {a.description && <span className="text-sm text-content-muted" dir="auto">{a.description}</span>}
              <span className="text-sm text-content-muted">{t('gallery.photos', { n: digits(a.count, locale) })}</span>
            </span>
          </button>
        </li>
      ))}
    </ul>
  )
}

function Album({ id, onBack }) {
  const { t } = useTranslation()
  const [at, setAt] = useState(null)
  const q = useQuery({ queryKey: ['public', 'gallery', id], retry: false, queryFn: () => get(`/public/gallery/${id}`) })
  return (
    <>
      <button type="button" onClick={onBack} className="flex items-center gap-1 self-start text-sm text-primary-fg"><DirIcon icon="back" className="h-4 w-4" />{t('gallery.all_albums')}</button>
      {q.isPending ? <Loader type="skeleton" rows={4} /> : q.isError && !gone(q) ? <ErrorState onRetry={() => q.refetch()} />
        : !q.data?.items?.length ? <EmptyState title={t('gallery.none')} /> : (
          <>
            <h2 className="text-lg font-semibold" dir="auto">{q.data.title}</h2>
            {q.data.description && <p className="text-content-muted" dir="auto">{q.data.description}</p>}
            <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4" data-testid="gallery-photos">
              {q.data.items.map((p, n) => (
                <li key={p.id}>
                  <button type="button" onClick={() => setAt(n)} className="block w-full overflow-hidden rounded-token bg-surface text-start shadow-card">
                    <img src={p.thumb_url} alt={p.caption || t('gallery.photo')} loading="lazy" className="aspect-square w-full object-cover" />
                    {p.caption && <span className="block truncate p-2 text-sm" dir="auto">{p.caption}</span>}
                  </button>
                </li>
              ))}
            </ul>
            {at !== null && <Lightbox items={q.data.items} index={at} onIndex={setAt} onClose={() => setAt(null)} />}
          </>
        )}
    </>
  )
}

export default function PublicGallery() {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const id = Number(params.get('album')) || null
  return (
    <PublicLayout>
      <h1 className="text-2xl font-semibold">{t('gallery.title')}</h1>
      {id ? <Album key={id} id={id} onBack={() => setParams({})} /> : <Albums onOpen={(a) => setParams({ album: String(a) })} />}
    </PublicLayout>
  )
}
