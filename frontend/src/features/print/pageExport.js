import { buildPdf, paperDrawer } from '../qb/paperImage'
import { save } from '../cashbook/cashbookExport'

// D360 MENU.2: any page as A4 sheets - the institution name, the page title and the date on top, then what the page shows
// (buttons, inputs' arrows and anything marked data-noprint left out). The same in-browser drawing the question paper, the fee
// receipt and the cash book use; no new package (G7). Each cut falls between two table rows or two lines of text, never through one.
const jpeg = (canvas) => new Promise((resolve, reject) => canvas.toBlob(b => (b ? resolve(b) : reject(new Error('jpg'))), 'image/jpeg', 0.92))
const A4_PX = 794   // 210 mm at 96 dpi

// a copy of a page keeps the controls' first values, not what the person chose: each select, input and textarea becomes plain
// text of its current value (a tick box a ☑ / ☐ mark), taken from the page itself
const FIELDS = 'select, input, textarea'
function frozen(area, copy) {
  const live = [...area.querySelectorAll(FIELDS)]
  ;[...copy.querySelectorAll(FIELDS)].forEach((el, i) => {
    const from = live[i]
    if (!from) return
    const type = (from.getAttribute('type') || '').toLowerCase()
    if (['hidden', 'file', 'button', 'submit', 'reset'].includes(type)) { el.remove(); return }
    const text = from.tagName === 'SELECT' ? [...from.selectedOptions].map(o => o.textContent).join(', ')
      : ['checkbox', 'radio'].includes(type) ? (from.checked ? '☑' : '☐')
      : type === 'password' ? '' : from.value
    const span = document.createElement('span')
    span.textContent = text
    Object.assign(span.style, { display: 'inline-block', minWidth: '1em', padding: '2px 4px', borderBottom: from.tagName === 'SELECT' || ['checkbox', 'radio'].includes(type) ? '0' : '1px dotted gray', whiteSpace: from.tagName === 'TEXTAREA' ? 'pre-wrap' : 'normal' })
    el.replaceWith(span)
  })
}

/** an A4-wide copy of the page with the heading on top, in an off-screen holder (the caller removes the holder) */
export function sheetOf(area, { institution = '', title = '', date = '' } = {}) {
  // the holder sits off screen; the sheet inside stays in normal flow, so its drawn copy does not carry the off-screen position
  const holder = document.createElement('div')
  holder.setAttribute('aria-hidden', 'true')
  Object.assign(holder.style, { position: 'fixed', top: '0', insetInlineStart: '-20000px' })
  const wrap = document.createElement('div')
  Object.assign(wrap.style, { width: `${A4_PX}px`, padding: '38px', background: 'white', color: 'black', boxSizing: 'border-box' })
  const head = document.createElement('div')
  Object.assign(head.style, { textAlign: 'center', borderBottom: '1px solid black', paddingBottom: '8px', marginBottom: '12px' })   // a printed sheet is black on white
  head.innerHTML = '<div style="font-size:18px;font-weight:700"></div><div style="font-size:15px"></div><div style="font-size:12px"></div>'
  head.children[0].textContent = institution
  head.children[1].textContent = title
  head.children[2].textContent = date
  const body = area.cloneNode(true)
  frozen(area, body)
  // D360 fix: a paper is A4 wide, so a list always prints as its table, never as the phone's cards (whatever the screen width),
  // and a button inside a table cell (a name that opens the record) keeps its text
  body.querySelectorAll('[data-print-cards]').forEach(el => el.remove())
  body.querySelectorAll('[data-print-table]').forEach(el => { el.classList.remove('hidden'); el.style.display = 'block' })
  body.querySelectorAll('[data-print-table] td button').forEach(el => {
    const span = document.createElement('span'); span.textContent = el.textContent; el.replaceWith(span)
  })
  body.querySelectorAll('button, [data-noprint], [role="tablist"], input[type="file"]').forEach(el => el.remove())
  // owner 2026-12-25: every table on paper has a black 1px line around it and around each cell (a receipt keeps its own design)
  body.querySelectorAll('table').forEach(t => {
    if (t.closest('.receipt-print')) return
    t.style.borderCollapse = 'collapse'
    t.querySelectorAll('tr').forEach(el => { el.style.border = '0' })
    ;[t, ...t.querySelectorAll('th, td')].forEach(el => { el.style.border = '1px solid black' })
  })
  wrap.append(head, body)
  holder.appendChild(wrap)
  document.body.appendChild(holder)
  return wrap
}

