import { useEffect, useId, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useLocation } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { HelpCircle, X } from 'lucide-react'
import api from '../../api/axios'
import { MENU } from '../../nav/menu'
import Button from '../../components/Button'
import DirIcon from '../../components/DirIcon'
import { InHeader } from '../nav/headerSlots'
import Check from '../academic/Check'

// D350 GDE.2 (replaces D317 GDE.1's fold-out): every menu page's guide opens as a pop-up by default. The text (title, steps,
// common mistakes; bn / en) comes from the database (GET /page-guides/{page}); a page without a text shows nothing. The tick
// "do not show this page automatically" is kept on the server per user and page (any device); the Guide button always opens it
// once; a new text version shows it once again. The page before / after stays in code (TOPICS + GUIDES below).

/** a topic's page in each area (admin, teacher, ...): the link follows the area the user is in */
export const TOPICS = {
  exams: { admin: 'exams', teacher: 'exams' },
  marks: { admin: 'exams', teacher: 'marks' },
  results: { admin: 'exams/results' },
  next_year: { admin: 'academic/next-year' },
  roll_setup: { admin: 'academic/roll-setup', teacher: 'roll-setup' },
  year_sections: { admin: 'academic/year-sections', teacher: 'year-sections' },
}
/** the page before and after each topic */
export const GUIDES = {
  exams: { prev: null, next: 'marks' },
  marks: { prev: 'exams', next: 'results' },
  results: { prev: 'marks', next: 'next_year' },
  next_year: { prev: 'results', next: 'roll_setup' },
  roll_setup: { prev: 'next_year', next: 'year_sections' },
  year_sections: { prev: 'roll_setup', next: null },
}

/** the roles whose menu pages carry a guide (the platform roles have none) */
export const GUIDE_ROLES = ['admin', 'teacher', 'institution_staff', 'accountant', 'parent', 'student']
const flat = list => list.flatMap(i => (i.children ? flat(i.children) : [i]))
/** every menu page key of the institution roles: its path without the leading slash */
/** a role's menu for the guides; a self-registered teacher's own pages are teacher pages too (D390 TCH.1) */
export const guideMenu = (role) => [...(MENU[role] ?? []), ...(role === 'teacher' ? MENU.self_teacher : [])]
export const menuPageKeys = () => [...new Set(GUIDE_ROLES.flatMap(r => flat(guideMenu(r)).filter(i => i.path).map(i => i.path.slice(1))))]
const topicKeys = () => Object.values(TOPICS).flatMap(areas => Object.entries(areas).map(([a, p]) => `${a}/${p}`))
let known = null
/** the page key of a path, when that path is a menu page (or a topic page) */
export function guideKeyOf(pathname) {
  known ??= new Set([...menuPageKeys(), ...topicKeys()])
  const key = pathname.replace(/^\/+|\/+$/g, '')
  return known.has(key) ? key : null
}

const fetchGuide = key => api.get(`/page-guides/${key}`).then(r => r.data.data)
const useGuide = key => useQuery({ queryKey: ['page-guide', key], enabled: Boolean(key), queryFn: () => fetchGuide(key), staleTime: 5 * 60 * 1000, retry: false })

function topicOf(key) {
  for (const [topic, areas] of Object.entries(TOPICS)) for (const [area, path] of Object.entries(areas)) if (`${area}/${path}` === key) return topic
  return null
}

function PageLink({ topic, icon, label }) {
  const area = useLocation().pathname.split('/')[1]
  const path = TOPICS[topic]?.[area]
  // the title comes from the topic's own page (admin/exams also hosts marks entry, so marks takes teacher/marks' title)
  const own = Object.entries(TOPICS[topic] ?? {}).map(([a, p]) => `${a}/${p}`).find(k => topicOf(k) === topic)
  const title = useGuide(own).data?.title
  if (!title) return null
  const text = <>{label}: {title}</>
  if (!path) return <span className="text-sm text-content-muted">{text}</span>
  return <Link to={`/${area}/${path}`} className="inline-flex items-center gap-1 text-sm text-primary-fg underline">
    {icon === 'prev' && <DirIcon icon="prev" className="h-4 w-4" />}{text}{icon === 'next' && <DirIcon icon="next" className="h-4 w-4" />}</Link>
}

