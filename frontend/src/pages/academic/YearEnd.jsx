import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import Button from '../../components/Button'
import { useUiStore } from '../../store/uiStore'
import { Link, useLocation } from 'react-router-dom'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Select } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import Modal from '../../ui/variants/Modal'
import { useYears } from '../../features/academic/useYears'
import { usePageEdit } from '../../features/admin-panel/usePageRole'
import YearMoves from '../../features/academic/YearMoves'
import { dhakaDay } from '../../i18n/format'

// D348 YE.3: "year end and new academic year" - one summary row per class, then the six steps of the picked class with an Open
// button each. An unfinished earlier step only warns (nothing is blocked); each step keeps its own page and permissions.
export const STEPS = ['marks', 'result', 'promotion', 'rolls', 'sections', 'fee']
const LINKS = {
  admin: { marks: '/admin/exams', result: '/admin/exams/result-sheets', promotion: '/admin/academic/next-year', rolls: '/admin/academic/roll-setup', sections: '/admin/academic/year-sections', fee: '/admin/academic/next-year' },
  teacher: { marks: '/teacher/marks', result: null, promotion: '/teacher/next-year', rolls: '/teacher/roll-setup', sections: '/teacher/year-sections', fee: '/teacher/next-year' },
}
export const stepState = (s) => (!s || s.total === 0 ? 'none' : s.done >= s.total ? 'done' : s.done === 0 ? 'pending' : 'partial')

function StepCell({ s, t }) {
  const st = stepState(s)
  return st === 'done' ? <span className="text-primary-fg font-semibold">✔</span>
    : st === 'none' ? <span className="text-content-muted">—</span>
    : <span className={st === 'pending' ? 'text-danger' : 'text-content'}><Ltr>{s.done}/{s.total}</Ltr>{st === 'pending' && <span className="sr-only"> {t('year_end.pending')}</span>}</span>
}

export default function YearEnd() {
  const { t } = useTranslation()
  const term = useTerms()
  const area = useLocation().pathname.startsWith('/teacher') ? 'teacher' : 'admin'
  const years = useYears()
  const today = dhakaDay()
  const open = (years.data ?? []).filter(y => y.end_date >= today && !y.is_current)
  const [picked, setPicked] = useState(null)
  const yearId = picked ?? String(open[0]?.id ?? '')
  const [programId, setProgramId] = useState(null)
  const sum = useQuery({ queryKey: ['year-end', yearId], enabled: Boolean(yearId), queryFn: () => api.get(`/academic/years/${yearId}/year-end`).then(r => r.data.data) })
  const rows = sum.data?.rows ?? []
  const row = rows.find(r => r.program.id === programId)
  // D349 YE.4: "create next year" (D300 (1), admin only) moved here from the sections page; shown while no coming year exists.
  // D353 (3): also for a person with the next-year page ticked "edit" (that is the page this button belongs to)
  const mayCreate = usePageEdit('next-year')
  const started = (years.data ?? []).find(y => y.is_current)
  const qc = useQueryClient()
  const nextYear = () => useUiStore.getState().openConfirm({
    title: t('academic.years.next_confirm'), description: t('academic.years.next_hint'), confirmLabel: t('academic.years.next'),
    onConfirm: async () => {
      try { const { data } = await api.post('/academic/years/next'); setPicked(String(data.data.id)) } catch { /* the interceptor shows the error */ }
      finally { qc.invalidateQueries({ queryKey: ['academic-years-list'] }) }
    } })

  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('year_end.title')} actions={mayCreate && years.data && !open.length
        ? <Button variant="secondary" onClick={nextYear} data-testid="year-end-create"><Plus aria-hidden="true" className="h-4 w-4" />{t('academic.years.next')}</Button> : null} />
      {mayCreate && started && <YearMoves year={started} />}   {/* D399 YR.1 */}
      <Card className="flex flex-wrap items-end gap-3">
        <Select label={t('year_end.year')} value={yearId} onChange={e => { setPicked(e.target.value); setProgramId(null) }}
          options={open.map(y => ({ value: String(y.id), label: y.name }))} className="w-48" data-testid="year-end-year" />
        <p className="text-sm text-content-muted">{t('year_end.intro')}</p>
      </Card>
      {years.isPending ? <Loader type="skeleton" rows={3} /> : !open.length ? <EmptyState title={t('year_end.no_year')} /> : (
        <Card className="overflow-x-auto">
          {sum.isPending ? <Loader type="skeleton" rows={5} /> : sum.isError ? <ErrorState onRetry={sum.refetch} /> : !rows.length ? <EmptyState /> : (
            <table className="w-full text-sm" data-testid="year-end-table">
              <thead><tr className="border-b text-content-muted">
                <th className="text-start py-2">{term('program')}</th>
                {STEPS.map((k, n) => <th key={k} className="text-center px-2">{n + 1}. {t(`year_end.steps.${k}`)}</th>)}
              </tr></thead>
              <tbody>
                {rows.map(r => (
                  <tr key={r.program.id} className={`border-b h-row ${programId === r.program.id ? 'bg-primary-soft' : ''}`}>
                    <td><button type="button" className="text-start underline" onClick={() => setProgramId(r.program.id)} data-testid={`year-end-class-${r.program.id}`}><bdi>{r.program.name}</bdi></button>
                      {r.sessions?.length > 0 && <span className="block text-xs text-content-muted" data-testid={`year-end-session-${r.program.id}`}>{t(`year_end.session_${r.program.board_stage?.split('_')[0]}`, { label: r.sessions.join(', ') })}</span>}</td>
                    {STEPS.map(k => <td key={k} className="text-center" data-step={k}><StepCell s={r[k]} t={t} /></td>)}
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </Card>
      )}
      {/* owner 2026-12-16: the steps of the picked class open in a pop-up (they were below the long table, out of sight) */}
      <Modal open={Boolean(row)} onClose={() => setProgramId(null)} title={row ? t('year_end.steps_of', { name: row.program.name }) : ''}>
        {row && <div className="flex flex-col gap-3" data-testid="year-end-steps">
          {STEPS.map((k, n) => {
            const st = stepState(row[k])
            const earlier = STEPS.slice(0, n).some(e => ['pending', 'partial'].includes(stepState(row[e])))
            const to = LINKS[area][k]
            return (
              <div key={k} className="flex flex-col gap-1 rounded-token border p-3" data-step-card={k}>
                <h3 className="font-semibold">{n + 1}. {t(`year_end.steps.${k}`)}</h3>
                <p className="text-sm">{t(`year_end.state.${st}`)} {st !== 'none' && st !== 'done' && <Ltr>({row[k].done}/{row[k].total})</Ltr>}</p>
                {earlier && st !== 'done' && <p className="text-xs rounded-token bg-surface-muted text-danger p-2" role="note" data-testid="year-end-warning">{t('year_end.earlier_pending')}</p>}
                {to && <Link to={to} className="text-sm font-semibold text-primary-fg underline" data-testid={`year-end-open-${k}`}>{t('year_end.open')}</Link>}
              </div>
            )
          })}
        </div>}
      </Modal>
    </div>
  )
}
