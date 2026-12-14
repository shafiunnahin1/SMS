import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { Input } from '../../components/FormField'

export const LEVELS = ['district', 'upazila', 'union', 'village', 'area']

// D318 AFL.1: filter the student list by the present address, district > upazila > union > village > area. Each level is a
// dropdown with a search box (typing shortens the list); its options are the values already stored, under the levels picked above.
// A level opens once the level above it is picked; changing a level clears the ones below.
export default function AddressFilter({ value, onChange }) {
  const { t } = useTranslation()
  const set = (level, v) => {
    const next = {}
    for (const l of LEVELS) { if (l === level) { if (v) next[l] = v; break } if (value[l]) next[l] = value[l] }
    onChange(next)
  }
  return (
    <div className="grid gap-3 sm:col-span-4 sm:grid-cols-5" data-testid="address-filter">
      {LEVELS.map((level, i) => (
        <SearchSelect key={level} level={level} label={t(`afl.${level}`)} picked={value[level] ?? ''}
          parents={Object.fromEntries(LEVELS.slice(0, i).map(l => [l, value[l]]))}
          disabled={i > 0 && !value[LEVELS[i - 1]]} onPick={v => set(level, v)} />
      ))}
    </div>
  )
}

function SearchSelect({ level, label, picked, parents, disabled, onPick }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const [q, setQ] = useState('')
  const box = useRef(null)
  const opts = useQuery({ queryKey: ['student-address', level, parents], enabled: open,
    queryFn: () => api.get('/students/address-options', { params: { level, addr: parents } }).then(r => r.data.data) })
  useEffect(() => {
    if (!open) return undefined
    const away = e => { if (box.current && !box.current.contains(e.target)) setOpen(false) }
    document.addEventListener('mousedown', away)
    return () => document.removeEventListener('mousedown', away)
  }, [open])
  const needle = q.trim().toLowerCase()
  const shown = (opts.data ?? []).filter(o => !needle || o.toLowerCase().includes(needle))
  const pick = v => { onPick(v); setOpen(false); setQ('') }
  return (
    <div className="relative flex flex-col gap-1" ref={box}>
      <span className="text-sm font-medium">{label}</span>
      <button type="button" disabled={disabled} aria-haspopup="listbox" aria-expanded={open} data-testid={`addr-${level}`}
        onClick={() => setOpen(o => !o)}
        className="h-10 rounded-token bg-surface px-3 text-start text-sm text-content [border:1px_solid_var(--line)] disabled:opacity-50">
        <span dir="auto">{picked || t('common.all')}</span>
      </button>
      {open && (
        <div className="absolute top-full z-20 mt-1 flex w-full min-w-48 flex-col gap-2 rounded-token bg-surface p-2 shadow-lg [border:1px_solid_var(--line)]">
          <Input type="search" autoFocus aria-label={t('afl.search', { level: label })} placeholder={t('afl.type_to_search')} value={q} onChange={e => setQ(e.target.value)} />
          <ul role="listbox" aria-label={label} className="flex max-h-60 flex-col overflow-y-auto">
            <li><button type="button" role="option" aria-selected={!picked} className="w-full rounded-token px-2 py-1 text-start text-sm hover:bg-surface-muted" onClick={() => pick('')}>{t('common.all')}</button></li>
            {shown.map(o => (
              <li key={o}><button type="button" role="option" aria-selected={picked === o} dir="auto" className="w-full rounded-token px-2 py-1 text-start text-sm hover:bg-surface-muted" onClick={() => pick(o)}>{o}</button></li>
            ))}
            {opts.isPending && <li className="px-2 py-1 text-sm text-content-muted">{t('common.loading')}</li>}
            {opts.isError && <li className="px-2 py-1 text-sm text-danger">{t('afl.error')}</li>}
            {opts.isSuccess && !shown.length && <li className="px-2 py-1 text-sm text-content-muted">{t('afl.none')}</li>}
          </ul>
        </div>
      )}
    </div>
  )
}