function GuideDialog({ guide, topic, dismissed, onDismiss, onClose }) {
  const { t } = useTranslation()
  const titleId = useId()
  const box = useRef(null)
  useEffect(() => {
    box.current?.focus()
    const esc = e => { if (e.key === 'Escape') onClose() }
    document.addEventListener('keydown', esc)
    return () => document.removeEventListener('keydown', esc)
  }, [onClose])
  const g = topic ? GUIDES[topic] : null
  return (
    <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" onMouseDown={e => { if (e.target === e.currentTarget) onClose() }}>
      <div ref={box} tabIndex={-1} role="dialog" aria-modal="true" aria-labelledby={titleId} data-testid="page-guide"
        className="flex max-h-full w-full max-w-lg flex-col gap-3 overflow-y-auto rounded-token bg-surface p-4 shadow-lg outline-none">
        <div className="flex items-start justify-between gap-2">
          <h2 id={titleId} className="text-lg font-semibold" dir="auto">{guide.title}</h2>
          <button type="button" onClick={onClose} aria-label={t('common.close')} className="rounded-token p-1 hover:bg-surface-muted"><X aria-hidden="true" className="h-5 w-5" /></button>
        </div>
        <div>
          <h3 className="font-semibold">{t('guide.steps')}</h3>
          <ol className="list-decimal list-inside text-sm flex flex-col gap-1">{guide.steps.map(s => <li key={s} dir="auto">{s}</li>)}</ol>
        </div>
        {guide.mistakes.length > 0 && <div>
          <h3 className="font-semibold">{t('guide.mistakes')}</h3>
          <ul className="list-disc list-inside text-sm flex flex-col gap-1">{guide.mistakes.map(s => <li key={s} dir="auto">{s}</li>)}</ul>
        </div>}
        {g && <div className="flex flex-wrap justify-between gap-2">
          {g.prev ? <PageLink topic={g.prev} icon="prev" label={t('guide.prev')} /> : <span />}
          {g.next && <PageLink topic={g.next} icon="next" label={t('guide.next')} />}
        </div>}
        <div className="flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
          <Check label={t('guide.dont_show')} checked={dismissed} onChange={e => onDismiss(e.target.checked)} data-testid="guide-dont-show" />
          <Button variant="secondary" onClick={onClose}>{t('guide.hide')}</Button>
        </div>
      </div>
    </div>
  )
}

/**
 * `pageKey`: the page's key (its path without the leading slash). `page` (D317 GDE.1, kept): a topic, resolved in the user's area.
 * Renders the Guide button and the pop-up; nothing at all while the page has no guide text.
 */
export default function PageGuide({ pageKey, page }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const area = useLocation().pathname.split('/')[1]
  const key = pageKey ?? (page && TOPICS[page]?.[area] ? `${area}/${TOPICS[page][area]}` : null)
  const topic = page ?? topicOf(key)
  const guide = useGuide(key)
  const dismissals = useQuery({ queryKey: ['guide-dismissals'], queryFn: () => api.get('/guide-dismissals').then(r => r.data.data ?? {}), staleTime: 5 * 60 * 1000, retry: false })
  const [open, setOpen] = useState(false)
  const [shownFor, setShownFor] = useState(null)
  const g = guide.data
  const dismissed = Boolean(g && dismissals.data?.[key] === g.version)
  // open by itself once per page visit, unless this version was turned off
  useEffect(() => {
    if (!g || !dismissals.isFetched || shownFor === `${key}@${g.version}`) return
    setShownFor(`${key}@${g.version}`)
    if (!dismissed) setOpen(true)
  }, [g, key, dismissals.isFetched, dismissed, shownFor])
  if (!g) return null
  const setDismissed = async on => {
    qc.setQueryData(['guide-dismissals'], d => { const n = { ...(d ?? {}) }; if (on) n[key] = g.version; else delete n[key]; return n })
    try { await (on ? api.put(`/guide-dismissals/${key}`, { text_version: g.version }) : api.delete(`/guide-dismissals/${key}`)) }
    catch { qc.invalidateQueries({ queryKey: ['guide-dismissals'] }) }
  }
  return (
    <>
      <InHeader name="guide" className="mb-3 flex justify-end"><Button variant="ghost" onClick={() => setOpen(true)} aria-haspopup="dialog" data-action="open-guide"><HelpCircle aria-hidden="true" className="h-4 w-4" />{t('guide.show')}</Button></InHeader>
      {open && <GuideDialog guide={g} topic={topic} dismissed={dismissed} onDismiss={setDismissed} onClose={() => setOpen(false)} />}
    </>
  )
}

/** D350: mounted once in the app shell - the guide of whichever menu page is open */
export function GuideHost() {
  const key = guideKeyOf(useLocation().pathname)
  return key ? <PageGuide key={key} pageKey={key} /> : null
}
