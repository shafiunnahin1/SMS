import { useLocation } from 'react-router-dom'
import { useAuthStore } from '../../store/authStore'
import { accessAt, accessOf, inPanel } from './adminPanel'

/** D353 (3) ONEP.1: the role a page works as. At an /admin address a ticked teacher / accountant / staff member has the admin's
 *  page, and the server handles their requests there as the admin's (D312); at every other address it is the person's own role. */
export function usePageRole() {
  const role = useAuthStore(s => s.user?.role ?? s.role)
  const { pathname } = useLocation()
  return inPanel(role, pathname) ? 'admin' : role
}

/** D353 (3) ONEP.1: what this person may do on an admin page - 'edit' for the admin, else the tick ('view' | 'edit', null without
 *  one). The page is the one at this address (null outside /admin); `key` asks about the named page a button or link here leads to. */
export function usePageAccess(key = null) {
  const role = useAuthStore(s => s.user?.role ?? s.role)
  const pages = useAuthStore(s => s.user?.admin_pages) ?? []
  const access = useAuthStore(s => s.user?.admin_page_access)
  const { pathname } = useLocation()
  if (role === 'admin') return 'edit'
  if (key) return accessOf(pages, access, key)
  return inPanel(role, pathname) ? accessAt(pages, access, pathname) : null
}

/** the admin's add / edit / decide buttons: for the admin and for a person with the page ticked "edit"; "view" shows the lists only */
export const usePageEdit = (key = null) => usePageAccess(key) === 'edit'
