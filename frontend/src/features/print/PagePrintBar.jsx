import { nameIn } from '../brand/institutionName'
import { useEffect, useRef, useState } from 'react'
import { useLocation } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { FileDown, Image as ImageIcon, Printer, Share2 } from 'lucide-react'
import { InHeader } from '../nav/headerSlots'
import Button from '../../components/Button'
import { useUiStore } from '../../store/uiStore'
import { useInstitutionStore } from '../../store/institutionStore'
import { pageJpg, pagePdf, save, sharePage } from './pageExport'
import { dhakaDay } from '../../i18n/format'

// D360 MENU.2: Print, PDF, JPG and Share above the page. D361 PRB.1: only where there is something to print - a list (a table)
// or a receipt or other document marked data-printable; not on dashboards, profile, settings or the AI chat. The cash book and
// the question paper preview keep their own buttons, so the bar stays away from them.
const OWN = ['/admin/fees/cashbook', '/accountant/cashbook']
// the student list has its own print page (all students, A4 tables); the screen list would print only its first page (D361)
const OWN_RE = [/\/question-bank\/papers\/\d+\/preview$/, /\/students$/]
// a table that never goes on paper (the theme page's sample, data-noprint) is nothing to print (MENU.21)
// a window (data-print-window) over the page has its own bar: what it holds does not count for the page below
export const hasPrintable = (area) => [...(area?.querySelectorAll('table, [data-printable]') ?? [])].some(el => !el.closest('[data-noprint]') && (el.closest('[data-print-area]') ?? area) === area)

export const printAreaOf = (bar) => bar?.closest('[data-print-root]')?.querySelector('[data-print-area]')

/** Inside a window: `<div data-print-root data-print-window><PagePrintBar title=… /><div data-print-area>…`; `title` is what the paper is of */
export default function PagePrintBar({ title }) {
  const { t, i18n } = useTranslation()
  const { pathname } = useLocation()
  const institution = useInstitutionStore(s => s.institution)
  const [busy, setBusy] = useState(false)
  const [printable, setPrintable] = useState(false)
  const ref = useRef(null)
  const toast = useUiStore.getState().addToast
  useEffect(() => {   // the page loads its list later, so watch the page for a table or document to appear or go
    const area = printAreaOf(ref.current)
    if (!area) return undefined
    const check = () => setPrintable(hasPrintable(area))
    check()
    const watch = new MutationObserver(check)
    watch.observe(area, { childList: true, subtree: true })
    return () => watch.disconnect()
  }, [pathname])
  if (OWN.some(p => pathname === p || pathname.startsWith(p + '/')) || OWN_RE.some(r => r.test(pathname))) return null
  const meta = (area) => ({
    institution: nameIn(institution, i18n.language),
    title: title ?? area.querySelector('h1')?.textContent ?? document.title,
    date: new Date().toLocaleDateString(i18n.language === 'en' ? 'en-GB' : 'bn-BD'),
  })
  const name = () => `${(pathname.split('/').filter(Boolean).pop() || 'page')}-${dhakaDay()}`
  const run = (fn) => async (e) => {
    const area = printAreaOf(e.currentTarget)
    if (!area) return
    setBusy(true)
    try { await fn(area) } catch (e) { toast(t(e?.message === 'too_long' ? 'page_print.too_long' : 'page_print.failed'), 'error') } finally { setBusy(false) }
  }
  const print = (e) => {
    const marks = ['printing-page', ...(e.currentTarget.closest('[data-print-window]') ? ['printing-window'] : [])]
    document.body.classList.add(...marks)
    const done = () => { document.body.classList.remove(...marks); window.removeEventListener('afterprint', done) }
    window.addEventListener('afterprint', done)
    window.print()
  }
  if (!printable) return <span ref={ref} hidden />
  const bar = (
    <div ref={ref} className={`${title == null ? '' : 'mb-3 '}flex flex-wrap justify-end gap-1.5 sm:gap-2 [&>button]:max-sm:!gap-1 [&>button]:max-sm:!px-2`} data-noprint data-testid="page-print-bar">
      <Button variant="secondary" onClick={print}><Printer aria-hidden="true" className="h-4 w-4" />{t('page_print.print')}</Button>
      <Button variant="secondary" loading={busy} onClick={run(async (a) => save(await pagePdf(a, meta(a)), `${name()}.pdf`))}><FileDown aria-hidden="true" className="h-4 w-4" />{t('page_print.pdf')}</Button>
      <Button variant="secondary" loading={busy} onClick={run(async (a) => save(await pageJpg(a, meta(a)), `${name()}.jpg`))}><ImageIcon aria-hidden="true" className="h-4 w-4" />{t('page_print.jpg')}</Button>
      <Button variant="secondary" loading={busy} onClick={run(async (a) => { if (!(await sharePage(a, meta(a), name()))) save(await pagePdf(a, meta(a)), `${name()}.pdf`) })}><Share2 aria-hidden="true" className="h-4 w-4" />{t('page_print.share')}</Button>
    </div>
  )
  return title == null ? <InHeader name="print" className="mb-3">{bar}</InHeader> : bar   // a window's own bar stays in the window
}