// a long list is drawn in bands of a few A4 pages (a single canvas over the browser's size limit comes out blank, without an
// error); each band is cut into pages between rows, and the next band starts where the last whole page ended (D360 fix)
export const BAND_PAGES = 4
const MARGIN = 38   // CSS px, the sheet's own side padding
export const JPG_MAX_PIXELS = 16_000_000
/** each table's place in the sheet (CSS px from its top): the table and its header row */
export function tableSpans(wrap) {
  const base = wrap.getBoundingClientRect().top
  return [...wrap.querySelectorAll('table')].map(t => {
    const head = t.tHead?.getBoundingClientRect()
    const r = t.getBoundingClientRect()
    return { top: r.top - base, bottom: r.bottom - base, headTop: head ? head.top - base : null, headBottom: head ? head.bottom - base : null }
  }).filter(t => t.headTop !== null && t.headBottom > t.headTop)
}

/** the table whose rows go on past a page start at `y` (so the new page repeats its header), or null */
export function tableAt(spans, y) {
  return spans.find(t => y >= t.headBottom - 1 && y < t.bottom - 2) ?? null
}

/** what a page may not cut through (CSS px from the sheet's top): `rows` = whole table rows (a caption and header stay with the first row, cells
 *  joined over rows stay together), `lines` = single lines of text and pictures. Measured from the page itself, not from the drawn
 *  picture: a list inside a bordered box or on a coloured row has no all-white line to look for (D360 fix 8) */
export function solidParts(wrap) {
  const base = wrap.getBoundingClientRect().top
  const span = (r) => ({ top: r.top - base, bottom: r.bottom - base })
  const rows = [...wrap.querySelectorAll('tr, td[rowspan], th[rowspan]')].map(el => span(el.getBoundingClientRect()))
  wrap.querySelectorAll('table').forEach(t => {
    const next = t.tBodies[0]?.rows[0]
    if (t.tHead && next) rows.push({ top: span((t.caption ?? t.tHead).getBoundingClientRect()).top, bottom: span(next.getBoundingClientRect()).bottom })
  })
  const lines = [...wrap.querySelectorAll('img, svg, canvas')].map(el => span(el.getBoundingClientRect()))
  const texts = document.createTreeWalker(wrap, NodeFilter.SHOW_TEXT)
  const range = document.createRange()
  while (texts.nextNode()) {
    if (!texts.currentNode.nodeValue.trim()) continue
    range.selectNodeContents(texts.currentNode)
    for (const r of range.getClientRects?.() ?? []) lines.push(span(r))
  }
  const real = (list) => list.filter(p => p.bottom > p.top)
  return { rows: real(rows), lines: real(lines) }
}

/** the lowest place in (from, to] that cuts through nothing; a row taller than that stretch is cut between its lines of text */
export function safeCut({ rows, lines }, from, to) {
  for (const parts of [[...rows, ...lines], lines]) {
    let y = to
    for (let hit = true; hit && y > from;) {
      hit = false
      for (const p of parts) if (p.top < y - 0.5 && p.bottom > y + 0.5) { y = p.top; hit = true }
    }
    if (y > from) return y
  }
  return to
}

