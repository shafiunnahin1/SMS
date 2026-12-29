import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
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
import MathText from './MathText'
import { useWriterName } from './MyComments'

/** D387 (3) QBL.3: the reported and the hidden comments, each hidden or shown again. `url` is the institution's own part of the API (with
 *  its switch) or the Super Admin's (every institution, without the writers' names). */
export default function CommentReviews({ url, settingsUrl, title }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const writer = useWriterName()
  const client = useQueryClient()
  const [busy, setBusy] = useState(null)
  const key = ['qb-comment-reviews', url]
  const q = useQuery({ queryKey: key, queryFn: () => api.get(url).then(r => r.data) })
  const put = async (what, path, body) => {
    setBusy(what)
    try {
      await api.put(path, body)
      useUiStore.getState().addToast(t('common.saved'))
      await client.invalidateQueries({ queryKey: key })
    } catch (e) {
      useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error')
    } finally { setBusy(null) }
  }
  if (q.isPending) return <Loader type="page" />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const { data: rows, meta } = q.data
  return (
    <div className="flex flex-col gap-4" data-testid="qb-comment-reviews">
      <PageHeader title={title} />
      {settingsUrl && (
        <Card className="flex flex-wrap items-center justify-between gap-3">
          <p className="min-w-0 flex-1 text-sm">{t(meta.enabled ? 'qbcm.is_on' : 'qbcm.is_off')}</p>
          <Button write variant="secondary" loading={busy === 'switch'} onClick={() => put('switch', settingsUrl, { enabled: !meta.enabled })} data-action="switch-comments">{t(meta.enabled ? 'qbcm.turn_off' : 'qbcm.turn_on')}</Button>
        </Card>)}
      <p className="text-sm text-content-muted">{t('qbcm.review_hint', { n: meta.hide_after })}</p>
      {rows.length === 0 ? <EmptyState title={t('qbcm.review_none')} /> : rows.map(c => (
        <Card key={c.id} className="flex flex-col gap-2" data-review={c.id}>
          <p className="text-xs text-content-muted"><span className="font-semibold text-content" dir="auto">{[c.institution, writer(c)].filter(Boolean).join(' · ')}</span> · <Ltr>{fmtDate(c.created_at, locale)}, {fmtTime(c.created_at, locale)}</Ltr></p>
          <p className="whitespace-pre-wrap break-words" dir="auto">{c.body}</p>
          {c.question && <div className="line-clamp-2 text-sm text-content-muted">{t('qbcm.question')}: <MathText text={c.question} /></div>}
          <div className="flex flex-wrap items-center gap-2">
            <span className="flex-1 text-sm">{t(`qbcm.state.${c.state}`)}{c.reports > 0 && <> · {t('qbcm.reports', { n: c.reports })}</>}</span>
            {c.state !== 'shown' && <Button write variant="secondary" disabled={busy !== null} onClick={() => put(c.id, `${url}/${c.id}`, { hidden: false })} data-action="show">{t('qbcm.show')}</Button>}
            {c.state === 'shown' && <Button write variant="secondary" disabled={busy !== null} onClick={() => put(c.id, `${url}/${c.id}`, { hidden: false })} data-action="keep">{t('qbcm.keep')}</Button>}
            {c.state !== 'hidden' && <Button variant="danger" disabled={busy !== null} onClick={() => put(c.id, `${url}/${c.id}`, { hidden: true })} data-action="hide">{t('qbcm.hide')}</Button>}
          </div>
        </Card>
      ))}
    </div>
  )
}
