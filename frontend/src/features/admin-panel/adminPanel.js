import { MENU } from '../../nav/menu'

// D312 (5) DLG.5: a teacher / accountant / staff member's "Admin panel" - the admin menu pages the real admin granted them.
const ITEMS = MENU.admin.flatMap(i => i.children ?? [i]).filter(i => i.path)

/** true when this user works inside /admin as a granted (not real) admin */
export const inPanel = (role, pathname) => role !== 'admin' && Boolean(pathname?.startsWith('/admin/'))

/** the admin menu paths of the granted page keys, in menu order */
export const grantedPaths = (pages = []) => ITEMS.filter(i => joined(pages).includes(i.key)).map(i => i.path)

/** D323 EXM.1: an older "results" grant opens the merged exams page */
const joined = (pages) => (pages.includes('results') ? [...pages, 'exams'] : pages)

/** a granted page, or a page under one (an /admin/students/5 under /admin/students) */
export const allowedPath = (pages, pathname) => grantedPaths(pages).some(p => pathname === p || pathname.startsWith(p + '/'))

/** the admin nav cut down to the granted pages (a group stays when one of its pages is granted) */
export const panelNav = (nav, pages = []) => nav
  .map(i => (i.children ? { ...i, children: i.children.filter(c => joined(pages).includes(c.key)) } : i))
  .filter(i => (i.children ? i.children.length > 0 : joined(pages).includes(i.key)))

// D322 ACC.3: one menu for a teacher / accountant / staff member - their own-work pages, then the admin pages ticked for them
/** the granted page key this admin path belongs to (null when none) */
export const pageKeyOf = (pages = [], pathname = '') => {
  const hit = ITEMS.filter(i => joined(pages).includes(i.key)).find(i => pathname === i.path || pathname.startsWith(i.path + '/'))
  return hit?.key ?? null
}

/** 'view' or 'edit' for a ticked page (an old grant, or one without a level, is edit); null when not ticked */
export const accessOf = (pages = [], access = {}, key) => {
  if (!key) return null
  const k = key === 'exams' && !pages.includes('exams') ? 'results' : key
  return pages.includes(k) ? (access?.[k] ?? 'edit') : null
}

/** own-work menu then the ticked admin pages (their keys prefixed so they never clash with own items) */
export const unifiedNav = (own, adminNav, pages = []) => {
  const pre = (i) => ({ ...i, key: `admin:${i.key}`, ...(i.children ? { children: i.children.map(pre) } : {}) })
  return [...own, ...panelNav(adminNav, pages).map(pre)]
}
