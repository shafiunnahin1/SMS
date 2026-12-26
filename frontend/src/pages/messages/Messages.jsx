import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import { useInfiniteQuery, useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import DirIcon from '../../components/DirIcon'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Textarea } from '../../components/FormField'
import Bubbles from '../../features/messages/Bubbles'

const MAX = 1000

// D374 (3) MSG.1 /parent/messages and /teacher/messages: a parent and a teacher of their child write to each other. The list and the open
// conversation look again every half minute; a phone shows one of the two at a time.
export default function Messages() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const role = useAuthStore(s => s.user?.role)
  const [params, setParams] = useSearchParams()
  const open = Number(params.get('with')) || null
  const q = useQuery({ queryKey: ['messages', 'people'], queryFn: () => api.get('/messages').then(r => r.data.data), refetchInterval: 30000 })
  if (q.isPending) return <Loader type="page" />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  return (
    <div className="flex flex-col gap-4" data-testid="messages">
      <PageHeader title={t('msgs.title')} />
      <p className="text-sm text-content-muted" data-testid="messages-notice">{t('msgs.notice')}</p>
      {!q.data.length ? <EmptyState title={t(`msgs.nobody_${role === 'teacher' ? 'teacher' : 'parent'}`)} /> : (
        <div className="grid gap-4 lg:grid-cols-3 items-start">
          <Card className={open ? 'hidden lg:block' : ''}>
            <ul className="flex flex-col divide-y divide-line" data-testid="message-people">
              {q.data.map(p => (
                <li key={p.user_id}>
                  <button type="button" onClick={() => setParams({ with: p.user_id })} aria-current={open === p.user_id ? 'true' : undefined} data-person={p.user_id}
                    className={`w-full flex items-center justify-between gap-2 px-2 py-3 text-start hover:bg-surface-muted ${open === p.user_id ? 'bg-primary-soft' : ''}`}>
                    <span className="min-w-0">
                      <span className={`block break-words ${p.unread ? 'font-semibold' : ''}`} dir="auto">{p.name}</span>
                      <span className="block text-xs text-content-muted break-words">{p.can_write ? p.children.join(', ') : t('msgs.old')}{p.last_at ? ` · ${fmtDate(p.last_at, locale)}` : ''}</span>
                    </span>
                    {p.unread > 0 && <span className="shrink-0 rounded-full bg-primary px-2 text-xs text-on-primary" aria-label={t('msgs.unread', { n: p.unread })}>{p.unread}</span>}
                  </button>
                </li>
              ))}
            </ul>
          </Card>
          <div className={`lg:col-span-2 ${open ? '' : 'hidden lg:block'}`}>
            {open ? <Conversation key={open} id={open} back={() => setParams({})} /> : <Card><p className="py-8 text-center text-sm text-content-muted">{t('msgs.pick')}</p></Card>}
          </div>
        </div>
      )}
    </div>
  )
}

function Conversation({ id, back }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const viewOnly = useAuthStore(s => s.user?.portal_pages?.messages) === 'view'
  const [body, setBody] = useState('')
  const [error, setError] = useState(null)
  const [sending, setSending] = useState(false)
  const end = useRef(null)
  const q = useInfiniteQuery({
    queryKey: ['messages', 'with', id], initialPageParam: null, refetchInterval: 30000,
    queryFn: ({ pageParam }) => api.get(`/messages/${id}`, { params: pageParam ? { before: pageParam } : {} }).then(r => r.data.data),
    getNextPageParam: (last) => (last.more ? last.messages[0]?.id : undefined),
  })
  const first = q.data?.pages[0]
  const rows = [...new Map((q.data?.pages ?? []).flatMap(p => p.messages).map(m => [m.id, m])).values()].sort((a, b) => a.id - b.id)
  const newest = rows.at(-1)?.id
  useEffect(() => { if (newest) { end.current?.scrollIntoView?.({ block: 'nearest' }); qc.invalidateQueries({ queryKey: ['messages', 'people'] }) } }, [newest, qc])   // opened = read
  if (q.isPending) return <Card><Loader type="skeleton" rows={4} /></Card>
  if (q.isError && !first) return <Card><ErrorState onRetry={q.refetch} /></Card>
  const send = async (e) => {
    e.preventDefault()
    if (!body.trim() || sending) return
    setSending(true); setError(null)
    try { await api.post('/messages', { to_user_id: id, body: body.trim() }); setBody(''); await qc.invalidateQueries({ queryKey: ['messages', 'with', id] }) }
    catch (err) { setError(err.response?.data?.errors?.body?.[0] ?? err.response?.data?.message ?? t('msgs.not_sent')) } finally { setSending(false) }
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="conversation">
      <div className="flex items-center gap-2">
        <span className="lg:hidden"><Button variant="ghost" onClick={back} aria-label={t('msgs.back')} data-action="back"><DirIcon icon="back" className="h-4 w-4" /></Button></span>
        <div className="min-w-0">
          <h2 className="font-semibold break-words" dir="auto">{first.person.name}</h2>
          {first.person.children.length > 0 && <p className="text-xs text-content-muted break-words">{first.person.children.join(', ')}</p>}
        </div>
      </div>
      {first.opened_by_admin.length > 0 && <p className="rounded-token bg-surface-muted p-2 text-sm" data-testid="opened-by-admin">{t('msgs.opened', { dates: first.opened_by_admin.map(d => fmtDate(d, locale)).join(', ') })}</p>}
      {q.hasNextPage && <div className="text-center"><Button variant="secondary" loading={q.isFetchingNextPage} onClick={() => q.fetchNextPage()} data-action="older">{t('msgs.older')}</Button></div>}
      <div className="max-h-[55vh] overflow-y-auto">
        {rows.length ? <Bubbles rows={rows} /> : <p className="py-6 text-center text-sm text-content-muted">{t('msgs.none')}</p>}
        <div ref={end} />
      </div>
      {!first.can_write ? <p className="text-sm text-content-muted" data-testid="closed">{t('msgs.closed')}</p> : !viewOnly && (
        <form onSubmit={send} className="flex flex-col gap-2" data-testid="message-form">
          <Textarea name="body" rows={3} maxLength={MAX} label={t('msgs.write')} hint={t('msgs.count', { n: body.length, max: MAX })} value={body} onChange={e => setBody(e.target.value)} error={error} />
          <div className="flex justify-end"><Button type="submit" loading={sending} disabled={!body.trim()}>{t('msgs.send')}</Button></div>
        </form>
      )}
    </Card>
  )
}
