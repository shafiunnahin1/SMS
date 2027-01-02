// Owner request 2026-10-24: the print preview's "image" button saves the paper as a JPG without a new dependency (G7 - qbank's
// html2canvas is not an SMS package). The paper is copied with every element's computed style written inline, its pictures turned
// into data URLs, the screen-only controls (.qb-no-print) dropped; the copy goes into an SVG <foreignObject>, the browser draws that
// SVG on a canvas on white, and the canvas is saved as JPEG. An SVG drawn as an image cannot load fonts from the site, so the project's
// fonts (SolaimanLipi, Tinos; theme/tokens.css, D252) go into the SVG as data-URL @font-face rules (owner 2026-12-19: the JPG
// showed another Bangla font than the PDF and print).
import { plainly } from '../../theme/plainly'

const SKIP = new Set(['SCRIPT', 'STYLE', 'LINK', 'META'])
const PAPER_SIZES = {
  A4: { width: 210, height: 297, widthPt: 595.28, heightPt: 841.89 },
  A5: { width: 148, height: 210, widthPt: 419.53, heightPt: 595.28 },
  Letter: { width: 215.9, height: 279.4, widthPt: 612, heightPt: 792 },
  Legal: { width: 215.9, height: 355.6, widthPt: 612, heightPt: 1008 },
}

export function paperDimensions(size = 'A4', orientation = 'portrait') {
  const paper = PAPER_SIZES[size] ?? PAPER_SIZES.A4
  if (orientation === 'landscape') return { width: paper.height, height: paper.width, widthPt: paper.heightPt, heightPt: paper.widthPt }
  return paper
}

function inlineStyles(source, copy) {
  if (source.nodeType !== 1) return
  if (source.classList.contains('qb-no-print') || SKIP.has(source.tagName)) { copy.setAttribute('data-drop', ''); return }
  const computed = window.getComputedStyle(source)
  let css = ''
  for (let i = 0; i < computed.length; i += 1) {
    const prop = computed[i]
    css += `${prop}:${computed.getPropertyValue(prop)};`
  }
  if (source.classList.contains('qb-box')) css += 'box-shadow:none;resize:none;outline:none;'   // no selection ring or resize corner on the picture
  copy.setAttribute('style', css)
  copy.removeAttribute('class')
  copy.removeAttribute('contenteditable')
  const from = [...source.childNodes]
  const to = [...copy.childNodes]
  from.forEach((child, i) => inlineStyles(child, to[i]))
}

function questionRects(paper, scale) {
  const top = paper.getBoundingClientRect().top
  return [...paper.querySelectorAll('.qb-q')].map(question => {
    const rect = question.getBoundingClientRect()
    return { top: (rect.top - top) * scale, bottom: (rect.bottom - top) * scale }
  })
}

const asDataUrl = (blob) => new Promise((resolve, reject) => {
  const reader = new FileReader()
  reader.onload = () => resolve(String(reader.result))
  reader.onerror = reject
  reader.readAsDataURL(blob)
})

// the same faces as theme/tokens.css; fetched once per page load
const FONT_FACES = [
  ['SolaimanLipi', '/fonts/SolaimanLipi.ttf', 'truetype', '100 500', 'normal', 'U+0964-0965, U+0980-09FE, U+200C-200D, U+25CC'],
  ['SolaimanLipi', '/fonts/SolaimanLipi-Bold.ttf', 'truetype', '600 900', 'normal', 'U+0964-0965, U+0980-09FE, U+200C-200D, U+25CC'],
  ['Tinos', '/fonts/tinos-latin-400-normal.woff2', 'woff2', '400', 'normal'],
  ['Tinos', '/fonts/tinos-latin-400-italic.woff2', 'woff2', '400', 'italic'],
  ['Tinos', '/fonts/tinos-latin-700-normal.woff2', 'woff2', '500 900', 'normal'],
  ['Tinos', '/fonts/tinos-latin-700-italic.woff2', 'woff2', '500 900', 'italic'],
]
let fontCss = null
export function embeddedFontCss() {
  fontCss ??= Promise.all(FONT_FACES.map(async ([family, url, format, weight, style, range]) => {
    try {
      const data = await asDataUrl(await (await fetch(url)).blob())
      return `@font-face{font-family:'${family}';src:url(${data}) format('${format}');font-weight:${weight};font-style:${style};${range ? `unicode-range:${range};` : ''}}`
    } catch { return '' }   // a missing file: that face falls back as before
  })).then(rules => rules.join(''))
  return fontCss
}

