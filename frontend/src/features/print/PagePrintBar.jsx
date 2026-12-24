import { useState } from 'react'
import { useLocation } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { FileDown, Image as ImageIcon, Printer, Share2 } from 'lucide-react'
import Button from '../../components/Button'
import { useUiStore } from '../../store/uiStore'
import { useInstitutionStore } from '../../store/institutionStore'
import { pageJpg, pagePdf, save, sharePage } from './pageExport'

// D360 MENU.2: Print, PDF, JPG and Share on every page (the page frame puts this bar above the page). The cash book keeps its own
// A4 register buttons, so the bar stays away from it.
const OWN = ['/admin/fees/cashbook', '/accountant/cashbook']

export const printAreaOf = (bar) => bar?.closest('[data-print-root]')?.querySelector('[data-print-area]')

export default function PagePrintBar() {
  const { t, i18n } = useTranslation()
  const { pathname } = useLocation()
  const institution = useInstitutionStore(s => s.institution)
  const [busy, setBusy] = useState(false)
  const toast = useUiStore.getState().addToast
  if (OWN.some(p => pathname === p || pathname.startsWith(p + '/'))) return null
  const meta = (area) => ({
    institution: institution?.name ?? '',
    title: area.querySelector('h1')?.textContent ?? document.title,
    date: new Date().toLocaleDateString(i18n.language === 'en' ? 'en-GB' : 'bn-BD'),
  })
  const name = () => `${(pathname.split('/').filter(Boolean).pop() || 'page')}-${new Date().toISOString().slice(0, 10)}`
  const run = (fn) => async (e) => {
    const area = printAreaOf(e.currentTarget)
    if (!area) return
    setBusy(true)
    try { await fn(area) } catch { toast(t('page_print.failed'), 'error') } finally { setBusy(false) }
  }
  const print = () => {
    document.body.classList.add('printing-page')
    const done = () => { document.body.classList.remove('printing-page'); window.removeEventListener('afterprint', done) }
    window.addEventListener('afterprint', done)
    window.print()
  }
  return (
    <div className="mb-3 flex flex-wrap justify-end gap-2" data-noprint data-testid="page-print-bar">
      <Button variant="secondary" onClick={print}><Printer aria-hidden="true" className="h-4 w-4" />{t('page_print.print')}</Button>
      <Button variant="secondary" loading={busy} onClick={run(async (a) => save(await pagePdf(a, meta(a)), `${name()}.pdf`))}><FileDown aria-hidden="true" className="h-4 w-4" />{t('page_print.pdf')}</Button>
      <Button variant="secondary" loading={busy} onClick={run(async (a) => save(await pageJpg(a, meta(a)), `${name()}.jpg`))}><ImageIcon aria-hidden="true" className="h-4 w-4" />{t('page_print.jpg')}</Button>
      <Button variant="secondary" loading={busy} onClick={run(async (a) => { if (!(await sharePage(a, meta(a), name()))) save(await pagePdf(a, meta(a)), `${name()}.pdf`) })}><Share2 aria-hidden="true" className="h-4 w-4" />{t('page_print.share')}</Button>
    </div>
  )
}
