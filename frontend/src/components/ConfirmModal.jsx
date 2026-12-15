import { useEffect } from 'react'
import { useTranslation } from 'react-i18next'
import { useUiStore } from '../store/uiStore'
import Swal, { swalBase, swalButtons, isRtl } from '../lib/swal'

// docs/design/component-library.md "ConfirmModal": opened from anywhere with useUiStore().openConfirm({ title, description, type, onConfirm }).
// D339 SWA.1: drawn by SweetAlert2. One instance in App. Cancel is focused first (the safe choice), Esc and the backdrop close it,
// a dangerous action has a warning icon and a red button; the confirm button waits for onConfirm, then the popup closes.
export default function ConfirmModal() {
  const { t } = useTranslation()
  const { confirmModal: c, closeConfirm } = useUiStore()
  useEffect(() => {
    if (!c) return undefined
    const base = swalBase()
    let open = true
    const yes = c.confirmLabel ?? t('common.confirm')
    // the safe button must not read like the action: when the action itself is "Cancel" (a place, a receipt) it says "Close"
    const no = yes === t('common.cancel') ? t('common.close') : t('common.cancel')
    Swal.fire({
      ...base,
      title: c.title,
      text: c.description || undefined,
      icon: c.type === 'danger' ? 'warning' : 'question',
      showCancelButton: true,
      confirmButtonText: yes,
      cancelButtonText: no,
      focusCancel: true,
      reverseButtons: !isRtl(),
      showLoaderOnConfirm: true,
      allowOutsideClick: () => !Swal.isLoading(),
      allowEscapeKey: () => !Swal.isLoading(),
      keydownListenerCapture: true,          // Esc anywhere on the page, as before
      customClass: { ...base.customClass, title: 'text-lg font-semibold text-content', confirmButton: c.type === 'danger' ? swalButtons.danger : swalButtons.primary, cancelButton: swalButtons.secondary },
      didRender: (popup) => { popup.setAttribute('role', 'alertdialog'); popup.setAttribute('dir', isRtl() ? 'rtl' : 'ltr') },
      preConfirm: async () => { await c.onConfirm?.() },
    }).then(() => { open = false; closeConfirm() })
    return () => { if (open && Swal.isVisible()) Swal.close() }
  }, [c, closeConfirm, t])
  return null
}