async function inlineImages(copy) {
  await Promise.all([...copy.querySelectorAll('img')].map(async (img) => {
    const src = img.getAttribute('src') ?? ''
    if (!src || src.startsWith('data:')) return
    try { img.setAttribute('src', await asDataUrl(await (await fetch(src, { credentials: 'include' })).blob())) } catch { img.remove() }
  }))
}

/** draws the paper element on a canvas (white background, `scale` x its size) */
/** a drawer for a paper: the copy with inlined styles, images and fonts is made once; each call draws the whole paper, or with
 * `part` = { offset, height } (CSS px) only that band - one canvas holds only so many pixels, so a long list is drawn band by
 * band (D360 fix). `measure` is given the laid-out copy: a table can be drawn a little taller than on the page (about 1px a row), so
 * places in the picture, and its whole height, are read from the copy, or a long list loses its last rows (D360 fix 8) */
export async function paperDrawer(paper, measure = null) {
  const rect = paper.getBoundingClientRect()
  const width = Math.ceil(rect.width)
  let full = Math.ceil(paper.scrollHeight)
  const copy = paper.cloneNode(true)
  plainly(() => inlineStyles(paper, copy))
  copy.querySelectorAll('[data-drop]').forEach(el => el.remove())   // the screen-only controls (grips, edit buttons, the drag ghost)
  copy.style.margin = '0'
  copy.style.minHeight = '0'
  copy.style.boxShadow = 'none'
  copy.style.border = '0'
  copy.style.borderRadius = '0'
  copy.style.width = `${width}px`
  copy.setAttribute('xmlns', 'http://www.w3.org/1999/xhtml')
  await inlineImages(copy)
  const css = await embeddedFontCss()
  if (css) { const style = document.createElement('style'); style.textContent = css; copy.insertBefore(style, copy.firstChild) }
  if (measure) {
    // a table and the boxes around it take their own height again: the written-out heights would leave the box shorter than its rows
    copy.querySelectorAll('table').forEach(t => {
      const boxes = [t, ...t.querySelectorAll('thead, tbody, tfoot, tr, th, td')]
      for (let box = t.parentElement; box; box = box === copy ? null : box.parentElement) boxes.push(box)
      boxes.forEach(el => { el.style.height = 'auto'; el.style.blockSize = 'auto' })
    })
    const holder = document.createElement('div')
    Object.assign(holder.style, { position: 'fixed', top: '0', insetInlineStart: '-20000px' })
    holder.appendChild(copy)
    document.body.appendChild(holder)
    try { full = Math.ceil(copy.scrollHeight); measure(copy) } finally { copy.remove(); holder.remove() }
  }
  const xhtml = new XMLSerializer().serializeToString(copy)
  const picture = async (height, body) => {
    const svg = `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}"><foreignObject x="0" y="0" width="100%" height="100%">${body}</foreignObject></svg>`
    const image = new Image()
    image.src = `data:image/svg+xml;charset=utf-8,${encodeURIComponent(svg)}`
    await image.decode()
    return image
  }
  // the first picture of a paper can come out before its embedded fonts are ready (text missing); a small warm-up picture
  // lets the fonts load first
  await picture(Math.min(full, 200), xhtml)
  await new Promise(r => setTimeout(r, 100))
  // the whole paper is read into one picture once; each band is only that picture drawn moved up, so a long list is not
  // read again for every band (the canvas, not the picture, is what has a size limit)
  const image = await picture(full, xhtml)
  return async (scale = 2, part = null) => {
    const height = part ? Math.ceil(part.height) : full
    const canvas = document.createElement('canvas')
    canvas.width = width * scale
    canvas.height = height * scale
    const ctx = canvas.getContext('2d')
    ctx.fillStyle = 'white'
    ctx.fillRect(0, 0, canvas.width, canvas.height)
    ctx.scale(scale, scale)
    ctx.drawImage(image, 0, -(part?.offset ?? 0))
    return canvas
  }
}

