import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { useSearchParams } from 'react-router-dom'
import { ChevronDown, Lock, RotateCcw, Search, SlidersHorizontal, X } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useLocale } from '../../ui/I18nProvider'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import Tabs from '../../ui/variants/Tabs'
import MathText from '../../features/qb/MathText'
import { BoardAnswer, BoardQuestion } from '../../features/qb/BoardQuestion'
import QuestionCard from '../../features/qb/QuestionCard'
import { ListBar, ListButtons, useStudentLists } from '../../features/qb/MyLists'
import CommentsButton, { LinkedComments } from '../../features/qb/MyComments'
import { useDrawerFocus } from '../../features/qb/useDrawerFocus'
import { fmtDate } from '../../i18n/format'

// QB.9 /student/question-bank (D65/D66 §5): the student's own class first; questions free to read, an answer or a concept bought
// by the student with bKash (the server prices it; the page sends only the item). Back from bKash, ?payment= says how it went.
// Owner 2026-12-29: the questions look as on the teacher's page (the same cards, the filter beside them), each drawn as
// the board's paper has it (BoardQuestion) - to read and buy; no tick boxes, no paper. Not bought: the question and
// its price only; bought: the answer opens at a press.
export default function QbStudy({ initialTab = 'questions' }) {   // D195 STP.1: /student/materials opens on the study materials
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [params, setParams] = useSearchParams()
  const [tab, setTab] = useState(initialTab)
  const [place, setPlace] = useState({ subject: '', chapter: '', topic: '' })
  const [open, setOpen] = useState(null)                     // a concept or a PDF being read
  const [more, setMore] = useState({ class_level_id: '', question_type_id: '', year: '' })
  const lists = useStudentLists()                            // D387 QBL.1: the student's own lists
  const [listId, setListId] = useState(() => Number(params.get('list')) || null)   // QBL.2: a message about a reading time opens its list
  const [read, setRead] = useState('')                       // '' | '1' | '0'
  const [typed, setTyped] = useState('')                     // the search box; `words` follows it after a pause
  const [words, setWords] = useState('')
  const [shown, setShown] = useState(() => new Set())        // cards whose answer panel is open
  const [drawer, setDrawer] = useState(false)                // below xl the filter is a drawer at the inline end
  const filterBox = useDrawerFocus(drawer, () => setDrawer(false))
  const [source, setSource] = useState('')   // D382 QBSRC.2: '' or JSON [type, name, label]; name null = the whole type
  const [turned, setTurned] = useState({ at: '', page: 1 })   // the page of the list, and the choice it belongs to
  const listTop = useRef(null)
  const [busy, setBusy] = useState(false)
  useEffect(() => { const wait = setTimeout(() => setWords(typed.trim()), 400); return () => clearTimeout(wait) }, [typed])
  const validity = useQuery({ queryKey: ['qb-study', 'validity'], queryFn: () => api.get('/student/qb/validity').then(r => r.data.data) })   // D165 ST.2
  const packs = useQuery({ queryKey: ['qb-study', 'packs', place.subject, place.chapter],   // D165 ST.3: whole class / class subject / chapter
    queryFn: () => api.get('/student/qb/packs', { params: { qb_subject_id: place.subject || undefined, qb_chapter_id: place.chapter || undefined } }).then(r => r.data.data) })
  const tree = useQuery({ queryKey: ['qb-study', 'curriculum'], queryFn: () => api.get('/student/qb/curriculum').then(r => r.data.data) })
  const q = place.topic ? { qb_topic_id: place.topic } : place.chapter ? { qb_chapter_id: place.chapter } : place.subject ? { qb_subject_id: place.subject } : {}
  const [sType, sName, sLabel] = source ? JSON.parse(source) : []
  const inClass = more.class_level_id ? { ...q, class_level_id: more.class_level_id } : q
  const facets = useQuery({ queryKey: ['qb-study', 'sources', inClass], enabled: tab === 'questions',
    queryFn: () => api.get('/student/qb/questions', { params: { ...inClass, facets: 1, per_page: 1 } }).then(r => r.data.meta ?? {}) })
  const chosen = lists.data && !lists.data.some(l => l.id === listId) ? null : listId       // a list deleted meanwhile
  const asked = tab !== 'questions' ? q : { ...q, ...Object.fromEntries(Object.entries(more).filter(([, v]) => v)), ...(words ? { q: words } : {}),
    ...(source ? { source_type: sType, source_name: sName ?? undefined } : {}), ...(chosen ? { list_id: chosen } : {}), ...(read ? { read } : {}) }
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
  const subjects = tree.data.subjects.filter(s => !more.class_level_id || s.class_level_ids.includes(Number(more.class_level_id))).sort((a, b) => Number(b.class_level_ids.includes(mine)) - Number(a.class_level_ids.includes(mine)))
  const subject = subjects.find(s => String(s.id) === place.subject)
  const chapter = subject?.chapters.find(c => String(c.id) === place.chapter)
  const typeName = (type) => t(`qbn.source_types.${type}`)
  const sourceOf = (s) => [typeName(s.type), s.board ?? s.institution_name, s.name, s.year].filter(Boolean).join(' · ')
  const found = facets.data?.sources ?? []
  const sourceOptions = [...new Set(found.map(s => s.type))].flatMap(type => [{ value: JSON.stringify([type, null, null]), label: t('qbst.source_whole', { type: typeName(type) }) },
    ...found.filter(s => s.type === type && s.name).map(s => ({ value: JSON.stringify([type, s.name, s.label]), label: `${typeName(type)}: ${s.label} (${s.questions})` }))])
  if (source && !sourceOptions.some(o => o.value === source)) sourceOptions.push({ value: source, label: sName ? `${typeName(sType)}: ${sLabel}` : t('qbst.source_whole', { type: typeName(sType) }) })   // kept when the place has none
  const rows = list.data?.data ?? []
  const offers = (packs.data ?? []).filter(p => p.owned_until || p.price != null)
  const meta = tab === 'questions' ? list.data?.meta : null
  const turn = (n) => { setOpen(null); setTurned({ at, page: n }); listTop.current?.scrollIntoView?.({ block: 'start' }) }
  const pick = (next) => { setOpen(null); setPlace(next); setMore(m => ({ ...m, question_type_id: '', year: '' })) }   // another place has its own types and years
  const types = facets.data?.question_types ?? []
  const inTree = Object.fromEntries(tree.data.subjects.flatMap(s => [[`s${s.id}`, s], ...s.chapters.flatMap(c => [[`c${c.id}`, c], ...(c.topics ?? []).map(x => [`t${x.id}`, x])])]))
  const classes = tree.data.class_levels ?? []
  const typeOf = (x) => x.type ?? types.find(y => y.id === x.qb_question_type_id)
  const english = (x) => /^english\b/i.test(inTree[`s${x.qb_subject_id}`]?.name_en ?? '')
  const code = (x) => [inTree[`s${x.qb_subject_id}`]?.code || 'Q', (typeOf(x)?.slug || 'q').toUpperCase(), String(x.id).padStart(6, '0')].join('-')
  const label = (n) => (n ? name(n) || n.name_bn : null)
  const chips = (x) => { const c = inTree[`c${x.qb_chapter_id}`]
    return [label(typeOf(x)), label(inTree[`s${x.qb_subject_id}`]), c && t('qbaq.chapter_n', { n: c.number ?? '', name: label(c) }), label(inTree[`t${x.qb_topic_id}`])] }
  const active = [place.subject, place.chapter, place.topic, ...(tab === 'questions' ? [more.class_level_id, more.question_type_id, more.year, source, words, read] : [])].filter(Boolean).length
  const reset = () => { pick({ subject: '', chapter: '', topic: '' }); setMore({ class_level_id: '', question_type_id: '', year: '' }); setSource(''); setRead(''); setTyped(''); setWords('') }
  const toggle = (id) => setShown(x => { const n = new Set(x); n.has(id) ? n.delete(id) : n.add(id); return n })

  const walletFail = (e) => useUiStore.getState().addToast(e.response?.data?.error === 'wallet_insufficient' ? t('wallet.insufficient_topup') : (e.response?.data?.message ?? t('qbst.payment.failed')), 'error')
  const buy = async (kind, id) => {
    setBusy(true)
    try {
      const itemType = { questions: 'question', concepts: 'concept', resources: 'resource' }[kind] ?? kind
      const items = { items: [{ item_type: itemType, item_id: id }] }
      // D218 (6): a free item opens through the order; a paid one answers 410 use_wallet and is paid from the student's wallet
      await api.post('/student/qb/orders', items).catch(e => { if (e.response?.data?.error === 'use_wallet') return api.post('/student/qb/wallet-orders', items); throw e })
      useUiStore.getState().addToast(t('qbst.opened')); if (kind === 'questions') setShown(x => new Set(x).add(id)); if (open) item.refetch(); list.refetch(); packs.refetch()
    } catch (e) {
      walletFail(e)
    } finally { setBusy(false) }
  }

  return (
    <div className="flex flex-col gap-3" data-testid="qb-study">
      <LinkedComments base="/student/qb" />
      <PageHeader title={t('qbst.title')}
        tabs={<Tabs label={t('qbst.title')} value={tab} onChange={(k) => { setOpen(null); setTab(k) }} items={[{ key: 'questions', label: t('qb.questions') }, { key: 'concepts', label: t('qb.concepts') }, { key: 'resources', label: t('qbst.resources') }]} />} />
      {validity.data && (   // D165 (3): how long a purchase made today lasts, before paying
        <p className={`text-sm ${validity.data.days_left < 30 ? 'font-semibold' : 'text-content-muted'}`} data-testid="qb-validity" role="note">
          {t('qbst.validity', { date: fmtDate(validity.data.expires_at, locale) })}{validity.data.days_left < 30 ? ` ${t('qbst.validity_short', { n: validity.data.days_left })}` : ''}
        </p>)}
      {offers.length > 0 && (   // folded, so the questions start on the first screen (owner 2026-12-29); a pack without a price is not shown
        <Card className="!py-0" data-testid="qb-packs">
          <details className="group">
            <summary className="flex min-h-11 cursor-pointer list-none items-center gap-2 text-sm font-semibold [&::-webkit-details-marker]:hidden">
              <span className="flex-1">{t('qbst.packs')}</span><ChevronDown aria-hidden="true" className="h-4 w-4 group-open:rotate-180" />
            </summary>
            <ul className="flex flex-col gap-2 pb-3">
              {offers.map(p => (
                <li key={p.item_type} className="flex flex-wrap items-center justify-between gap-2 text-sm" data-pack={p.item_type}>
                  <span>{t(`qbst.pack.${p.item_type}`, { name: name(p) })}</span>
                  {p.owned_until ? <span className="text-content-muted">{t('qbst.pack_owned', { date: fmtDate(p.owned_until, locale) })}</span>
                    : <Button variant="secondary" onClick={() => buy(p.item_type, p.item_id)} loading={busy} data-action="buy-pack">{t('qbst.pack_buy', { price: p.price })}</Button>}
                </li>))}
            </ul>
          </details>
        </Card>)}
      {tab === 'questions' && lists.data && <ListBar lists={lists.data} value={chosen} onChange={(id) => { reset(); setListId(id) }} reload={list.refetch} />}
      <div ref={listTop} className="grid scroll-mt-20 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_19rem]">
        <section className="flex min-w-0 flex-col gap-4">
          <div className="flex items-center gap-3">
            <p className="flex-1 font-semibold">{tab === 'questions' ? <><Ltr>{meta?.total ?? 0}</Ltr> {t('qbaq.questions')}</> : t(tab === 'concepts' ? 'qb.concepts' : 'qbst.resources')}</p>
            <Button variant="secondary" className="xl:hidden" onClick={() => setDrawer(true)} aria-haspopup="dialog" data-action="open-filter">
              <SlidersHorizontal aria-hidden="true" className="h-4 w-4" />{t('qbaq.filter')}
              {active > 0 && <span className="rounded-full bg-primary px-2 text-xs text-on-primary"><Ltr>{active}</Ltr></span>}
            </Button>
          </div>
          {tab === 'concepts' && !place.topic ? <EmptyState title={t('qb.pick_topic')} />
            : tab === 'resources' && !place.subject ? <EmptyState title={t('qbst.pick_subject')} />
            : list.isPending ? <Loader /> : list.isError ? <ErrorState onRetry={list.refetch} />
            : rows.length === 0 ? <EmptyState title={t(tab === 'questions' ? (source ? 'qbst.source_none' : chosen && !active ? 'qbst.lists.empty' : active ? 'qbaq.none' : 'qb.no_questions') : tab === 'resources' ? 'qbst.no_resources' : 'qb.no_concepts')} />
            : tab === 'questions' ? (
              <div className="flex flex-col gap-4" data-testid="qb-study-list">
                {rows.map((x, i) => (
                  <QuestionCard key={x.id} q={x} no={((meta?.current_page ?? 1) - 1) * (meta?.per_page ?? 20) + i + 1} code={code(x)} chips={chips(x)} shown={shown.has(x.id)} onToggle={x.unlocked ? () => toggle(x.id) : undefined}
                    classes={(x.class_level_ids ?? []).slice(0, 3).map(id => label(classes.find(c => c.id === id))).filter(Boolean).join(', ')} source={(x.sources ?? []).map(sourceOf).join(' | ')}
                    body={<BoardQuestion q={x} type={typeOf(x)} english={english(x)} />} answer={x.unlocked && <BoardAnswer q={x} type={typeOf(x)} english={english(x)} />}
                    actions={<>{!x.unlocked && (x.price != null ? <Button onClick={() => buy('questions', x.id)} loading={busy} data-action="buy"><Lock aria-hidden="true" className="h-4 w-4" />{t('qbst.buy_resource', { price: x.price })}</Button>
                      : <span className="text-sm text-content-muted">{t('qbb.not_for_sale')}</span>)}
                      {lists.data && <ListButtons q={x} lists={lists.data} reload={list.refetch} />}
                      <CommentsButton q={x} base="/student/qb" reload={list.refetch} /></>} />
                ))}
              </div>
            ) : (
              <div className="grid gap-4 lg:grid-cols-2">
              <Card>
              <ul className="flex flex-col divide-y" data-testid="qb-study-list">
                {rows.map(x => (
                  <li key={x.id}>
                    <button type="button" onClick={() => setOpen({ kind: tab, id: x.id })} className="w-full py-2 text-start flex items-center gap-2 hover:bg-surface-muted">
                      {!x.unlocked && <Lock aria-label={t('qb.locked')} className="h-4 w-4 text-content-muted" />}
                      <span className="flex min-w-0 flex-col gap-1"><span dir="auto" className="line-clamp-2"><MathText text={(locale === 'bn' ? x.title_bn : x.title_en) || x.title_bn} />{tab === 'resources' && <span className="text-xs text-content-muted"> · {t(`qbst.kind.${x.kind}`)}</span>}</span></span>
                    </button>
                  </li>
                ))}
              </ul>
              </Card>
        {open && (
          <Card className="flex flex-col gap-3" data-testid="qb-study-item" aria-live="polite">
            {item.isPending ? <Loader /> : item.isError ? <ErrorState onRetry={item.refetch} /> : <>
              {open.kind === 'resources' ? <>   {/* D165 ST.4: preview pages always, the file once bought / in a pack */}
                <h2 className="text-lg font-semibold" dir="auto">{(locale === 'bn' ? item.data.title_bn : item.data.title_en) || item.data.title_bn}</h2>
                {(item.data.previews ?? []).length > 0 && <div className="flex gap-2 overflow-x-auto">{item.data.previews.map(m => <img key={m.id} src={m.url} alt="" className="h-40 rounded-token" />)}</div>}
                {item.data.unlocked && item.data.file && <a href={item.data.file.url} target="_blank" rel="noreferrer" className="text-primary-fg text-sm" data-action="open-file">{t('qbst.open_file')}</a>}
              </> : <>
                <h2 className="text-lg font-semibold" dir="auto">{item.data.title_bn}</h2>
                {item.data.unlocked && <MathText text={item.data.body_text} />}
              </>}
              {!item.data.unlocked && (item.data.price != null
                ? <div><Button onClick={() => buy(open.kind, open.id)} loading={busy} data-action="buy">{t(open.kind === 'resources' ? 'qbst.buy_resource' : 'qbst.buy_concept', { price: item.data.price })}</Button></div>
                : <p className="text-sm text-content-muted">{t('qbb.not_for_sale')}</p>)}
            </>}
          </Card>
        )}
              </div>
            )}
          {meta?.last_page > 1 && (
            <nav className="flex flex-wrap items-center gap-2 text-sm" aria-label={t('qbst.pages')} data-testid="qb-study-pages">
              <Button variant="secondary" disabled={page <= 1} onClick={() => turn(page - 1)}>{t('common.previous')}</Button>
              <span>{t('qbst.page_of', { page: meta.current_page, last: meta.last_page, n: meta.total })}</span>
              <Button variant="secondary" disabled={page >= meta.last_page} onClick={() => turn(page + 1)}>{t('common.next')}</Button>
            </nav>)}
        </section>

        {drawer && <div aria-hidden="true" className="fixed inset-0 z-40 bg-black/40 xl:hidden" onClick={() => setDrawer(false)} data-testid="qb-filter-backdrop" />}
        <aside ref={filterBox} {...(drawer ? { role: 'dialog', 'aria-modal': true, 'aria-label': t('qbaq.search_questions') } : {})} data-testid="qb-filter"
          className={`${drawer ? 'fixed inset-y-0 end-0 z-50 flex w-80 max-w-[85vw]' : 'hidden'} flex-col gap-3 xl:sticky xl:inset-y-auto xl:top-4 xl:z-auto xl:flex xl:w-auto xl:max-w-none xl:self-start`}>
          <Card className="flex h-full flex-col gap-3 overflow-y-auto overscroll-contain p-4 shadow-sm xl:h-auto xl:max-h-[calc(100vh-2rem)]">
            <div className="flex items-center gap-2">
              <span className="flex h-9 w-9 items-center justify-center rounded-token bg-primary text-on-primary"><Search aria-hidden="true" className="h-4 w-4" /></span>
              <div className="flex-1"><p className="text-xs font-semibold uppercase text-primary-fg">{t('qbaq.filter')}</p><h2 className="font-semibold">{t('qbaq.search_questions')}</h2></div>
              <Button variant="ghost" onClick={reset} aria-label={t('qbaq.reset')} data-action="reset"><RotateCcw aria-hidden="true" className="h-4 w-4" /></Button>
              {drawer && <Button variant="ghost" className="xl:hidden" onClick={() => setDrawer(false)} aria-label={t('common.close')} data-action="close-filter"><X aria-hidden="true" className="h-5 w-5" /></Button>}
            </div>
            {tab === 'questions' && <>
              <Input label={t('qbaq.search')} name="q" value={typed} onChange={e => setTyped(e.target.value)} placeholder={t('qbaq.search_hint')} maxLength={100} />
              <Select label={t('qbaq.class')} placeholder={t('qbst.all')} value={more.class_level_id} name="class" options={classes.map(c => ({ value: String(c.id), label: label(c) + (c.id === mine ? ' ★' : '') }))}
                onChange={e => { pick({ subject: '', chapter: '', topic: '' }); setMore({ class_level_id: e.target.value, question_type_id: '', year: '' }) }} />
            </>}
            <Select label={t('qb.subject')} placeholder={t('qb.pick')} value={place.subject} name="subject"
              options={subjects.map(s => ({ value: String(s.id), label: name(s) + (s.class_level_ids.includes(mine) ? ` ★` : '') }))} onChange={e => pick({ subject: e.target.value, chapter: '', topic: '' })} />
            <Select label={t('qb.chapter')} placeholder={t('qb.pick')} value={place.chapter} name="chapter"
              options={(subject?.chapters ?? []).map(c => ({ value: String(c.id), label: name(c) }))} onChange={e => pick({ ...place, chapter: e.target.value, topic: '' })} />
            <Select label={t('qb.topic')} placeholder={t('qb.pick')} value={place.topic} name="topic"
              options={(chapter?.topics ?? []).map(tp => ({ value: String(tp.id), label: name(tp) }))} onChange={e => pick({ ...place, topic: e.target.value })} />
            {tab === 'questions' && <>
              <Select label={t('qbaq.type')} placeholder={t('qbst.all')} value={more.question_type_id} name="type" options={types.map(x => ({ value: String(x.id), label: label(x) }))} onChange={e => setMore(m => ({ ...m, question_type_id: e.target.value }))} />
              {sourceOptions.length > 0 && <Select label={t('qbst.source')} placeholder={t('qbst.all_sources')} value={source} name="source" options={sourceOptions} onChange={e => setSource(e.target.value)} />}
              <Select label={t('qbaq.year')} placeholder={t('qbst.all')} value={more.year} name="year" options={(facets.data?.years ?? []).map(y => ({ value: String(y), label: String(y) }))} onChange={e => setMore(m => ({ ...m, year: e.target.value }))} />
              <Select label={t('qbst.lists.read_filter')} placeholder={t('qbst.all')} value={read} name="read" options={[{ value: '1', label: t('qbst.lists.is_read') }, { value: '0', label: t('qbst.lists.not_read') }]} onChange={e => setRead(e.target.value)} />
            </>}
            {drawer && <div className="sticky -bottom-4 -mx-4 -mb-4 mt-auto border-t bg-surface p-4 xl:hidden">
              <Button className="w-full" onClick={() => setDrawer(false)} data-action="show-results">{tab === 'questions' ? t('qbaq.show_results', { n: meta?.total ?? 0 }) : t('common.close')}</Button>
            </div>}
          </Card>
        </aside>
      </div>
    </div>
  )
}
