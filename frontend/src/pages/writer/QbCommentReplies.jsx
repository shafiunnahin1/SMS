import { useState } from 'react'
import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { useInfiniteQuery, useQueryClient } from '@tanstack/react-query'
import { Reply, Trash2 } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtTime } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import Tabs from '../../ui/variants/Tabs'
import MathText from '../../features/qb/MathText'
import { useWriterName, Write } from '../../features/qb/MyComments'

/** D389 QBL.4 /writer/comments: the comments on questions, answered as the question bank team. A content writer gets those on the own questions. */
export default function QbCommentReplies() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const writer = useWriterName()
  const client = useQueryClient()
  const [tab, setTab] = useState('waiting')
  const [answering, setAnswering] = useState(null)
  const [asking, setAsking] = useState(null)                 // the own answer whose delete was pressed once
  const [busy, setBusy] = useState(false)
  const list = useInfiniteQuery({ queryKey: ['qb-comment-replies', tab], queryFn: ({ pageParam }) => api.get('/writer/comments', { params: { waiting: tab === 'waiting' ? 1 : 0, page: pageParam } }).then(r => r.data),
    initialPageParam: 1, getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined) })
  const send = async (fn, done) => {
    setBusy(true)
    try {
      await fn()
      setAnswering(null)
      useUiStore.getState().addToast(done)
      await client.invalidateQueries({ queryKey: ['qb-comment-replies'] })
      return true
    } catch (e) {
      const d = e.response?.data
      useUiStore.getState().addToast(Object.values(d?.errors ?? {})[0]?.[0] ?? d?.message ?? t('common.error'), 'error')
      return false
    } finally { setBusy(false); setAsking(null) }
  }
  const drop = (c) => (asking === c.id ? send(() => api.delete(`/writer/comments/${c.id}`), t('qbcm.deleted')) : setAsking(c.id))
  const waiting = list.data?.pages[0].meta.waiting
  const rows = list.data?.pages.flatMap(p => p.data) ?? []
  const one = (c) => (
    <div className="flex min-w-0 flex-col gap-1" data-comment={c.id}>
      {c.removed ? <p className="text-sm italic text-content-muted">{t('qbcm.removed')}</p> : <>
        <p className="text-xs text-content-muted"><span className="font-semibold text-content" dir="auto">{writer(c)}</span> · <Ltr>{fmtDate(c.created_at, locale)}, {fmtTime(c.created_at, locale)}</Ltr></p>
        <p className="whitespace-pre-wrap break-words text-sm" dir="auto">{c.body}</p>
        {c.role !== 'platform' && <div><Button write variant="ghost" className="!px-2" onClick={() => setAnswering(answering === c.id ? null : c.id)} aria-expanded={answering === c.id} data-action="reply"><Reply aria-hidden="true" className="h-4 w-4" />{t('qbcm.reply')}</Button></div>}
        {c.mine && <div><Button variant="ghost" className="!px-2" onClick={() => drop(c)} disabled={busy} data-action="delete-comment"><Trash2 aria-hidden="true" className="h-4 w-4" />{asking === c.id ? t('qbcm.sure_delete') : t('common.delete')}</Button></div>}
        {answering === c.id && <Write label={t('qbcm.team_reply')} hint={t('qbcm.team_rules')} onSend={(body) => send(() => api.post(`/writer/comments/${c.id}/reply`, { body }), t('qbcm.answered'))} onCancel={() => setAnswering(null)} busy={busy} />}
      </>}
    </div>
  )
  return (
    <div className="flex flex-col gap-4" data-testid="qb-comment-replies">
      <PageHeader title={t('qbcm.team_page')}
        tabs={<Tabs label={t('qbcm.team_page')} value={tab} onChange={(k) => { setAnswering(null); setTab(k) }} items={[{ key: 'waiting', label: t('qbcm.waiting') + (waiting ? ` (${waiting})` : '') }, { key: 'all', label: t('qbcm.all') }]} />} />
      {list.isPending ? <Loader type="skeleton" rows={4} /> : list.isError ? <ErrorState onRetry={list.refetch} />
        : rows.length === 0 ? <EmptyState title={t(tab === 'waiting' ? 'qbcm.waiting_none' : 'qbcm.none')} /> : rows.map(c => (
          <Card key={c.id} className="flex flex-col gap-3" data-thread={c.id}>
            {c.question && <div className="flex flex-wrap items-start justify-between gap-2 text-sm text-content-muted">
              <div className="line-clamp-2 min-w-0 flex-1 basis-60">{t('qbcm.question')}: <MathText text={c.question.question_text} /></div>
              <Link to={`/writer/questions/${c.question.id}`} className="text-primary-fg underline" data-action="open-question">{t('qbcm.open_question')}</Link>
            </div>}
            {one(c)}
            {c.replies.length > 0 && <ul className="flex flex-col gap-3 ps-6">{c.replies.map(r => <li key={r.id}>{one(r)}</li>)}</ul>}
          </Card>
        ))}
      {list.hasNextPage && <Button variant="secondary" className="self-center" onClick={() => list.fetchNextPage()} loading={list.isFetchingNextPage} data-action="more-comments">{t('qbcm.more')}</Button>}
    </div>
  )
}
