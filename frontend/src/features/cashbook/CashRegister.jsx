import { useLayoutEffect, useMemo, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { amount, day, describe, digits, lines, paginate, reference } from './register'

// D356 CASH.1: the income (credit) and expense (debit) tables exactly as the owner sample - six columns, the previous balance first,
// a shaded day total after each date, then the running total. The tables are laid out on real A4 pages (.qb-page, the same pages the
// question paper's PDF / JPG use, features/qb/paperImage.js); every page starts with its table's caption and header row.
// A hidden copy measures the lines first; the pages are then cut from those heights (register.js paginate).
const PAGE_PX = 1123          // 297 mm at 96 dpi
const PAD_PX = 2 * 38         // 10 mm top + bottom
const RESERVE_PX = 64         // the page number line and the margins under the title and each table (not part of the measured boxes)
const cell = 'border border-content px-1 py-0.5 align-top'

function Table({ side, items, t, locale, measure = false }) {
  const kind = side === 'income' ? 'income' : 'expense'
  const row = (it, i) => {
    if (it.type === 'previous') return (
      <tr key={i} data-line><td className={`${cell} text-end`} colSpan={5}>{t('r3.cash.reg.previous')}</td><td className={cell}>{amount(it.value, locale)}</td></tr>)
    if (it.type === 'day') return (
      <tr key={i} data-line className="bg-surface-muted"><td className={`${cell} text-end`} colSpan={4}>{t(`r3.cash.reg.day_${kind}`, { date: day(it.date, locale) })}</td>
        <td className={cell}>{amount(it.value, locale)}</td><td className={cell} /></tr>)
    if (it.type === 'running') return (
      <tr key={i} data-line><td className={`${cell} text-end`} colSpan={5}>{t(`r3.cash.reg.running_${kind}`)}</td><td className={cell}>{amount(it.value, locale)}</td></tr>)
    return (
      <tr key={i} data-line data-kind={it.row.kind}>
        <td className={`${cell} whitespace-nowrap`}>{day(it.row.date, locale)}</td><td className={cell}>{describe(it.row, t, locale)}</td>
        <td className={cell}>{reference(it.row, locale)}</td><td className={cell}>{amount(it.row.amount, locale)}</td><td className={cell} /><td className={cell} />
      </tr>)
  }
  return (
    <div className="mb-4" data-side={side}>
      <p className="mb-1 font-medium" data-head>{t(`r3.cash.reg.caption_${kind}`)}</p>
      <table className="w-full border-collapse text-sm" data-head-table={measure ? '' : undefined}>
        <colgroup><col className="w-[12%]" /><col className="w-[34%]" /><col className="w-[14%]" /><col className="w-[14%]" /><col className="w-[12%]" /><col className="w-[14%]" /></colgroup>
        <thead><tr>{['date', 'description', side === 'income' ? 'receipt_no' : 'voucher_no', 'amount', 'total', 'grand_total'].map(k => (
          <th key={k} className={`${cell} text-start font-normal`}>{t(`r3.cash.reg.col.${k}`)}</th>))}</tr></thead>
        <tbody>{items.map(row)}</tbody>
      </table>
    </div>
  )
}

export default function CashRegister({ data, sheetsRef, institution, range }) {
  const { t, i18n } = useTranslation()
  const locale = i18n.language   // the words and the digits follow the same language (D356 (9))
  const all = useMemo(() => ({ income: lines(data.income), expense: lines(data.expense) }), [data])
  const measureRef = useRef(null)
  const [pages, setPages] = useState(null)
  useLayoutEffect(() => {
    const box = measureRef.current
    const measure = () => {
      const heights = (side) => [...(box?.querySelectorAll(`[data-side="${side}"] tbody [data-line]`) ?? [])].map(el => el.getBoundingClientRect().height)
      const headOf = (side) => {
        const s = box?.querySelector(`[data-side="${side}"]`)
        const body = s?.querySelector('tbody')?.getBoundingClientRect().height ?? 0
        return (s?.getBoundingClientRect().height ?? 0) - body
      }
      const titleH = box?.querySelector('[data-title]')?.getBoundingClientRect().height ?? 0
      const head = Math.max(headOf('income'), headOf('expense'))
      setPages(paginate({ income: heights('income'), expense: heights('expense') }, { page: PAGE_PX - PAD_PX - titleH - RESERVE_PX, head }))
    }
    measure()
    // the Bangla font may arrive after the first paint and make rows taller: cut the pages again then (and on any later change)
    let live = true
    document.fonts?.ready?.then(() => { if (live) measure() })
    const watch = typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(() => measure())
    if (box && watch) watch.observe(box)
    return () => { live = false; watch?.disconnect() }
  }, [all, locale])

  const title = (
    <div className="mb-2 text-center" data-title>
      {institution && <p className="font-medium">{institution}</p>}
      <p className="text-sm">{t('r3.cash.reg.title', { from: day(range.from, locale), to: day(range.to, locale) })}</p>
    </div>
  )
  return (
    <div className="min-w-0">
      {/* the A4 measuring box sits in a zero-size clipped holder, so it never makes the page wider than a phone screen */}
      <div className="relative h-0 overflow-hidden">
      <div ref={measureRef} aria-hidden="true" className="cashbook-measure pointer-events-none invisible absolute top-0 w-[210mm] p-[10mm]">
        {title}
        <Table side="income" items={all.income} t={t} locale={locale} measure />
        <Table side="expense" items={all.expense} t={t} locale={locale} measure />
      </div>
      </div>
      <div className="overflow-x-auto">
        <div ref={sheetsRef} className="cashbook-print flex flex-col gap-4" data-testid="cash-register" data-pages={pages?.length ?? 0}>
          {(pages ?? []).map((p, i) => (
            <div key={i} className="qb-page cashbook-page h-[297mm] w-[210mm] shrink-0 overflow-hidden border border-line bg-surface p-[10mm] text-content [-webkit-print-color-adjust:exact] [print-color-adjust:exact]">
              {title}
              {p.parts.map(part => <Table key={part.side} side={part.side} items={all[part.side].slice(part.from, part.to)} t={t} locale={locale} />)}
              {pages.length > 1 && <p className="mt-2 text-center text-xs text-content-muted">{digits(`${i + 1} / ${pages.length}`, locale)}</p>}
            </div>
          ))}
        </div>
      </div>
    </div>
  )
}