export async function paperCanvas(paper, scale = 2) {
  return (await paperDrawer(paper))(scale)
}

const jpegBlob = (canvas) => new Promise((resolve, reject) => canvas.toBlob(b => (b ? resolve(b) : reject(new Error('jpg'))), 'image/jpeg', 0.92))

function save(blob, filename) {
  const href = URL.createObjectURL(blob)
  const a = Object.assign(document.createElement('a'), { href, download: filename })
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(href), 10000)
}

// D179 (5): the preview lays the paper out into real pages (.qb-page); each one is drawn on its own, so the PDF and the picture hold
// exactly the pages seen in the preview. A paper without pages (older markup) is still cut from one tall canvas.
const realPages = (paper) => [...(paper?.querySelectorAll?.('.qb-page') ?? [])]

async function pageCanvases(paper, scale) {
  const canvases = []
  for (const page of realPages(paper)) canvases.push(await paperCanvas(page, scale))
  return canvases
}

/** saves the paper pages as one vertically stacked `filename` (JPEG) */
export async function downloadPaperJpg(paper, filename = 'question-paper.jpg', size = 'A4', orientation = 'portrait') {
  const scale = 2
  if (realPages(paper).length) {
    const canvases = await pageCanvases(paper, scale)
    const gap = Math.max(12, Math.round(canvases[0].width * 0.03))
    const sheet = document.createElement('canvas')
    sheet.width = Math.max(...canvases.map(c => c.width))
    sheet.height = canvases.reduce((h, c) => h + c.height, 0) + gap * (canvases.length - 1)
    const ctx = sheet.getContext('2d')
    ctx.fillStyle = 'white'
    ctx.fillRect(0, 0, sheet.width, sheet.height)
    let y = 0
    canvases.forEach(c => { ctx.drawImage(c, 0, y); y += c.height + gap })
    save(await jpegBlob(sheet), filename)
    return
  }
  const canvas = await paperCanvas(paper, scale)
  const { width, height } = paperDimensions(size, orientation)
  const pageHeight = Math.floor(canvas.width * height / width)
  const rects = questionRects(paper, canvas.width / paper.getBoundingClientRect().width)
  const slices = pageSlices(canvas, (from, to) => questionSafeCut(rects, from, to), size, orientation)
  const gap = Math.max(12, Math.round(canvas.width * 0.03))
  const pages = document.createElement('canvas')
  pages.width = canvas.width
  pages.height = pageHeight * slices.length + gap * Math.max(0, slices.length - 1)
  const pageContext = pages.getContext('2d')
  pageContext.fillStyle = 'white'
  pageContext.fillRect(0, 0, pages.width, pages.height)
  slices.forEach((slice, index) => pageContext.drawImage(canvas, 0, slice.top, canvas.width, slice.height, 0, index * (pageHeight + gap), canvas.width, slice.height))
  save(await jpegBlob(pages), filename)
}

// Owner request 2026-10-24: the PDF button downloads a PDF file (the print dialog is only the print button's). The paper's canvas is
// cut into A4 pages - each cut falls between two questions, so none is split - and every page is one JPEG
// in a small hand-written PDF (DCTDecode image per page); no PDF library is needed (G7).

export function questionSafeCut(questionRects, from, to) {
  const candidates = new Set()
  questionRects.forEach(({ top, bottom }) => {
    if (top >= from && top <= to) candidates.add(Math.ceil(top))
    if (bottom >= from && bottom <= to) candidates.add(Math.floor(bottom))
  })
  return [...candidates].filter(y => !questionRects.some(rect => rect.top < y && rect.bottom > y)).sort((a, b) => b - a)[0] ?? to
}

