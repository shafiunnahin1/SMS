import { useLocation } from 'react-router-dom'
import { useAuthStore } from '../../store/authStore'
import { inPanel } from './adminPanel'

/** D353 (3) ONEP.1: the role a page works as. At an /admin address a ticked teacher / accountant / staff member has the admin's
 *  page, and the server handles their requests there as the admin's (D312); at every other address it is the person's own role. */
export function usePageRole() {
  const role = useAuthStore(s => s.user?.role)
  const { pathname } = useLocation()
  return inPanel(role, pathname) ? 'admin' : role
}
