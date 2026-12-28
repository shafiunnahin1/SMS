import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { useSearchParams } from 'react-router-dom'
import { Lock } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Select } from '../../components/FormField'
import Tabs from '../../ui/variants/Tabs'
import MathText from '../../features/qb/MathText'
import { fmtDate } from '../../i18n/format'

// QB.9 /student/question-bank (D65/D66 §5): the student's own class first; questions free to read, an answer or a concept bought
// by the student with bKash (the server prices it; the page sends only the item). Back from bKash, ?payment= says how it went.
export default function QbStudy({ initialTab = 'questions' }) {   // D195 STP.1: /student/materials opens on the study materials
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [params, setParams] = useSearchParams()
  const [tab, setTab] = useState(initialTab)
  const [place, setPlace] = useState({ subject: '', chapter: '', topic: '' })
  const [open, setOpen] = useState(null)
  const [source, setSource] = useState('')   // D382 QBSRC.2: '' or JSON [type, name, label]; name null = the whole type
  const [turned, setTurned] = useState({ at: '', page: 1 })   // the page of the list, and the choice it belongs to
  const listTop = useRef(null)
  const [busy, setBusy] = useState(false)
  const validity = useQuery({ queryKey: ['qb-study', 'validity'], queryFn: () => api.get('/student/qb/validity').then(r => r.data.data) })   // D165 ST.2
  const packs = useQuery({ queryKey: ['qb-study', 'packs', place.subject, place.chapter],   // D165 ST.3: whole class / class subject / chapter
    queryFn: () => api.get('/student/qb/packs', { params: { qb_subject_id: place.subject || undefined, qb_chapter_id: place.chapter || undefined } }).then(r => r.data.data) })
  const tree = useQuery({ queryKey: ['qb-study', 'curriculum'], queryFn: () => api.get('/student/qb/curriculum').then(r => r.data.data) })
  const q = place.topic ? { qb_topic_id: place.topic } : place.chapter ? { qb_chapter_id: place.chapter } : place.subject ? { qb_subject_id: place.subject } : {}
  const [sType, sName, sLabel] = source ? JSON.parse(source) : []
  const facets = useQuery({ queryKey: ['qb-study', 'sources', q], enabled: tab === 'questions',
    queryFn: () => api.get('/student/qb/questions', { params: { ...q, facets: 1, per_page: 1 } }).then(r => r.data.meta?.sources ?? []) })
  const asked = tab === 'questions' && source ? { ...q, source_type: sType, source_name: sName ?? undefined } : q
  const at = JSON.stringify(asked)
  const page = tab === 'questions' && turned.at === at ? turned.page : 1                     // another place or source starts at the first page
  const list = useQuery({ queryKey: ['qb-study', tab, asked, page], queryFn: () => api.get(`/student/qb/${tab}`, { params: page > 1 ? { ...asked, page } : asked }).then(r => r.data), enabled: tab === 'questions' || (tab === 'resources' ? Boolean(place.subject) : Boolean(place.topic)) })
  const item = useQuery({ queryKey: ['qb-study', 'item', open], queryFn: () => api.get(`/student/qb/${open.kind}/${open.id}`).then(r => r.data.data), enabled: Boolean(open) })

  useEffect(() => {                                          // back from bKash
    const result = params.get('payment')
    if (!result) return
    useUiStore.getState().addToast(t(`qbst.payment.${result}`, { defaultValue: t('qbst.payment.failed') }), result === 'success' ? 'success' : 'error')
    setParams({}, { replace: true })
  }, [params, setParams, t])

  if (tree.isPending) return <Loader type="page" />
  if (tree.isError) return <ErrorState onRetry={tree.refetch} />
  const name = (n) => (locale === 'bn' ? n.name_bn : n.name_en) || n.name_en
  const mine = tree.data.my_class_level_id
  const subjects = [...tree.data.subjects].sort((a, b) => Number(b.class_level_ids.includes(mine)) - Number(a.class_level_ids.includes(mine)))
  const subject = subjects.find(s => String(s.id) === place.subject)
  const chapter = subject?.chapters.find(c => String(c.id) === place.chapter)
  const typeName = (type) => t(`qbn.source_types.${type}`)
  const sourceOf = (s) => [typeName(s.type), s.board ?? s.institution_name, s.name, s.year].filter(Boolean).join(' · ')
  const found = facets.data ?? []
  const sourceOptions = [...new Set(found.map(s => s.type))].flatMap(type => [{ value: JSON.stringify([type, null, null]), label: t('qbst.source_whole', { type: typeName(type) }) },
    ...found.filter(s => s.type === type && s.name).map(s => ({ value: JSON.stringify([type, s.name, s.label]), label: `${typeName(type)}: ${s.label} (${s.questions})` }))])
  if (source && !sourceOptions.some(o => o.value === source)) sourceOptions.push({ value: source, label: sName ? `${typeName(sType)}: ${sLabel}` : t('qbst.source_whole', { type: typeName(sType) }) })   // kept when the place has none
  const rows = list.data?.data ?? []
  const meta = tab === 'questions' ? list.data?.meta : null
  const turn = (n) => { setOpen(null); setTurned({ at, page: n }); listTop.current?.scrollIntoView?.({ block: 'start' }) }
  const pick = (next) => { setOpen(null); setPlace(next) }

  const walletFail = (e) => useUiStore.getState().addToast(e.response?.data?.error === 'wallet_insufficient' ? t('wallet.insufficient_topup') : (e.response?.data?.message ?? t('qbst.payment.failed')), 'error')
  const buy = async (kind, id) => {
    setBusy(true)
    try {
      const itemType = { questions: 'question', concepts: 'concept', resources: 'resource' }[kind] ?? kind
      const items = { items: [{ item_type: itemType, item_id: id }] }
      // D218 (6): a free item opens through the order; a paid one answers 410 use_wallet and is paid from the student's wallet
      await api.post('/student/qb/orders', items).catch(e => { if (e.response?.data?.error === 'use_wallet') return api.post('/student/qb/wallet-orders', items); throw e })
      useUiStore.getState().addToast(t('qbst.opened')); if (open) item.refetch(); list.refetch(); packs.refetch()
    } catch (e) {
      walletFail(e)
    } finally { setBusy(false) }
  }

  return (
    <div className="flex flex-col gap-4" data-testid="qb-study">
      <PageHeader title={t('qbst.title')} />
      {validity.data && (   // D165 (3): how long a purchase made today lasts, before paying
        <p className={`text-sm ${validity.data.days_left < 30 ? 'font-semibold' : 'text-content-muted'}`} data-testid="qb-validity" role="note">
          {t('qbst.validity', { date: fmtDate(validity.data.expires_at, locale) })}{validity.data.days_left < 30 ? ` ${t('qbst.validity_short', { n: validity.data.days_left })}` : ''}
        </p>)}
      <Card className="grid gap-3 sm:grid-cols-3">
        <Select label={t('qb.subject')} placeholder={t('qb.pick')} value={place.subject} name="subject"
          options={subjects.map(s => ({ value: String(s.id), label: name(s) + (s.class_level_ids.includes(mine) ? ` ★` : '') }))} onChange={e => pick({ subject: e.target.value, chapter: '', topic: '' })} />
        <Select label={t('qb.chapter')} placeholder={t('qb.pick')} value={place.chapter} name="chapter"
          options={(subject?.chapters ?? []).map(c => ({ value: String(c.id), label: name(c) }))} onChange={e => pick({ ...place, chapter: e.target.value, topic: '' })} />
        <Select label={t('qb.topic')} placeholder={t('qb.pick')} value={place.topic} name="topic"
          options={(chapter?.topics ?? []).map(tp => ({ value: String(tp.id), label: name(tp) }))} onChange={e => pick({ ...place, topic: e.target.value })} />
      </Card>
      {(packs.data ?? []).length > 0 && (
        <Card className="flex flex-col gap-2" data-testid="qb-packs">
          <h2 className="text-sm font-semibold">{t('qbst.packs')}</h2>
          <ul className="flex flex-col gap-2">
            {packs.data.map(p => (
              <li key={p.item_type} className="flex flex-wrap items-center justify-between gap-2 text-sm" data-pack={p.item_type}>
                <span>{t(`qbst.pack.${p.item_type}`, { name: name(p) })}</span>
                {p.owned_until ? <span className="text-content-muted">{t('qbst.pack_owned', { date: fmtDate(p.owned_until, locale) })}</span>
                  : p.price != null ? <Button variant="secondary" onClick={() => buy(p.item_type, p.item_id)} loading={busy} data-action="buy-pack">{t('qbst.pack_buy', { price: p.price })}</Button>
                  : <span className="text-content-muted">{t('qbst.pack_not_for_sale')}</span>}
              </li>))}
          </ul>
        </Card>)}
      <Tabs label={t('qbst.title')} value={tab} onChange={(k) => { setOpen(null); setTab(k) }} items={[{ key: 'questions', label: t('qb.questions') }, { key: 'concepts', label: t('qb.concepts') }, { key: 'resources', label: t('qbst.resources') }]} />
      {tab === 'questions' && sourceOptions.length > 0 && (
        <Select label={t('qbst.source')} placeholder={t('qbst.all_sources')} value={source} name="source" options={sourceOptions} onChange={e => { setOpen(null); setSource(e.target.value) }} />)}
      <div ref={listTop} className="grid scroll-mt-20 gap-4 lg:grid-cols-2">
        <Card className="flex flex-col gap-3">
          {tab === 'concepts' && !place.topic ? <EmptyState title={t('qb.pick_topic')} />
            : tab === 'resources' && !place.subject ? <EmptyState title={t('qbst.pick_subject')} />
            : list.isPending ? <Loader /> : list.isError ? <ErrorState onRetry={list.refetch} />
            : rows.length === 0 ? <EmptyState title={t(tab === 'questions' ? (source ? 'qbst.source_none' : 'qb.no_questions') : tab === 'resources' ? 'qbst.no_resources' : 'qb.no_concepts')} />
            : (
              <ul className="flex flex-col divide-y" data-testid="qb-study-list">
                {rows.map(x => (
                  <li key={x.id}>
                    <button type="button" onClick={() => setOpen({ kind: tab, id: x.id })} className="w-full py-2 text-start flex items-center gap-2 hover:bg-surface-muted">
                      {!x.unlocked && <Lock aria-label={t('qb.locked')} className="h-4 w-4 text-content-muted" />}
                      <span className="flex min-w-0 flex-col gap-1"><span dir="auto" className="line-clamp-2"><MathText text={tab === 'questions' ? x.question_text : (locale === 'bn' ? x.title_bn : x.title_en) || x.title_bn} />{tab === 'resources' && <span className="text-xs text-content-muted"> · {t(`qbst.kind.${x.kind}`)}</span>}</span>
                        {tab === 'questions' && x.sources?.length > 0 && <span dir="auto" className="text-xs text-content-muted" data-testid="qb-sources">{x.sources.map(sourceOf).join(' | ')}</span>}</span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
          {meta?.last_page > 1 && (
            <nav className="flex flex-wrap items-center gap-2 text-sm" aria-label={t('qbst.pages')} data-testid="qb-study-pages">
              <Button variant="secondary" disabled={page <= 1} onClick={() => turn(page - 1)}>{t('common.previous')}</Button>
              <span>{t('qbst.page_of', { page: meta.current_page, last: meta.last_page, n: meta.total })}</span>
              <Button variant="secondary" disabled={page >= meta.last_page} onClick={() => turn(page + 1)}>{t('common.next')}</Button>
            </nav>)}
        </Card>
        {open && (
          <Card className="flex flex-col gap-3" data-testid="qb-study-item" aria-live="polite">
            {item.isPending ? <Loader /> : item.isError ? <ErrorState onRetry={item.refetch} /> : <>
              {open.kind === 'questions' ? <>
                <MathText text={item.data.question_text} className="text-base" />
                {item.data.sources?.length > 0 && <p dir="auto" className="text-xs text-content-muted">{t('qbst.source')}: {item.data.sources.map(sourceOf).join(' | ')}</p>}
                {item.data.options.length > 0 && <ol className="flex flex-col gap-1">{item.data.options.map(o => (
                  <li key={o.label} className="flex gap-2"><span className="font-medium">{o.label}.</span><MathText text={o.content_text} />{o.is_correct && <span className="text-xs text-content-muted">({t('qb.correct')})</span>}</li>))}</ol>}
                {item.data.unlocked && item.data.answer_text && <div className="text-sm" data-testid="qb-answer"><span className="font-medium">{t('qb.answer')}: </span><MathText text={item.data.answer_text} /></div>}
                {item.data.unlocked && item.data.explanation_text && <div className="text-sm text-content-muted"><MathText text={item.data.explanation_text} /></div>}
              </> : open.kind === 'resources' ? <>   {/* D165 ST.4: preview pages always, the file once bought / in a pack */}
                <h2 className="text-lg font-semibold" dir="auto">{(locale === 'bn' ? item.data.title_bn : item.data.title_en) || item.data.title_bn}</h2>
                {(item.data.previews ?? []).length > 0 && <div className="flex gap-2 overflow-x-auto">{item.data.previews.map(m => <img key={m.id} src={m.url} alt="" className="h-40 rounded-token" />)}</div>}
                {item.data.unlocked && item.data.file && <a href={item.data.file.url} target="_blank" rel="noreferrer" className="text-primary-fg text-sm" data-action="open-file">{t('qbst.open_file')}</a>}
              </> : <>
                <h2 className="text-lg font-semibold" dir="auto">{item.data.title_bn}</h2>
                {item.data.unlocked && <MathText text={item.data.body_text} />}
              </>}
              {!item.data.unlocked && (item.data.price != null
                ? <div><Button onClick={() => buy(open.kind, open.id)} loading={busy} data-action="buy">{t(open.kind === 'questions' ? 'qbb.see_answer' : open.kind === 'resources' ? 'qbst.buy_resource' : 'qbst.buy_concept', { price: item.data.price })}</Button></div>
                : <p className="text-sm text-content-muted">{t('qbb.not_for_sale')}</p>)}
            </>}
          </Card>
        )}
      </div>
    </div>
  )
}
