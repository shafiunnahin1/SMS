// D364 GAL.1: a chosen photo is turned upright and shrunk in the browser (a phone photo of several MB becomes a few hundred KB), so
// many photos upload quickly. If the browser cannot read it, the file goes as it is and the server decides.
export async function shrinkImage(file, side = 1600) {
  if (typeof createImageBitmap !== 'function') return file
  let bmp
  try { bmp = await createImageBitmap(file, { imageOrientation: 'from-image' }) } catch { return file }
  try {
    const k = Math.min(1, side / Math.max(bmp.width, bmp.height))
    const c = document.createElement('canvas')
    c.width = Math.max(1, Math.round(bmp.width * k)); c.height = Math.max(1, Math.round(bmp.height * k))
    const x = c.getContext('2d')
    x.fillStyle = 'white'; x.fillRect(0, 0, c.width, c.height)
    x.drawImage(bmp, 0, 0, c.width, c.height)
    const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.88))
    return blob ? new File([blob], 'photo.jpg', { type: 'image/jpeg' }) : file
  } finally { bmp.close?.() }
}
