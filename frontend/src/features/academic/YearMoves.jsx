import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { CheckCircle2, PlayCircle } from 'lucide-react'
import { Link } from 'react-router-dom'
import api from '../../api/axios'
import Button from '../../components/Button'
import Card from '../../components/Card'
import Loader from '../../components/Loader'
import { ErrorState } from '../../components/StateViews'
import Ltr from '../../components/bidi/Ltr'
import { useUiStore } from '../../store/uiStore'

const KNOWN = ['admission_fee', 'student_not_active', 'other_class', 'group_required', 'section_full', 'roll_taken']
const WATCH_MS = 180000   // after "apply now" the list is looked at again every 3 seconds, for at most 3 minutes

function People({ title, students, reason }) {
  return (
    <details className="rounded-token border p-3">
      <summary className="cursor-pointer min-h-touch flex items-center gap-1 font-semibold"><span dir="auto">{title}</span> <Ltr>({students.length})</Ltr></summary>
      <ul className="flex flex-col divide-y text-sm">
        {students.map(s => <li key={s.id} className="py-2 flex flex-wrap gap-x-2"><Ltr>{s.roll ?? '—'}</Ltr><span dir="auto">{s.name ?? s.student_id}</span>{reason && <span className="text-danger">{reason(s)}</span>}</li>)}
      </ul>
    </details>
  )
}

// D399 YR.1: who moved into the year that has started, who did not and why; a year that had started before asks the admin once
export default function YearMoves({ year }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [until, setUntil] = useState(0)
  const [busy, setBusy] = useState(false)
  const q = useQuery({ queryKey: ['year-moves', year.id], queryFn: () => api.get(`/academic/years/${year.id}/moves`).then(r => r.data.data),
    refetchInterval: (x) => (until > Date.now() && x.state.data?.ready > 0 ? 3000 : false) })
  const d = q.data
  const watching = until > 0 && d?.ready > 0
  useEffect(() => { if (until && d && !d.ready) { setUntil(0); qc.invalidateQueries({ queryKey: ['academic-years-list'] }) } }, [until, d, qc])
  useEffect(() => {
    if (!until) return
    const timer = setTimeout(() => setUntil(0), Math.max(0, until - Date.now()))
    return () => clearTimeout(timer)
  }, [until])
  if (q.isPending) return <Loader type="skeleton" rows={2} />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  if (!d?.started || !(d.moved || d.ready || d.stuck || d.not_promoted_count)) return null

  const apply = () => useUiStore.getState().openConfirm({
    title: t('year_moves.confirm', { year: d.academic_year.name }), description: t('year_moves.confirm_hint', { n: d.ready }), confirmLabel: t('year_moves.apply'),
    onConfirm: async () => {
      setBusy(true)
      try { await api.post(`/academic/years/${year.id}/moves`, { ready: d.ready }); setUntil(Date.now() + WATCH_MS) } catch { /* the interceptor shows it */ }
      finally { setBusy(false); q.refetch() }
    } })
  const stuck = d.classes.filter(c => c.stuck.length)
  const name = (c) => [c.program.name, c.group].filter(Boolean).join(' — ')
  return (
    <Card className="flex flex-col gap-3" data-testid="year-moves">
      <h2 className="font-semibold">{t('year_moves.title', { year: d.academic_year.name })}</h2>
      <p className="text-sm">{t('year_moves.summary', { moved: d.moved, ready: d.ready, stuck: d.stuck, left: d.not_promoted_count })}</p>
      {d.needs_confirm && <p className="text-sm rounded-token bg-primary-soft p-3" role="note">{t('year_moves.first_time')}</p>}
      {d.classes.length > 0 && <div className="overflow-x-auto"><table className="w-full text-sm">
        <thead><tr className="border-b text-content-muted"><th className="text-start py-2">{t('year_moves.new_class')}</th>
          {['ready', 'moved', 'stuck'].map(k => <th key={k} className="text-center px-2">{t(`year_moves.col.${k}`)}</th>)}</tr></thead>
        <tbody>{d.classes.map(c => <tr key={`${c.program.id}:${c.group ?? ''}`} className="border-b h-row"><td dir="auto">{name(c)}</td>
          <td className="text-center"><Ltr>{c.ready}</Ltr></td><td className="text-center"><Ltr>{c.moved}</Ltr></td><td className="text-center"><Ltr>{c.stuck.length}</Ltr></td></tr>)}</tbody>
      </table></div>}
      {watching ? <p className="text-sm" role="status">{t('year_moves.working', { n: d.ready })}</p>
        : d.ready > 0 ? <Button write onClick={apply} loading={busy} className="self-start" data-testid="year-moves-apply"><PlayCircle aria-hidden="true" className="h-4 w-4" />{t('year_moves.apply')}</Button>
        : !d.stuck && !d.not_promoted_count && <p className="text-sm flex items-center gap-2"><CheckCircle2 aria-hidden="true" className="h-4 w-4" />{t('year_moves.all_done')}</p>}
      {stuck.map(c => <People key={`${c.program.id}:${c.group ?? ''}`} title={t('year_moves.stuck_in', { name: name(c) })} students={c.stuck}
        reason={s => t(`year_moves.why.${KNOWN.includes(s.reason) ? s.reason : 'failed'}`)} />)}
      {d.not_promoted.length > 0 && <>
        <p className="text-sm">{t('year_moves.not_promoted_hint')} <Link to="/admin/academic/next-year" className="font-semibold text-primary-fg underline">{t('year_moves.to_promotion')}</Link></p>
        {d.not_promoted.map(c => <People key={c.program.id} title={t('year_moves.not_promoted_in', { name: c.program.name })} students={c.students} />)}
      </>}
    </Card>
  )
}
