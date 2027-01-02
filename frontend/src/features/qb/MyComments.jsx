import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import { useInfiniteQuery, useQueryClient } from '@tanstack/react-query'
import { Flag, MessageCircle, Reply, Trash2 } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtTime } from '../../i18n/format'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { Textarea } from '../../components/FormField'
import { EmptyState, ErrorState } from '../../components/StateViews'
import Modal from '../../ui/variants/Modal'

const MAX = 1000

/** D387 (3) QBL.3: who wrote it - the name only when the server sends one (same institution), else the role and a student's class */
export function useWriterName() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  return (c) => {
    const cls = c.class && ((locale === 'bn' ? c.class.name_bn : c.class.name_en) || c.class.name_en)
    return [c.mine ? t('qbcm.me') : c.name, t(`qbcm.role.${c.role}`), cls].filter(Boolean).join(' · ')
  }
}

export function Write({ label, hint, onSend, onCancel, busy }) {
  const { t } = useTranslation()
  const [body, setBody] = useState('')
  const send = async (e) => { e.preventDefault(); if (await onSend(body)) setBody('') }
  return (
    <form onSubmit={send} className="flex flex-col gap-2">
      <Textarea label={label} name="body" rows={2} maxLength={MAX} value={body} onChange={e => setBody(e.target.value)} hint={hint ?? t('qbcm.rules')} />
      <div className="flex justify-end gap-2">
        {onCancel && <Button variant="ghost" onClick={onCancel}>{t('common.cancel')}</Button>}
        <Button type="submit" loading={busy} disabled={!body.trim()} data-action="send-comment">{t('qbcm.send')}</Button>
      </div>
    </form>
  )
}

