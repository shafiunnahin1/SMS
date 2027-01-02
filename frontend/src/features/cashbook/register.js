// D356 CASH.1: the cash book register after the owner sample - pure helpers (numbers in the chosen language, descriptions, A4 pages)

const BN = '০১২৩৪৫৬৭৮৯'

/** D356 (9): Bangla digits when the page is in Bangla, otherwise as given (this page only; elsewhere docs/I18N.md 3.4 keeps Latin) */
export const digits = (value, locale) => (locale === 'bn' ? String(value ?? '').replace(/[0-9]/g, d => BN[d]) : String(value ?? ''))

/** an amount as in the sample: no thousands separator, decimals only when not .00 */
export const amount = (value, locale) => digits(String(value ?? '0').replace(/\.00$/, ''), locale)

/** 2026-01-02 -> 02-01-2026 */
export const day = (ymd, locale) => digits(String(ymd).split('-').reverse().join('-'), locale)

const join = (parts, sep = ', ') => parts.filter(p => p !== null && p !== undefined && String(p).trim() !== '').join(sep)

/** the description of one row, composed in the chosen language from the parts the server returns */
export function describe(row, t, locale) {
  const s = row.student
  const who = s ? join([s.name, ...(s.place ? [s.place] : [join([s.class, s.section], ' '), s.group]), s.roll ? `${t('r3.cash.reg.roll')} ${digits(s.roll, locale)}` : null]) : null
  switch (row.kind) {
    case 'fee': return join([row.head, who], ': ')
    case 'cancelled': return join([t('r3.cash.reg.kind.cancelled'), row.head, who], ': ')
    case 'donation':
    case 'donation_reversal': return join([t(`r3.cash.reg.kind.${row.kind}`), join([row.head, row.donor ?? t('r3.cash.reg.anonymous')])], ': ')
    case 'store':
    case 'store_return': return join([t(`r3.cash.reg.kind.${row.kind}`), row.head], ': ')
    case 'settlement_in':
    case 'settlement_out': return join([t(`r3.cash.reg.kind.${row.kind}_${row.source}`), row.head], ': ')   // D357 period close
    default: return join([row.head, row.title], ': ')
  }
}

/** the receipt / voucher number column */
export const reference = (row, locale) => row.settlement ? '' : digits(row.kind === 'expense' ? `#${row.ref}` : row.ref, locale)

/**
 * D356 (6): A4 pages. `heights` holds the measured px of every table line of each side (in order: previous balance, then each
 * date's rows, its day total and its running total). Both tables share one page when everything fits; otherwise income takes
 * its own pages and expense starts on a new page. Every page repeats its table's caption and header row (`head`).
 * Returns [{ parts: [{ side, from, to }] }] with `to` exclusive.
 */
export function paginate({ income = [], expense = [] }, { page, head, gap = 0 }) {
  const sum = (a) => a.reduce((s, h) => s + h, 0)
  if (head * 2 + sum(income) + sum(expense) + gap <= page) {
    return [{ parts: [{ side: 'income', from: 0, to: income.length }, { side: 'expense', from: 0, to: expense.length }] }]
  }
  const pages = []
  for (const side of ['income', 'expense']) {
    const lines = side === 'income' ? income : expense
    let from = 0
    do {
      let used = head
      let to = from
      while (to < lines.length && (used + lines[to] <= page || to === from)) { used += lines[to]; to += 1 }
      pages.push({ parts: [{ side, from, to }] })
      from = to
    } while (from < lines.length)
  }
  return pages
}

/** the table lines of one side: previous balance, then per date its rows, the day total and the running total */
export function lines(side) {
  const out = [{ type: 'previous', value: side.previous }]
  for (const d of side.days) {
    d.rows.forEach(r => out.push({ type: 'row', row: r }))
    out.push({ type: 'day', date: d.date, value: d.total })
    out.push({ type: 'running', value: d.running })
  }
  return out
}

const paisa = (v) => {
  const s = String(v ?? '0').trim()
  const neg = s.startsWith('-')
  const [a, b = ''] = s.replace(/^-/, '').split('.')
  const p = Number(a || 0) * 100 + Number((b + '00').slice(0, 2))
  return neg ? -p : p
}

/** a - b on two decimal strings, in whole paisa (no float sums, G9) */
export function minus(a, b) {
  const p = paisa(a) - paisa(b)
  const abs = Math.abs(p)
  return `${p < 0 ? '-' : ''}${Math.floor(abs / 100)}.${String(abs % 100).padStart(2, '0')}`
}
