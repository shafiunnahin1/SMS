import { useState } from 'react'
import api from '../api/axios'
import { useUiStore } from '../store/uiStore'
import i18n from '../i18n'

// A refused file (404 / 410 / 422) arrives as a JSON blob: show its message (the interceptor shows only 401/403/429/5xx)
// D352 RCP.1 (3): any other failure the interceptor leaves silent (another 4xx, a JSON refusal without a message, a page
// in place of the file) still tells the person, so a PDF button never just does nothing.
const failed = () => useUiStore.getState().addToast(i18n.t('errors.file_failed'), 'error')
const showRefusal = async (e) => {
  const status = e?.response?.status
  if (!e?.response || [401, 403, 419, 429].includes(status) || status >= 500) return   // the interceptor told them
  const data = e.response.data
  if (data instanceof Blob && [404, 410, 422].includes(status)) {
    try { const msg = JSON.parse(await data.text())?.message; if (msg) { useUiStore.getState().addToast(msg, 'error'); return } } catch { /* not JSON */ }
  }
  failed()
}
// a 200 whose body is a page or a JSON message, not the file
const notAFile = (blob) => /json|html/.test(blob?.type ?? '')

// docs/design/component-library.md "usePrint": axios blob → URL.createObjectURL → download (or open in a new tab to print)
export function usePrint() {
  const [loading, setLoading] = useState(false)
  const fetchBlob = async (url, params) => (await api.get(url, { params, responseType: 'blob' })).data
  const download = async (url, filename, params) => {
    setLoading(true)
    try {
      const blob = await fetchBlob(url, params)
      if (notAFile(blob)) { failed(); return }
      const href = URL.createObjectURL(blob)
      const a = Object.assign(document.createElement('a'), { href, download: filename })
      document.body.appendChild(a); a.click(); a.remove()
      setTimeout(() => URL.revokeObjectURL(href), 10000)
    } catch (e) { await showRefusal(e) } finally { setLoading(false) }
  }
  const preview = async (url, params) => {
    setLoading(true)
    const tab = window.open('', '_blank')
    try {
      const href = URL.createObjectURL(await fetchBlob(url, params))
      if (tab) tab.location.href = href; else window.location.assign(href)
    } catch (e) { tab?.close(); await showRefusal(e) } finally { setLoading(false) }
  }
  return { download, preview, loading }
}