/** the comments of one question; `base` is the caller's own part of the API (/student/qb or /question-bank) */
function Thread({ q, base }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const writer = useWriterName()
  const client = useQueryClient()
  const [answering, setAnswering] = useState(null)           // the comment a reply is being written to
  const [asking, setAsking] = useState(null)                 // {id, what: 'delete' | 'report'}: the second press
  const [busy, setBusy] = useState(false)
  const key = ['qb-comments', base, q.id]
  const list = useInfiniteQuery({ queryKey: key, queryFn: ({ pageParam }) => api.get(`${base}/questions/${q.id}/comments`, { params: { page: pageParam } }).then(r => r.data),
    initialPageParam: 1, getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined) })
  const send = async (fn, done) => {
    setBusy(true)
    try {
      await fn()
      await client.invalidateQueries({ queryKey: key })
      if (done) useUiStore.getState().addToast(done)
      return true
    } catch (e) {
      const d = e.response?.data
      useUiStore.getState().addToast(Object.values(d?.errors ?? {})[0]?.[0] ?? d?.message ?? t('common.error'), 'error')
      return false
    } finally { setBusy(false); setAsking(null) }
  }
  const write = (parent) => async (body) => {
    const ok = await send(() => api.post(`${base}/questions/${q.id}/comments`, parent ? { body, parent_id: parent } : { body }))
    if (ok && parent) setAnswering(null)
    return ok
  }
  const act = (c, what) => (asking?.id === c.id && asking.what === what
    ? send(() => (what === 'delete' ? api.delete(`${base}/comments/${c.id}`) : api.post(`${base}/comments/${c.id}/report`)), t(what === 'delete' ? 'qbcm.deleted' : 'qbcm.reported'))
    : setAsking({ id: c.id, what }))
  const one = (c) => (
    <div className="flex min-w-0 flex-col gap-1" data-comment={c.id}>
      {c.removed ? <p className="text-sm italic text-content-muted">{t('qbcm.removed')}</p> : <>
        <p className="text-xs text-content-muted"><span className="font-semibold text-content" dir="auto">{writer(c)}</span> · <Ltr>{fmtDate(c.created_at, locale)}, {fmtTime(c.created_at, locale)}</Ltr></p>
        <p className="whitespace-pre-wrap break-words text-sm" dir="auto">{c.body}</p>
        {c.hidden && <p className="text-xs text-content-muted" role="note">{t('qbcm.hidden')}</p>}
        <div className="flex flex-wrap gap-1">
          {!c.hidden && <Button variant="ghost" className="!px-2" onClick={() => setAnswering(answering === c.id ? null : c.id)} aria-expanded={answering === c.id} data-action="reply"><Reply aria-hidden="true" className="h-4 w-4" />{t('qbcm.reply')}</Button>}
          {c.mine ? <Button variant="ghost" className="!px-2" onClick={() => act(c, 'delete')} disabled={busy} data-action="delete-comment"><Trash2 aria-hidden="true" className="h-4 w-4" />{asking?.id === c.id ? t('qbcm.sure_delete') : t('common.delete')}</Button>
            : c.reported ? <span className="flex h-10 items-center px-2 text-xs text-content-muted">{t('qbcm.reported')}</span>
            : <Button variant="ghost" className="!px-2" onClick={() => act(c, 'report')} disabled={busy} data-action="report-comment"><Flag aria-hidden="true" className="h-4 w-4" />{asking?.id === c.id ? t('qbcm.sure_report') : t('qbcm.report')}</Button>}
        </div>
      </>}
    </div>
  )
  if (list.isPending) return <Loader />
  if (list.isError) return list.error.response?.data?.message ? <EmptyState title={list.error.response.data.message} /> : <ErrorState onRetry={list.refetch} />
  const rows = list.data.pages.flatMap(p => p.data)
  return (
    <div className="flex flex-col gap-4" data-testid="qb-comments">
      <Write label={t('qbcm.write')} onSend={write(null)} busy={busy} />
      {rows.length === 0 && <EmptyState title={t('qbcm.none')} />}
      <ul className="flex flex-col divide-y">
        {rows.map(c => (
          <li key={c.id} className="flex flex-col gap-2 py-3">
            {one(c)}
            {(c.replies.length > 0 || answering) && <ul className="flex flex-col gap-3 ps-6 empty:hidden">
              {c.replies.map(r => <li key={r.id}>{one(r)}</li>)}
              {[c, ...c.replies].some(x => x.id === answering) && <li><Write key={answering} label={t('qbcm.your_reply')} onSend={write(answering)} onCancel={() => setAnswering(null)} busy={busy} /></li>}
            </ul>}
          </li>
        ))}
      </ul>
      {list.hasNextPage && <Button variant="secondary" className="self-center" onClick={() => list.fetchNextPage()} loading={list.isFetchingNextPage} data-action="more-comments">{t('qbcm.more')}</Button>}
    </div>
  )
}

/** the button on a question's card; `q.comments` is null where the answer is not open to the reader, or while comments are off */
export default function CommentsButton({ q, base, reload }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  if (q.comments === null || q.comments === undefined) return null
  return <>
    <Button variant="secondary" onClick={() => setOpen(true)} aria-haspopup="dialog" data-action="comments"><MessageCircle aria-hidden="true" className="h-4 w-4" />{t('qbcm.title')}{q.comments > 0 && <> (<Ltr>{q.comments}</Ltr>)</>}</Button>
    <Modal open={open} onClose={() => { setOpen(false); reload?.() }} title={t('qbcm.title')}>{open && <Thread q={q} base={base} />}</Modal>
  </>
}

/** D389 (5) QBL.4: the message about an answer leads to ?question=<id>, which opens that question's comments */
export function LinkedComments({ base }) {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const id = Number(params.get('question')) || null
  const close = () => setParams(p => { const next = new URLSearchParams(p); next.delete('question'); return next }, { replace: true })
  return <Modal open={id !== null} onClose={close} title={t('qbcm.title')}>{id !== null && <Thread key={id} q={{ id }} base={base} />}</Modal>
}
