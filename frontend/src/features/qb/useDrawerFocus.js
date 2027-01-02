import { useEffect, useRef } from 'react'

/** While the filter drawer is open: the focus goes in and stays in, Esc closes it, and the focus goes back to the button that opened it */
export function useDrawerFocus(open, onClose) {
  const box = useRef(null)
  const close = useRef(onClose)
  useEffect(() => { close.current = onClose })
  useEffect(() => {
    if (!open) return undefined
    const before = document.activeElement
    const inside = () => [...(box.current?.querySelectorAll('button:not([disabled]), input:not([disabled]), select:not([disabled])') ?? [])]
    box.current?.querySelector('[data-action="close-filter"]')?.focus()
    const onKey = (e) => {
      if (e.key === 'Escape') close.current()
      if (e.key !== 'Tab') return
      const all = inside()
      if (e.shiftKey && document.activeElement === all[0]) { e.preventDefault(); all.at(-1).focus() }
      else if (!e.shiftKey && document.activeElement === all.at(-1)) { e.preventDefault(); all[0].focus() }
    }
    document.addEventListener('keydown', onKey)
    return () => { document.removeEventListener('keydown', onKey); before?.focus?.() }
  }, [open])
  return box
}
