import { useLayoutEffect, useRef } from 'react'
import { useRegisterHeader } from '../features/nav/headerSlots'

// D322 ACC.3: the actions (add, new …) carry data-write, so a view-only page hides them
// docs/design/component-library.md "PageHeader": title + actions at the top of every page (the layout never draws page titles)
// Owner 2026-12-29: one line on every page. Phone: title and guide, then the tabs. Desktop: title, tabs, buttons, guide; tabs that
// do not fit go under the title. The empty places are filled by the app shell (headerSlots).
export default function PageHeader({ title, subtitle, actions, tabs }) {
  const register = useRegisterHeader()
  const group = useRef(null)
  const guide = useRef(null)
  const print = useRef(null)
  useLayoutEffect(() => register?.({ tabs: group.current, guide: guide.current, print: print.current }), [register])
  return (
    <header data-testid="page-header" className="mb-4 flex flex-col gap-2 [.gap-3>&]:mb-0 [.gap-4>&]:mb-0 [.gap-5>&]:mb-0 [.gap-6>&]:mb-0">
      <div className="flex flex-wrap items-center gap-x-3 gap-y-2 lg:flex-nowrap lg:gap-x-6">
        <div className="contents lg:flex lg:min-w-0 lg:flex-1 lg:flex-wrap lg:items-center lg:gap-x-6 lg:gap-y-1">
          <div className="order-1 min-w-[60%] flex-1 lg:min-w-0 lg:flex-none">
            <h1 className="text-xl font-semibold text-content">{title}</h1>
            {subtitle && <p className="text-sm text-content-muted">{subtitle}</p>}
          </div>
          <div ref={group} className="order-4 min-w-0 max-w-full basis-full empty:hidden lg:flex-auto" />
          {tabs && <div className="order-4 min-w-0 max-w-full basis-full lg:flex-auto">{tabs}</div>}
        </div>
        {actions && <div className="order-3 flex flex-wrap gap-2 lg:order-2" data-write="1">{actions}</div>}
        <div ref={guide} className="order-2 shrink-0 empty:hidden lg:order-3" />
      </div>
      <div ref={print} className="empty:hidden" />
    </header>
  )
}
