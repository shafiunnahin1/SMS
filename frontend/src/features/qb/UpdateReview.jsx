import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { fmtNumber } from '../../i18n/format'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import StatCard from '../../components/StatCard'
import { EmptyState, ErrorState } from '../../components/StateViews'
import Check from '../academic/Check'
import RecordText from './RecordText'

const PER_PAGE = 20
const AT_ONCE = 50                                                      // the server takes at most this many in a request
const slow = { timeout: 120000 }

const is = {
  change: (r) => r.state === 'change', filled: (r) => r.state === 'change' && r.filled, other_text: (r) => r.state === 'change' && r.other_text,
  published: (r) => r.state === 'change' && r.status === 'published', error: (r) => r.state === 'error', same: (r) => r.state === 'same',
}

/** D391 QBUP.2: what an uploaded file would change, old beside new, and the writing of the chosen questions */
export default function UpdateReview({ id }) {
  const { t, i18n } = useTranslation()
  const qc = useQueryClient()
  const n = (v) => fmtNumber(v, i18n.language)
  const [filter, setFilter] = useState('change')
  const [page, setPage] = useState(1)
  const [published, setPublished] = useState(false)
  const [own, setOwn] = useState({})                                    // the person's own choice, over the one made at the start
  const [progress, setProgress] = useState(null)
  const [result, setResult] = useState(null)
  const file = useQuery({ queryKey: ['super', 'qb-update', id], queryFn: () => api.get(`/super/qb/updates/${id}`, slow).then(r => r.data.data), staleTime: Infinity, retry: false })
  const all = file.data?.questions ?? []
  const listed = all.filter(is[filter])
  const pages = Math.max(1, Math.ceil(listed.length / PER_PAGE))
  const at = Math.min(page, pages)
  const shown = listed.slice((at - 1) * PER_PAGE, at * PER_PAGE)
  const wanted = shown.filter(r => r.state === 'change').map(r => r.row)
  const texts = useQuery({ queryKey: ['super', 'qb-update', id, 'texts', wanted], enabled: wanted.length > 0,
    queryFn: () => api.get(`/super/qb/updates/${id}/questions`, { params: { rows: wanted } }).then(r => Object.fromEntries(r.data.data.map(q => [q.row, q]))) })

  if (file.isPending) return <Loader type="page" />
  if (file.isError) return <ErrorState message={file.error?.response?.data?.message} onRetry={file.refetch} />

  const allowed = (r) => r.state === 'change' && (r.status !== 'published' || published)
  const chosen = (r) => allowed(r) && (own[r.row] ?? (!r.filled && !r.other_text))   // a filled field or another text: only by the person's own hand
  const picked = all.filter(chosen)
  const pick = (rows, on) => setOwn(o => ({ ...o, ...Object.fromEntries(rows.filter(allowed).map(r => [r.row, on])) }))

  const write = async () => {
    const counts = {}
    setResult(null)
    setProgress(0)
    try {
      for (let i = 0; i < picked.length; i += AT_ONCE) {
        const { data } = await api.post(`/super/qb/updates/${id}/apply`, { published, rows: picked.slice(i, i + AT_ONCE).map(r => ({ row: r.row, seen: r.seen })) }, slow)
        data.data.forEach(r => { counts[r.result] = (counts[r.result] ?? 0) + 1 })
        setProgress(Math.min(picked.length, i + AT_ONCE))
      }
    } catch (e) {
      useUiStore.getState().addToast(e.response?.data?.message ?? t('qbup.write_failed'), 'error')
    } finally {
      setProgress(null)
      setResult(counts)
      setOwn({})
      await qc.invalidateQueries({ queryKey: ['super', 'qb-update', id] })
      qc.invalidateQueries({ queryKey: ['writer'] })
    }
  }
  const ask = () => useUiStore.getState().openConfirm({ title: t('qbup.write'), confirmLabel: t('qbup.write'), onConfirm: write,
    description: t('qbup.write_confirm', { n: n(picked.length), filled: n(picked.filter(r => r.filled).length), published: n(picked.filter(r => r.status === 'published').length) }) })

  return (
    <div className="flex flex-col gap-4" data-testid="qb-update-review">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="min-w-0 break-words font-semibold" dir="auto">{file.data.name}</h2>
        <Link to="/super-admin/qb/updates" className="inline-flex min-h-11 items-center text-sm text-primary-fg underline">{t('qbup.other_file')}</Link>
      </div>
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label={t('qbup.filter.change')} value={n(all.filter(is.change).length)} />
        <StatCard label={t('qbup.filter.filled')} value={n(all.filter(is.filled).length)} />
        <StatCard label={t('qbup.filter.same')} value={n(all.filter(is.same).length)} />
        <StatCard label={t('qbup.filter.error')} value={n(all.filter(is.error).length)} />
      </div>
      {result && (
        <Card role="status" data-testid="qbup-result">
          <p className="font-semibold">{t('qbup.result.done', { n: n(result.done ?? 0) })}</p>
          {['same', 'changed', 'published', 'error'].filter(k => result[k]).map(k => <p key={k} className="text-sm">{t(`qbup.result.${k}`, { n: n(result[k]) })}</p>)}
        </Card>
      )}
      <Card className="flex flex-col gap-3">
        <div className="flex flex-wrap gap-2" role="group" aria-label={t('qbup.show')}>
          {Object.keys(is).map(k => (
            <Button key={k} variant={filter === k ? 'primary' : 'secondary'} aria-pressed={filter === k} data-filter={k} onClick={() => { setFilter(k); setPage(1) }}>
              {t(`qbup.filter.${k}`)} ({n(all.filter(is[k]).length)})
            </Button>
          ))}
        </div>
        <Check label={t('qbup.published_too')} checked={published} onChange={e => setPublished(e.target.checked)} />
        <div className="flex flex-wrap items-center gap-2">
          <Button variant="secondary" disabled={!listed.some(allowed)} onClick={() => pick(listed, true)}>{t('qbup.pick_all')}</Button>
          <Button variant="secondary" disabled={!listed.some(chosen)} onClick={() => pick(listed, false)}>{t('qbup.pick_none')}</Button>
          <Button write disabled={picked.length === 0} loading={progress !== null} onClick={ask} data-testid="qbup-write">{t('qbup.write_n', { n: n(picked.length) })}</Button>
          {progress !== null && <span className="text-sm" role="status">{t('qbup.progress', { done: n(progress), all: n(picked.length) })}</span>}
        </div>
      </Card>
      {shown.length === 0 ? <EmptyState title={t('qbup.none_here')} /> : shown.map(r => (
        <Card key={r.row} className="flex flex-col gap-3" data-row={r.row}>
          <div className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
            {r.state === 'change' && <Check label={t('qbup.choose')} aria-label={t('qbup.choose_question', { id: r.id })} checked={chosen(r)} disabled={!allowed(r)} onChange={e => pick([r], e.target.checked)} />}
            {r.status ? <Link to={`/writer/questions/${r.id}`} className="font-semibold text-primary-fg">{t('qbup.question', { id: r.id })}</Link> : <strong>{r.id ? t('qbup.question', { id: r.id }) : t('qbup.position', { n: n(r.row + 1) })}</strong>}
            {r.status && <span className="text-content-muted">{t(`qb.status.${r.status}`)}</span>}
            {r.state === 'change' && r.filled && <span className="rounded-token bg-red-50 px-2 py-0.5 text-red-700">{t('qbup.filled')}</span>}
            {r.state === 'change' && r.other_text && <span className="rounded-token bg-red-50 px-2 py-0.5 text-red-700">{t('qbup.other_text')}</span>}
          </div>
          {r.errors.length > 0 && <ul className="flex flex-col gap-1 text-sm text-red-700">{r.errors.map((e, i) => <li key={i}>{t(`qbup.error.${e.code}`, { name: e.name, n: e.n != null ? n(e.n) : '', at: e.field ? place(t, e) : '' })}</li>)}</ul>}
          {r.state !== 'change' ? <p className="text-sm text-content-muted" dir="auto">{r.text}</p>
            : texts.isError ? <ErrorState onRetry={texts.refetch} /> : !texts.data?.[r.row] ? <Loader type="list" /> : <Changes q={texts.data[r.row]} t={t} />}
        </Card>
      ))}
      {pages > 1 && (
        <nav className="flex items-center justify-center gap-3 text-sm" aria-label={t('qbup.pages')}>
          <Button variant="secondary" disabled={at <= 1} onClick={() => setPage(at - 1)}>{t('common.previous')}</Button>
          <span>{n(at)} / {n(pages)}</span>
          <Button variant="secondary" disabled={at >= pages} onClick={() => setPage(at + 1)}>{t('common.next')}</Button>
        </nav>
      )}
    </div>
  )
}

