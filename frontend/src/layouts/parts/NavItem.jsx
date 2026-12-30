import { useState } from 'react'
import { NavLink, useLocation } from 'react-router-dom'
import { ChevronDown } from 'lucide-react'
import { navIcon, itemIcon } from './navIcons'

// D313 MNU.4: which menu groups the viewer opened (a per-viewer convenience; works without storage)
const STORE = 'nav.open-groups'
const readOpen = () => { try { return JSON.parse(localStorage.getItem(STORE) ?? '{}') ?? {} } catch { return {} } }
const writeOpen = (v) => { try { localStorage.setItem(STORE, JSON.stringify(v)) } catch { /* storage may be blocked */ } }
const at = (path, p) => Boolean(p) && (path === p || path.startsWith(p + '/'))
// D392 MENU.24: a line that stands for several tabs (tabPaths) is the current one on each of them
const holds = (item, path) => (item.children ?? []).some(c => (c.tabPaths ?? [c.path]).some(p => at(path, p)))

// Layout Contract: every nav item with an active state. The active mark is border-s (it moves to the right edge in RTL).
// Items never shrink (a long menu scrolls instead of squeezing rows together); below lg (phone drawer) a row is 44px tall with
// 16px text so a finger hits the intended item. D313 MNU.4: every item has an icon; a group is a framed block whose heading opens
// and closes it (the group of the current page starts open).
export default function NavItem({ item, onNavigate, compact = false }) {
  const { pathname } = useLocation()
  const [open, setOpen] = useState(() => { const s = readOpen()[item.key]; return s === undefined ? holds(item, pathname) : s })
  if (item.children) {
    const Icon = navIcon(item.icon)
    if (compact) return (
      <div className="flex shrink-0 flex-col gap-1 border-t border-line pt-1">
        <p title={item.label} className="flex items-center justify-center px-3 pt-2 opacity-70"><Icon aria-hidden="true" className="h-4 w-4" /></p>
        {item.children.map(c => <NavItem key={c.key} item={c} onNavigate={onNavigate} compact />)}
      </div>
    )
    const shown = open || holds(item, pathname)
    const toggle = () => { const next = !shown; setOpen(next); writeOpen({ ...readOpen(), [item.key]: next }) }
    return (
      <div className="flex shrink-0 flex-col rounded-token border border-line">
        <button type="button" onClick={toggle} aria-expanded={shown}
          className="flex h-11 lg:h-10 items-center gap-3 px-3 rounded-token text-sm font-semibold hover:bg-primary-soft">
          <Icon aria-hidden="true" className="h-5 w-5 lg:h-4 lg:w-4 shrink-0" />
          <span className="flex-1 truncate text-start">{item.label}</span>
          <ChevronDown aria-hidden="true" className={`h-4 w-4 shrink-0 transition-transform ${shown ? 'rotate-180' : ''}`} />
        </button>
        {/* closed = hidden, not removed: every layout still renders the same nav (Layout Contract) */}
        <div className={`flex-col gap-1 border-t border-line p-1 ${shown ? 'flex' : 'hidden'}`}>
          {item.children.map(c => <NavItem key={c.key} item={c} onNavigate={onNavigate} />)}
        </div>
      </div>
    )
  }
  const Icon = itemIcon(item)
  return (
    <NavLink to={item.path} onClick={onNavigate} title={item.label} aria-label={item.label}
      className={({ isActive }) => `flex shrink-0 items-center h-11 lg:h-10 rounded-token text-base lg:text-sm border-s-4 ${compact ? 'justify-center w-11' : 'gap-3 px-3'} ${isActive || item.tabPaths?.some(p => at(pathname, p)) ? 'border-primary bg-primary-soft font-semibold' : 'border-transparent hover:bg-primary-soft'}`}>
      <Icon aria-hidden="true" className="h-5 w-5 lg:h-4 lg:w-4 shrink-0" />
      {!compact && <span className="truncate">{item.label}</span>}
    </NavLink>
  )
}
