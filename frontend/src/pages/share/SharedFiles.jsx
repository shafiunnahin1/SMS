import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { useNavigate, useOutletContext } from 'react-router-dom'
import Button from '../../components/Button'
import Card from '../../components/Card'
import Loader from '../../components/Loader'
import PageHeader from '../../components/PageHeader'
import { EmptyState } from '../../components/StateViews'
import { placesFor } from '../../features/share/places'
import { forgetShared, sharedFiles } from '../../features/share/sharedFiles'
import { hold } from '../../features/upload/dropArea'
import { useAuthStore } from '../../store/authStore'
import { useInstitutionStore } from '../../store/institutionStore'

// D394 (4) UPL.4: "where should the file go?" for a file shared from another app. Only the pages of this person's own menu that take such a file.
export default function SharedFiles() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const qc = useQueryClient()
  const user = useAuthStore(s => s.user)
  const { nav } = useOutletContext()
  const self = useInstitutionStore(s => s.institution?.institution_type) === 'teachers'
  const q = useQuery({ queryKey: ['shared-files', user?.id], queryFn: () => sharedFiles(user), staleTime: 0, gcTime: 0, retry: false, enabled: Boolean(user) })
  if (q.isPending || !user) return <><PageHeader title={t('share.title')} /><Loader type="skeleton" rows={3} /></>
  const files = q.data?.files
  if (!files) return <><PageHeader title={t('share.title')} /><EmptyState title={t('share.nothing')} description={t('share.nothing_hint')} /></>
  const places = placesFor(user.role, nav, files, self)
  const go = (p) => { hold(files, p.field, forgetShared); navigate(p.path, { replace: true }) }
  const away = async () => { await forgetShared(); qc.setQueryData(['shared-files', user?.id], null) }
  return (
    <div className="flex flex-col gap-4" data-testid="shared-files">
      <PageHeader title={t('share.title')} subtitle={t('share.about')} />
      <Card className="flex flex-col gap-2">
        <ul className="flex flex-col gap-1 text-sm">{files.map((f, n) => <li key={n} className="break-all font-medium" dir="auto">{f.name}</li>)}</ul>
        {q.data.left > 0 && <p role="alert" className="text-sm text-danger">{t('share.left', { n: q.data.left })}</p>}
        <div><Button variant="ghost" onClick={away} data-action="throw-away">{t('share.throw')}</Button></div>
      </Card>
      {places.length === 0 ? <EmptyState title={t(files.length > 1 ? 'share.no_place_many' : 'share.no_place')} /> : (
        <div className="grid gap-3 sm:grid-cols-2">
          {places.map(p => (
            <button key={p.key} type="button" onClick={() => go(p)} data-place={p.key} className="flex min-h-14 flex-col items-start justify-center rounded-token bg-surface p-3 text-start [border:1px_solid_var(--line)] hover:bg-primary-soft focus-visible:ring-2 focus-visible:ring-primary-fg">
              <span className="font-medium">{t(`share.to.${p.key}`)}</span>
              <span className="text-xs text-content-muted">{p.steps ? t(`share.step.${p.key}`) : p.label}</span>
            </button>
          ))}
        </div>
      )}
    </div>
  )
}
