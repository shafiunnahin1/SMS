import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import { useModules } from '../../hooks/useModules'
import { usePageEdit } from '../admin-panel/usePageRole'
import Card from '../../components/Card'
import { ErrorState } from '../../components/StateViews'
import Ltr from '../../components/bidi/Ltr'

const ROLES = ['admin', 'institution_staff', 'teacher', 'accountant']
const ADMIT = '/admin/students/new'

// D318 UPC.1: students' younger siblings to admit (age 4-5) and class-6 admission reminders, on every institution user's dashboard.
// Only who may admit (the head, D353 (3): a person with the students page ticked "edit") gets the "Admit" link; the admission form
// starts with the family's details.
export default function UpcomingSiblings() {
  const { t } = useTranslation()
  const role = useAuthStore(s => s.role)
  const admits = usePageEdit('students')
  const { has } = useModules()
  const pages = useAuthStore(s => s.user?.admin_pages)
  // D353 ONEP.1: a teacher / accountant / staff member reads it only with the students page ticked (the server refuses it otherwise)
  const on = ROLES.includes(role) && has('students') && (role === 'admin' || (pages ?? []).includes('students'))
  const q = useQuery({ queryKey: ['upcoming-siblings'], enabled: on, queryFn: () => api.get('/students/upcoming-siblings').then(r => r.data.data) })
  if (!on || q.isPending) return null
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  if (!q.data.length) return null
  const group = kind => q.data.filter(r => r.kind === kind)
  return (
    <Card data-testid="upcoming-siblings" className="flex flex-col gap-3">
      {['upcoming', 'class6'].map(kind => group(kind).length > 0 && (
        <section key={kind} className="flex flex-col gap-2" data-kind={kind}>
          <h2 className="font-semibold">{t(`upc.${kind}`)}</h2>
          <ul className="flex flex-col divide-y divide-border">
            {group(kind).map(r => (
              <li key={`${r.elder_id}-${r.index}`} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                <span dir="auto">
                  <span className="font-medium">{r.name}</span>
                  {r.age !== null && <> · {t('upc.age', { age: r.age })}</>}
                  {r.class && <> · {t('upc.class', { class: r.class })}</>}
                  <span className="text-content-muted"> · {t('upc.sibling_of', { name: r.elder_name })} (<Ltr>{r.elder_student_id}</Ltr>)</span>
                </span>
                {admits && <Link className="underline" to={`${ADMIT}?sibling_of=${r.elder_id}&sib=${r.index}`} data-action="admit-sibling">{t('upc.admit')}</Link>}
              </li>
            ))}
          </ul>
        </section>
      ))}
    </Card>
  )
}
