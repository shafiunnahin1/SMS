import { useMemo } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { useSearchParams } from 'react-router-dom'
import api from '../../../api/axios'
import { useTerms } from '../../../hooks/useTerms'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Loader from '../../../components/Loader'
import Ltr from '../../../components/bidi/Ltr'
import { ErrorState } from '../../../components/StateViews'
import { allStudents, printLayout, ADDR_LEVELS } from '../../../features/students/studentPrint'

// D361 PRB.2: the whole student list (every page, with the filters chosen on the list) laid out for A4; the page frame's
// Print / PDF / JPG / Share bar prints it. Only GET /students is used, so the same access and institution checks apply.
export default function StudentPrint() {
  const { t } = useTranslation()
  const term = useTerms()
  const [search] = useSearchParams()
  const params = useMemo(() => { try { return JSON.parse(search.get('f') || '{}') } catch { return {} } }, [search])
  const query = useQuery({ queryKey: ['students-print', params], queryFn: () => allStudents(api.get, params) })
  const layout = useMemo(() => printLayout(query.data ?? []), [query.data])
  return (
    <div>
      <PageHeader title={t('student_print.title')} />
      <Card>
        {query.isPending ? <Loader /> : query.isError ? <ErrorState onRetry={query.refetch} /> : (
          <div data-printable data-testid="student-print">
            <div className="mb-3 flex flex-col gap-1 text-sm">
              {layout.years.length > 0 && <p>{t('student_print.year')}: {layout.years.join(', ')}</p>}
              {layout.program && <p>{term('program')}: {layout.program}</p>}
              {ADDR_LEVELS.filter(k => layout.shared[k]).map(k => <p key={k}>{t(`student_print.${k}`)}: {layout.shared[k]}</p>)}
              <p>{t('student_print.count', { count: layout.rows.length })}</p>
            </div>
            {layout.rows.length === 0 ? <p className="text-content-muted">{t('student_print.empty')}</p> : (
              <table className="w-full text-sm">
                <thead><tr className="border-b text-content-muted">
                  <th scope="col" className="py-1 px-2 text-start">{t('student_print.no')}</th>
                  <th scope="col" className="py-1 px-2 text-start">{t('student_print.name')}</th>
                  <th scope="col" className="py-1 px-2 text-start">{t('student_print.phone')}</th>
                  {layout.showClass ? <th scope="col" className="py-1 px-2 text-start">{term('program')}</th>
                    : <th scope="col" className="py-1 px-2 text-start">{term('batch')}</th>}
                  <th scope="col" className="py-1 px-2 text-start">{t('student_print.roll')}</th>
                  <th scope="col" className="py-1 px-2 text-start">{t('student_print.address')}</th>
                </tr></thead>
                <tbody>{layout.rows.map((r, i) => (
                  <tr key={r.id} className="border-b">
                    <td className="py-1 px-2">{i + 1}</td>
                    <td className="py-1 px-2">{r.name}</td>
                    <td className="py-1 px-2"><Ltr>{r.phone}</Ltr></td>
                    <td className="py-1 px-2">{layout.showClass ? r.klass : r.section}</td>
                    <td className="py-1 px-2">{r.roll}</td>
                    <td className="py-1 px-2">{r.address}</td>
                  </tr>))}
                </tbody>
              </table>)}
          </div>)}
      </Card>
    </div>
  )
}