const place = (t, c) => t(`qbup.field.${c.field}`, { label: c.label ?? '' })

function Changes({ q, t }) {
  const text = (v) => <RecordText text={v} pictures={q.pictures} media={q.media} />
  const value = (c, v) => {
    if (v == null || v.length === 0) return <span className="text-content-muted">{t('qbup.blank')}</span>
    if (c.field === 'source') return t(`qbn.source_types.${v}`)
    if (c.field === 'correct') return v.map(label => <span key={label} className="block">{label}. {text(c.options.find(o => o.label === label)?.content_text)}</span>)
    return text(v)
  }
  return (
    <>
      <div className="text-sm text-content-muted" dir="auto">{text(q.question_text)}</div>
      {q.changes.map((c, i) => (
        <section key={i} className="flex flex-col gap-1" data-field={c.field}>
          <h3 className="text-sm font-semibold">{place(t, c)} {c.place && <span className="font-normal text-content-muted" dir="auto">({c.place})</span>}</h3>
          <div className="grid gap-2 md:grid-cols-2">
            <div className="min-w-0 break-words rounded-token [border:1px_solid_var(--line)] p-3" dir="auto"><p className="text-xs text-content-muted">{t('qbup.old')}</p>{value(c, c.old)}
              {c.note && <p className="text-xs text-content-muted">{t('qbup.note_lost', { note: c.note })}</p>}</div>
            <div className="min-w-0 break-words rounded-token bg-primary-soft p-3" dir="auto"><p className="text-xs text-content-muted">{t('qbup.new')}</p>{value(c, c.new)}</div>
          </div>
        </section>
      ))}
    </>
  )
}
