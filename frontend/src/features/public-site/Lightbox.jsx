import { useEffect, useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { X } from 'lucide-react'
import DirIcon from '../../components/DirIcon'
import { useLocale } from '../../ui/I18nProvider'
import { digits } from '../../features/cashbook/register'

// D364 GAL.1: one photo at a time over the page. Arrow keys follow the reading direction (mirrored in RTL), Esc closes, Tab stays
// inside, and focus goes back to where it was.
export default function Lightbox({ items, index, onIndex, onClose }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const box = useRef(null)
  const live = useRef()
  useEffect(() => { live.current = { index, count: items.length, onIndex, onClose } })
  useEffect(() => {
    const before = document.activeElement
    const overflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'
    box.current?.focus()
    const onKey = (e) => {
      const { index: at, count, onIndex: go, onClose: close } = live.current
      const rtl = document.documentElement.dir === 'rtl'
      const arrow = e.key.match(/^Arrow(Left|Right)$/)?.[1]
      if (e.key === 'Escape') close()
      else if (arrow) go((at + ((arrow === 'Right') === rtl ? -1 : 1) + count) % count)
      else if (e.key === 'Tab') {
        const all = [...box.current.querySelectorAll('button')]
        const edge = e.shiftKey ? all[0] : all[all.length - 1]
        if (document.activeElement === edge || document.activeElement === box.current) { e.preventDefault(); (e.shiftKey ? all[all.length - 1] : all[0]).focus() }
      }
    }
    document.addEventListener('keydown', onKey)
    return () => { document.removeEventListener('keydown', onKey); document.body.style.overflow = overflow; before?.focus?.() }
  }, [])
  const item = items[index]
  if (!item) return null
  const btn = 'inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-full bg-surface text-content'
  const many = items.length > 1
  return (
    <div ref={box} role="dialog" aria-modal="true" aria-label={item.caption || t('gallery.photo')} tabIndex={-1} data-testid="lightbox"
      className="fixed inset-0 z-50 flex flex-col bg-black/90 p-3 outline-none" onClick={e => e.target === e.currentTarget && onClose()}>
      <div className="flex items-center justify-between text-sm text-white">
        <span aria-live="polite">{digits(index + 1, locale)} / {digits(items.length, locale)}</span>
        <button type="button" className={btn} onClick={onClose} aria-label={t('common.close')}><X aria-hidden="true" className="h-5 w-5" /></button>
      </div>
      <div className="relative flex min-h-0 flex-1 items-center justify-center" onClick={e => e.target === e.currentTarget && onClose()}>
        {many && <button type="button" className={`${btn} absolute start-0 z-10`} onClick={() => onIndex((index - 1 + items.length) % items.length)} aria-label={t('gallery.prev')}><DirIcon icon="prev" className="h-6 w-6" /></button>}
        <img key={item.id} src={item.url} alt={item.caption || t('gallery.photo')} className="max-h-full max-w-full object-contain" />
        {many && <button type="button" className={`${btn} absolute end-0 z-10`} onClick={() => onIndex((index + 1) % items.length)} aria-label={t('gallery.next')}><DirIcon icon="next" className="h-6 w-6" /></button>}
      </div>
      {item.caption && <p className="pt-2 text-center text-white" dir="auto">{item.caption}</p>}
    </div>
  )
}
