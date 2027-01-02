import api from '../../api/axios'

// D394 (3) UPL.3: a pasted link becomes a file; our server fetches it, keeps nothing and checks the address (LinkFileController)
export const LINK_MAX_MB = 20
const KINDS = { 'image/jpeg': 'jpg', '.jpg': 'jpg', '.jpeg': 'jpg', 'image/png': 'png', '.png': 'png', 'image/webp': 'webp', '.webp': 'webp', 'image/gif': 'gif', '.gif': 'gif',
  'image/heic': 'heic', '.heic': 'heic', 'application/pdf': 'pdf', '.pdf': 'pdf', '.xlsx': 'xlsx', '.zip': 'zip', 'application/zip': 'zip', '.json': 'json', 'application/json': 'json',
  '.csv': 'csv', '.txt': 'txt', '.toon': 'toon' }

/** "image/*,.pdf" -> the types to ask the server for; [] = nothing a link may bring here */
export const linkTypes = (accept) => [...new Set((accept ?? '').split(',').map(x => x.trim().toLowerCase()).flatMap(x => (x === 'image/*' ? ['jpg', 'png', 'webp', 'gif'] : KINDS[x] ?? [])))]
/** the link when the text is one link and nothing else */
export const asLink = (text) => (/^https?:\/\/\S+$/i.test(text?.trim() ?? '') ? text.trim() : null)

/** the File, or an Error whose message tells the person why not */
export async function fetchLink(url, accept, maxSize, signal) {
  try {
    const r = await api.post('/uploads/from-link', { url, types: linkTypes(accept), max_mb: Math.max(1, Math.min(LINK_MAX_MB, Math.floor(maxSize ?? LINK_MAX_MB))) },
      { responseType: 'blob', timeout: 45000, signal })
    const name = decodeURIComponent(/filename\*=UTF-8''([^;]+)/i.exec(r.headers['content-disposition'] ?? '')?.[1] ?? 'file')
    return new File([r.data], name, { type: r.data.type || r.headers['content-type'] })
  } catch (e) {
    let said = null
    try { said = JSON.parse(await e.response.data.text()).message } catch { /* no answer of ours: the interceptor told it */ }
    throw new Error(said ?? '')
  }
}