async function pagesOf(area, meta, maxPixels = Infinity) {
  const wrap = sheetOf(area, meta)
  try {
    if (A4_PX * 2 * Math.ceil(wrap.scrollHeight) * 2 > maxPixels) throw new Error('too_long')   // known before any drawing
    const pageCss = Math.floor(A4_PX * 297 / 210)
    let total = 0, spans = [], solid = null   // read from the copy that is drawn, so they fit the picture
    const draw = await paperDrawer(wrap, copy => { total = Math.ceil(copy.scrollHeight); spans = tableSpans(copy); solid = solidParts(copy) })
    const heads = new Map()   // a table's header row, drawn once, put on top of every page its rows continue on
    const headOf = async (t) => {
      if (!heads.has(t)) heads.set(t, await draw(2, { offset: t.headTop, height: t.headBottom - t.headTop }))
      return heads.get(t)
    }
    const pages = []
    const pageHeight = pageCss * 2
    let offset = 0
    let first = true
    while (offset < total) {
      const band = Math.min(total - offset, pageCss * BAND_PAGES)
      const last = offset + band >= total
      const canvas = await draw(2, { offset, height: band })
      let top = 0
      while (top < canvas.height) {
        const at = offset + top / 2
        if (!first && at >= total - MARGIN - 1) break   // only the sheet's bottom padding is left: no page for it
        const table = first ? null : tableAt(spans, at)
        const head = table ? await headOf(table) : null
        // a blank edge top and bottom of every page, as on paper (page 1's top already has the sheet's own padding)
        const lead = first ? 0 : MARGIN * 2
        const room = pageHeight - lead - MARGIN * 2 - (head?.height ?? 0)
        const left = canvas.height - top
        if (left <= room && !last) break   // the rest goes to the next band
        const end = left <= room ? canvas.height : Math.floor((safeCut(solid, at + room * 0.375, at + room / 2) - offset) * 2)
        const page = document.createElement('canvas')
        page.width = canvas.width
        page.height = pageHeight
        const p = page.getContext('2d')
        p.fillStyle = 'white'
        p.fillRect(0, 0, page.width, page.height)
        if (head) p.drawImage(head, 0, lead)
        p.drawImage(canvas, 0, top, canvas.width, end - top, 0, lead + (head?.height ?? 0), canvas.width, end - top)
        pages.push(page)
        top = end
        first = false
      }
      if (last) break
      offset += top / 2
    }
    return pages
  } finally { wrap.parentElement?.remove() }
}

export async function pagePdf(area, meta) {
  const pages = []
  for (const c of await pagesOf(area, meta)) pages.push({ bytes: new Uint8Array(await (await jpeg(c)).arrayBuffer()), width: c.width, height: c.height })
  return new Blob([buildPdf(pages, 'A4', 'portrait')], { type: 'application/pdf' })
}

export async function pageJpg(area, meta) {
  const list = await pagesOf(area, meta, JPG_MAX_PIXELS)
  const gap = Math.max(12, Math.round((list[0]?.width ?? 0) * 0.03))
  const width = Math.max(1, ...list.map(c => c.width))
  const height = Math.max(1, list.reduce((h, c) => h + c.height, 0) + gap * Math.max(0, list.length - 1))
  // one picture of every page: past the size a phone can draw it would come out blank, so say so instead (D360 fix)
  if (width * height > JPG_MAX_PIXELS) throw new Error('too_long')
  const sheet = document.createElement('canvas')
  sheet.width = width
  sheet.height = height
  const ctx = sheet.getContext('2d')
  ctx.fillStyle = 'white'
  ctx.fillRect(0, 0, sheet.width, sheet.height)
  let y = 0
  list.forEach(c => { ctx.drawImage(c, 0, y); y += c.height + gap })
  return jpeg(sheet)
}

/** the share sheet with the PDF; false when the browser cannot share files (the caller then downloads it) */
export async function sharePage(area, meta, name) {
  const file = new File([await pagePdf(area, meta)], `${name}.pdf`, { type: 'application/pdf' })
  if (!navigator.canShare?.({ files: [file] })) return false
  try { await navigator.share({ files: [file], title: name }) } catch { /* the person closed the share sheet */ }
  return true
}

export { save }
