import { fits, parts } from '../upload/fits'

// D394 (4) UPL.4: where a shared file can go. `menu` = the key of the menu page: only pages in this person's own menu are offered. `field` finds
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
  { key: 'training', menu: 'training', roles: ['teacher'], accept: PAPER, max: 5, field: 'input[name=certificate]' },
  { key: 'profile', menu: 'profile', accept: PHOTO, max: 10, field: 'input[data-action=photo]' },
  { key: 'imports', menu: 'imports', accept: '.xlsx,.csv', max: 5, field: 'input[type=file]' },
  { key: 'visitors', menu: 'visitors', accept: PICTURE, max: 2, field: 'input[name=photo]' },
  { key: 'website', menu: 'website', accept: PICTURE, max: 10, many: true, steps: true },
  { key: 'students', menu: 'students', admin: true, accept: PHOTO, max: 10, steps: true },
  { key: 'papers', menu: 'qb-papers', noSelf: true, accept: `${PHOTO},application/pdf`, max: 50, many: true, steps: true },
]

/** the places of this person's menu that take these files, each with its address */
export function placesFor(role, nav, files, self = false) {
  const pages = nav.flatMap(i => (i.children ? i.children : [i]))
  return PLACES.flatMap(p => {
    const page = pages.find(i => i.key === p.menu && i.path)
    if (!page || (p.admin && !page.path.startsWith('/admin/')) || (p.noSelf && self) || (p.roles && !p.roles.includes(role)) || (files.length > 1 && !p.many)) return []
    return files.every(f => f.size <= p.max * 1024 * 1024 && fits(f, parts(p.accept))) ? [{ ...p, path: page.path, label: page.label }] : []
  })
}
