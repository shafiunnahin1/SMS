import { fits, parts } from '../upload/fits'
import { accessAt } from '../admin-panel/adminPanel'

// D394 (4) UPL.4: where a shared file can go. `menu` = the end of the menu page's address (the keys differ in the menu of
// a teacher or staff member with admin pages): only pages in this person's own menu, open for more than viewing, are offered. `field` finds
// the upload area there, `accept` and `max` (MB) are those of that area; without `field` the person opens the area and presses "put here".
const PHOTO = '.jpg,.jpeg,.png,.webp,.heic,.heif,image/jpeg,image/png,image/webp,image/heic,image/heif'
const PICTURE = 'image/jpeg,image/png,image/webp'
const PAPER = '.pdf,.jpg,.jpeg,.png,.webp'
const RECEIPT = 'image/jpeg,image/png,application/pdf'
export const PLACES = [
  { key: 'homework', menu: 'homework', roles: ['admin', 'teacher', 'accountant', 'institution_staff'], accept: PAPER, max: 5, field: 'input[name=file]' },
  { key: 'homework_own', menu: 'homework', roles: ['student'], accept: PAPER, max: 5, field: 'input[name=file]', steps: true },
  { key: 'ai', menu: 'ai', accept: PICTURE, max: 5, field: 'input[name=ai_file]', roles: ['admin', 'teacher', 'student'] },
  { key: 'leave', menu: 'leave', roles: ['parent'], accept: '.pdf,.jpg,.jpeg,.png', max: 2, field: 'input[type=file]' },
  { key: 'wallet', menu: 'wallet', accept: RECEIPT, max: 5, field: 'input[name=receipt]' },
  { key: 'training', menu: 'hr/training', accept: PAPER, max: 5, steps: true },
  { key: 'profile', menu: 'profile', accept: PHOTO, max: 10, field: 'input[data-action=photo]' },
  { key: 'imports', menu: 'settings/imports', accept: '.xlsx,.csv', max: 5, field: 'input[type=file]' },
  { key: 'visitors', menu: 'visitors', accept: PICTURE, max: 2, field: 'input[name=photo]' },
  { key: 'website', menu: 'settings/website', accept: PICTURE, max: 10, many: true, steps: true },
  { key: 'students', menu: 'students', admin: true, accept: PHOTO, max: 10, steps: true },
  { key: 'papers', menu: 'question-bank/papers', noSelf: true, accept: `${PHOTO},application/pdf`, max: 50, many: true, steps: true },
]

/** the places of this person's menu that take these files, each with its address; `user` gives the role and the view-only pages */
export function placesFor(user, nav, files, self = false) {
  const role = user.role
  const viewOnly = (path) => (path.startsWith('/admin/') && role !== 'admin' && accessAt(user.admin_pages ?? [], user.admin_page_access, path) === 'view')
    || (['student', 'parent'].includes(role) && user.portal_pages?.[path.split('/')[2]] === 'view')
  const pages = nav.flatMap(i => (i.children ? i.children : [i])).filter(i => i.path && !viewOnly(i.path))
  return PLACES.flatMap(p => {
    const all = pages.filter(i => i.path.endsWith(`/${p.menu}`) && (!p.admin || i.path.startsWith('/admin/')))
    const page = all.find(i => !i.path.startsWith('/admin/')) ?? all[0]   // the own page before the admin one
    if (!page || (p.noSelf && self) || (p.roles && !p.roles.includes(role)) || (files.length > 1 && !p.many)) return []
    return files.every(f => f.size <= p.max * 1024 * 1024 && fits(f, parts(p.accept))) ? [{ ...p, path: page.path, label: page.label }] : []
  })
}
