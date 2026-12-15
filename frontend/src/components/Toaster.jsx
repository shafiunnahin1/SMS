import { useEffect, useRef } from 'react'
import { useUiStore } from '../store/uiStore'
import Swal, { swalBase, isRtl } from '../lib/swal'

const ICON = { success: 'success', error: 'error', warning: 'warning', info: 'info' }

// D339 SWA.1: the short messages ("Saved", an error) are SweetAlert2 toasts in a corner; they go by themselves. SweetAlert2 shows one
// popup at a time, so a toast waits while a confirm popup is open and is shown when it closes (the newest one wins).
export default function Toaster() {
  const { toasts, confirmModal } = useUiStore()
  const shown = useRef(0)
  useEffect(() => {
    const next = toasts.at(-1)
    if (!next || next.id <= shown.current) return
    if (confirmModal || (Swal.isVisible() && !Swal.getPopup()?.classList.contains('swal2-toast'))) return
    shown.current = next.id
    const base = swalBase()
    Swal.fire({
      ...base,
      toast: true,
      position: isRtl() ? 'bottom-start' : 'bottom-end',
      icon: ICON[next.type] ?? 'info',
      title: next.message,
      showConfirmButton: false,
      showCloseButton: true,
      timer: 4000,
      customClass: { ...base.customClass, title: 'text-sm text-content' },
      didRender: (popup) => { popup.setAttribute('role', next.type === 'error' ? 'alert' : 'status'); popup.setAttribute('dir', isRtl() ? 'rtl' : 'ltr') },
    })
  }, [toasts, confirmModal])
  return null
}