/** A4 page slices of a canvas: [{ top, height }] in canvas pixels */
export function pageSlices(canvas, cut = (from, to) => to, size = 'A4', orientation = 'portrait') {
  const { width, height } = paperDimensions(size, orientation)
  const pageHeight = Math.floor(canvas.width * height / width)
  const slices = []
  let top = 0
  while (top < canvas.height) {
    let end = Math.min(canvas.height, top + pageHeight)
    if (end < canvas.height) end = cut(top + Math.floor(pageHeight * 0.75), end)
    slices.push({ top, height: end - top })
    top = end
  }
  return slices
}

/** a PDF (A4 pages, each one full-width JPEG placed at the top) from JPEG pages [{ bytes: Uint8Array, width, height }] */
export function buildPdf(pages, size = 'A4', orientation = 'portrait') {
  const { widthPt: W, heightPt: H } = paperDimensions(size, orientation)
  const enc = new TextEncoder()
  const parts = []
  const offsets = []
  let length = 0
  const push = (chunk) => { const b = typeof chunk === 'string' ? enc.encode(chunk) : chunk; parts.push(b); length += b.length }
  const object = (n, body, stream) => {
    offsets[n] = length
    push(`${n} 0 obj\n${body}\n`)
    if (stream) { push('stream\n'); push(stream); push('\nendstream\n') }
    push('endobj\n')
  }
  push('%PDF-1.4\n%\xE2\xE3\xCF\xD3\n')
  const kids = pages.map((_, i) => `${3 + i * 3} 0 R`).join(' ')
  object(1, '<< /Type /Catalog /Pages 2 0 R >>')
  object(2, `<< /Type /Pages /Kids [${kids}] /Count ${pages.length} >>`)
  pages.forEach((page, i) => {
    const n = 3 + i * 3
    const drawn = (page.height / page.width) * W
    const content = enc.encode(`q ${W.toFixed(2)} 0 0 ${drawn.toFixed(2)} 0 ${(H - drawn).toFixed(2)} cm /Im0 Do Q`)
    object(n, `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${W} ${H}] /Resources << /XObject << /Im0 ${n + 2} 0 R >> >> /Contents ${n + 1} 0 R >>`)
    object(n + 1, `<< /Length ${content.length} >>`, content)
    object(n + 2, `<< /Type /XObject /Subtype /Image /Width ${page.width} /Height ${page.height} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${page.bytes.length} >>`, page.bytes)
  })
  const count = 3 + pages.length * 3
  const xref = length
  push(`xref\n0 ${count}\n0000000000 65535 f \n`)
  for (let n = 1; n < count; n += 1) push(`${String(offsets[n]).padStart(10, '0')} 00000 n \n`)
  push(`trailer\n<< /Size ${count} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`)
  const out = new Uint8Array(length)
  let at = 0
  parts.forEach(b => { out.set(b, at); at += b.length })
  return out
}

/** saves the paper as `filename` (PDF, A4 pages) */
export async function downloadPaperPdf(paper, filename = 'question-paper.pdf', size = 'A4', orientation = 'portrait') {
  const scale = 2
  if (realPages(paper).length) {
    const pages = []
    for (const c of await pageCanvases(paper, scale)) pages.push({ bytes: new Uint8Array(await (await jpegBlob(c)).arrayBuffer()), width: c.width, height: c.height })
    save(new Blob([buildPdf(pages, size, orientation)], { type: 'application/pdf' }), filename)
    return
  }
  const canvas = await paperCanvas(paper, scale)
  const rects = questionRects(paper, canvas.width / paper.getBoundingClientRect().width)
  const pages = []
  for (const slice of pageSlices(canvas, (from, to) => questionSafeCut(rects, from, to), size, orientation)) {
    const page = document.createElement('canvas')
    page.width = canvas.width
    page.height = slice.height
    const pctx = page.getContext('2d')
    pctx.fillStyle = 'white'
    pctx.fillRect(0, 0, page.width, page.height)
    pctx.drawImage(canvas, 0, slice.top, canvas.width, slice.height, 0, 0, canvas.width, slice.height)
    pages.push({ bytes: new Uint8Array(await (await jpegBlob(page)).arrayBuffer()), width: page.width, height: page.height })
  }
  save(new Blob([buildPdf(pages, size, orientation)], { type: 'application/pdf' }), filename)
}
