import { useTranslation } from 'react-i18next'
import { useInfiniteQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import api from '../../api/axios'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { useNotificationsUrl } from '../../features/notifications/useNotificationsUrl'
import { useInstitutionStore } from '../../store/institutionStore'
import PushChoice from '../../features/push/PushChoice'

// D365 BELL.2 /notifications: every bell message of the signed-in person, older ones too; a row opens its page and is marked read
export default function Notifications() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const url = useNotificationsUrl()
  const central = useInstitutionStore(s => s.isCentral)
  const q = useInfiniteQuery({
    queryKey: ['notifications', 'all'], initialPageParam: 1,
    queryFn: ({ pageParam }) => api.get(url, { params: { per_page: 20, page: pageParam } }).then(r => r.data),
    getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  })
  // a message that came in meanwhile shifts the pages, so a row can come twice
  const rows = [...new Map((q.data?.pages ?? []).flatMap(p => p.data).map(n => [n.id, n])).values()]
  const unread = q.data?.pages[0]?.meta?.unread ?? 0
  const readAll = async () => { await api.patch(`${url}/read-all`).catch(() => {}); qc.invalidateQueries({ queryKey: ['notifications'] }) }
  return (
    <div>
      <PageHeader title={t('notifications.heading')} actions={unread > 0 && <Button variant="secondary" onClick={readAll}>{t('notifications.read_all')}</Button>} />
      {!central && <PushChoice />}
      {q.isPending && <Loader />}
      {q.isError && !rows.length && <ErrorState onRetry={() => q.refetch()} />}
      {q.isSuccess && !rows.length && <EmptyState title={t('notifications.empty')} />}
      {rows.length > 0 && (
        <Card>
          <ul className="flex flex-col divide-y divide-line" data-testid="notification-list">
            {rows.map(n => (
              <li key={n.id}>
                <Link to={`/notifications/open/${n.id}`} className={`block px-2 py-3 hover:bg-surface-muted ${n.read_at ? '' : 'bg-primary-soft'}`}>
                  <span className={`block break-words ${n.read_at ? '' : 'font-semibold'}`} dir="auto">{n.data?.title}</span>
                  <span className="block text-sm whitespace-pre-line break-words" dir="auto">{n.data?.body}</span>
                  <span className="block text-xs text-content-muted">{n.created_at && fmtDate(n.created_at, locale)}{n.read_at ? '' : ` · ${t('notices.unread')}`}</span>
                </Link>
              </li>
            ))}
          </ul>
          {q.hasNextPage && <div className="pt-3 text-center"><Button variant="secondary" loading={q.isFetchingNextPage} onClick={() => q.fetchNextPage()}>{t('notifications.older')}</Button></div>}
        </Card>
      )}
    </div>
  )
}
