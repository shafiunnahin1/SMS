import { paperCanvas } from '../qb/paperImage'

// D324 FEE.4: the receipt as a JPG (download, or the phone's share sheet) without a new package (G7): the same SVG-foreignObject
// drawing the question paper uses (features/qb/paperImage.js). `.receipt-no-print` controls are left out of the picture.
const blobOf = (canvas) => new Promise((resolve, reject) => canvas.toBlob(b => (b ? resolve(b) : reject(new Error('jpg'))), 'image/jpeg', 0.92))

export async function receiptJpg(node) {
  const copy = node.cloneNode(true)
  copy.querySelectorAll('.receipt-no-print').forEach(el => el.remove())
  node.parentNode.insertBefore(copy, node.nextSibling)
  try { return await blobOf(await paperCanvas(copy, 2)) } finally { copy.remove() }
}

export async function downloadReceiptJpg(node, name) {
  const blob = await receiptJpg(node)
  const href = URL.createObjectURL(blob)
  const a = Object.assign(document.createElement('a'), { href, download: `${name}.jpg` })
  document.body.appendChild(a); a.click(); a.remove()
  setTimeout(() => URL.revokeObjectURL(href), 10000)
}

/** the phone's share sheet with the JPG; false when the browser cannot share files (the caller then downloads it) */
export async function shareReceiptJpg(node, name) {
  const file = new File([await receiptJpg(node)], `${name}.jpg`, { type: 'image/jpeg' })
  if (!navigator.canShare?.({ files: [file] })) return false
  try { await navigator.share({ files: [file], title: name }) } catch { /* the person closed the share sheet */ }
  return true
}
