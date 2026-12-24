import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { usePageRole } from '../admin-panel/usePageRole'

// GET /settings/calendar serves only admin, teacher, accountant, student and parent (api/routes/api.php); these roles never ask -
// the central-host roles have no institution and institution staff are not served (each ask was a 404 on their dashboard), except on
// an admin page ticked for them (D353 (3))
const NOT_SERVED = ['super_admin', 'content_writer', 'content_moderator', 'institution_staff']

// D214 MAD.2: the institution's secondary-calendar setting ({on, offset}); off while loading, on error and for other roles
export function useHijri() {
  const role = usePageRole()
  const q = useQuery({ queryKey: ['settings', 'calendar'], enabled: !NOT_SERVED.includes(role), staleTime: 5 * 60 * 1000, retry: false, queryFn: () => api.get('/settings/calendar').then(r => r.data.data) })
  return { on: q.data?.secondary === 'hijri', offset: q.data?.hijri_offset ?? 0 }
}
