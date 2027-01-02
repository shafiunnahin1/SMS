import { create } from 'zustand'
import { asLink } from './linkFile'

// D394 (1) UPL.1: every open upload area says it is here; a file dropped or pasted anywhere on the page goes to it. Nothing is ever sent
// by this file: an area only shows what it was given (components/FileUpload.jsx).
export const useDropStore = create(() => ({ over: false, target: null, ask: null, held: null }))
const set = useDropStore.setState
const areas = new Map()   // id -> { el, label, take, link }: link(url) only where a link may bring the file (UPL.3)

const seen = (el) => el.isConnected && !el.querySelector('input[type=file]:disabled') && el.checkVisibility?.() !== false && !(el.closest('[data-readonly]') && el.closest('[data-write]'))
/** the areas that may take a file now: with a window open (the last one opened) only those inside it */
const usable = () => {
  const box = [...document.querySelectorAll('[role=dialog][aria-modal=true]')].filter(d => d.checkVisibility?.() !== false).at(-1)
  return [...areas].map(([id, a]) => ({ id, ...a })).filter(a => seen(a.el) && (!box || box.contains(a.el)))
}
const under = (list, node) => list.find(a => a.el.contains(node))
const hasFiles = (e) => [...(e.dataTransfer?.types ?? [])].includes('Files')
const give = (files, list, direct) => {
  if (direct) return direct.take(files)
  if (list.length === 1) return list[0].take(files)
  if (list.length > 1) set({ ask: { files, areas: list.map(({ id, label }) => ({ id, label })) } })
  return undefined
}

const onOver = (e) => {
  if (!hasFiles(e)) return
  e.preventDefault()   // else the browser would leave the page and open the file
  const list = usable()
  if (e.dataTransfer) e.dataTransfer.dropEffect = list.length ? 'copy' : 'none'
  const [over, target] = [list.length > 0, under(list, e.target)?.id ?? null]
  const now = useDropStore.getState()
  if (now.over !== over || now.target !== target) set({ over, target })
}
const onLeave = (e) => { if (!e.relatedTarget) set({ over: false, target: null }) }
const onDrop = (e) => {
  set({ over: false, target: null })
  if (e.defaultPrevented || !hasFiles(e)) return
  e.preventDefault()
  const files = [...e.dataTransfer.files]
  const list = usable()
  if (files.length) give(files, list, under(list, e.target))
}
const onLink = (e) => {
  const url = asLink(e.clipboardData?.getData?.('text/plain'))
  if (!url || e.defaultPrevented || e.target.closest?.('textarea, input, select, [contenteditable]')) return
  const list = usable().filter(a => a.link)
  if (!list.length) return
  e.preventDefault()
  const direct = under(list, e.target)
  if (direct || list.length === 1) (direct ?? list[0]).link(url)
  else set({ ask: { url, files: [], areas: list.map(({ id, label }) => ({ id, label })) } })
}
const onPaste = (e) => {
  const files = [...(e.clipboardData?.files ?? [])]
  if (!files.length) return onLink(e)
  if (e.defaultPrevented) return
  const field = e.target.closest?.('textarea, input, [contenteditable]')
  // words copied in a text field stay words, also when a picture of them came along (a spreadsheet does that); a rich text keeps its own pictures
  if (field && (field.isContentEditable || field.hasAttribute('contenteditable') || [...e.clipboardData.types].includes('text/plain'))) return
  const list = usable()
  if (!list.length) return
  e.preventDefault()
  give(files, list, under(list, e.target))
}
const EVENTS = { dragenter: onOver, dragover: onOver, dragleave: onLeave, drop: onDrop, paste: onPaste }

// D394 (4) UPL.4: files shared from another app, carried to the page the person chose. The area named there takes them as soon as it is open;
// else "put here" gives them to an area of the open page. `used` is called once an area took them.
export const hold = (files, field = null, used = () => {}) => { set({ held: { files, field, used } }); settle() }
export const letGo = () => set({ held: null })
const settle = () => {
  const { held } = useDropStore.getState()
  const area = held?.field && [...areas.values()].find(a => a.el?.isConnected && a.el.querySelector(held.field))
  if (area) putHeld(area)
}
const putHeld = (area) => {
  const { held } = useDropStore.getState()
  if (!held || area.take(held.files) === false) return   // the area says why it does not take them
  set({ held: null }); held.used()
}
/** false = no open area on this page */
export function putHere() {
  const { held } = useDropStore.getState()
  const list = usable()
  if (!held || !list.length) return false
  if (list.length === 1) putHeld(list[0])
  else set({ ask: { held: true, files: held.files, areas: list.map(({ id, label }) => ({ id, label })) } })
  return true
}

export function addArea(id, area) {
  if (!areas.size) for (const [k, f] of Object.entries(EVENTS)) document.addEventListener(k, f)
  areas.set(id, area)
  if (useDropStore.getState().held) setTimeout(settle)
  return () => {
    areas.delete(id)
    if (!areas.size) { for (const [k, f] of Object.entries(EVENTS)) document.removeEventListener(k, f); set({ over: false, target: null, ask: null }) }
  }
}
export function choose(id) {
  const { ask } = useDropStore.getState()
  set({ ask: null })
  if (ask?.held) { const area = areas.get(id); if (area) putHeld(area) }
  else if (ask?.url) areas.get(id)?.link?.(ask.url)
  else if (ask) areas.get(id)?.take(ask.files)
}
export const closeAsk = () => set({ ask: null })
