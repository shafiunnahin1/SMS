import { buildPdf, paperCanvas } from '../qb/paperImage'

// D356 (6) CASH.1: the register pages (.qb-page) as a PDF (one A4 page each) or one JPG (pages stacked), and the phone's share
// sheet - the same in-browser drawing the question paper and the fee receipt use; no new package (G7)
const jpeg = (canvas) => new Promise((resolve, reject) => canvas.toBlob(b => (b ? resolve(b) : reject(new Error('jpg'))), 'image/jpeg', 0.92))

async function canvases(sheets) {
  const out = []
  for (const page of sheets.querySelectorAll('.qb-page')) out.push(await paperCanvas(page, 2))
  return out
}

export async function registerPdf(sheets) {
  const pages = []
  for (const c of await canvases(sheets)) pages.push({ bytes: new Uint8Array(await (await jpeg(c)).arrayBuffer()), width: c.width, height: c.height })
  return new Blob([buildPdf(pages, 'A4', 'portrait')], { type: 'application/pdf' })
}

export async function registerJpg(sheets) {
  const list = await canvases(sheets)
  const gap = Math.max(12, Math.round((list[0]?.width ?? 0) * 0.03))
  const sheet = document.createElement('canvas')
  sheet.width = Math.max(1, ...list.map(c => c.width))
  sheet.height = Math.max(1, list.reduce((h, c) => h + c.height, 0) + gap * Math.max(0, list.length - 1))
  const ctx = sheet.getContext('2d')
  ctx.fillStyle = 'white'
  ctx.fillRect(0, 0, sheet.width, sheet.height)
  let y = 0
  list.forEach(c => { ctx.drawImage(c, 0, y); y += c.height + gap })
  return jpeg(sheet)
}

export function save(blob, filename) {
  const href = URL.createObjectURL(blob)
  const a = Object.assign(document.createElement('a'), { href, download: filename })
  document.body.appendChild(a); a.click(); a.remove()
  setTimeout(() => URL.revokeObjectURL(href), 10000)
}

/** the share sheet with the PDF; false when the browser cannot share files (the caller then downloads it) */
export async function shareRegister(sheets, name) {
  const file = new File([await registerPdf(sheets)], `${name}.pdf`, { type: 'application/pdf' })
  if (!navigator.canShare?.({ files: [file] })) return false
  try { await navigator.share({ files: [file], title: name }) } catch { /* the person closed the share sheet */ }
  return true
}
