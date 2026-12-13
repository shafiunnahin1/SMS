import { MENU } from '../../nav/menu'

// D312 (5) DLG.5: a teacher / accountant / staff member's "Admin panel" - the admin menu pages the real admin granted them.
const ITEMS = MENU.admin.flatMap(i => i.children ?? [i]).filter(i => i.path)

/** true when this user works inside /admin as a granted (not real) admin */
export const inPanel = (role, pathname) => role !== 'admin' && Boolean(pathname?.startsWith('/admin/'))

/** the admin menu paths of the granted page keys, in menu order */
export const grantedPaths = (pages = []) => ITEMS.filter(i => pages.includes(i.key)).map(i => i.path)

/** a granted page, or a page under one (an /admin/students/5 under /admin/students) */
export const allowedPath = (pages, pathname) => grantedPaths(pages).some(p => pathname === p || pathname.startsWith(p + '/'))

/** the admin nav cut down to the granted pages (a group stays when one of its pages is granted) */
export const panelNav = (nav, pages = []) => nav
  .map(i => (i.children ? { ...i, children: i.children.filter(c => pages.includes(c.key)) } : i))
  .filter(i => (i.children ? i.children.length > 0 : pages.includes(i.key)))
