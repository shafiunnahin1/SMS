import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useTerms } from '../../hooks/useTerms'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import StatCard from '../../components/StatCard'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'
import LineChart from '../../components/charts/LineChart'
import BarChart from '../../components/charts/BarChart'
import PrintButton from '../../components/PrintButton'
import { batchLabel } from '../../lib/batchLabel'
import { dhakaMonth } from '../../i18n/format'

// D248 ANL.2: analytics pages, monthly or yearly (the API decides who sees what; D248 access, ANL.1).
// mode: admin (institution, a batch, a student) | accountant (fee figures) | teacher (own batches and their students) | parent (a child) | student (self)
const thisMonth = () => dhakaMonth()
const fmt = (v) => (v === null || v === undefined ? '—' : `${v}%`)
const delta = (cur, prev) => (typeof cur === 'number' && typeof prev === 'number' ? Math.round((cur - prev) * 100) / 100 : undefined)

export function PeriodPicker({ value, onChange, years }) {
  const { t } = useTranslation()
  return (
    <div className="flex flex-wrap items-end gap-3" data-testid="anl-period">
      <div className="flex gap-2" role="group" aria-label={t('anl.period')}>
        {['month', 'year'].map(p => (
          <Button key={p} variant={value.period === p ? 'primary' : 'secondary'} data-period={p} aria-pressed={value.period === p} onClick={() => onChange({ ...value, period: p })}>{t(`anl.${p}`)}</Button>
        ))}
      </div>
      {value.period === 'month'
        ? <Input type="month" name="month" label={t('anl.month')} value={value.month} onChange={e => e.target.value && onChange({ ...value, month: e.target.value })} className="sm:w-48" ltr />
        : years?.length > 0 && <Select name="academic_year" label={t('anl.academic_year')} value={value.academic_year_id ?? ''} placeholder={t('anl.current_year')}
          onChange={e => onChange({ ...value, academic_year_id: e.target.value ? Number(e.target.value) : null })} options={years.map(y => ({ value: y.id, label: y.name }))} className="sm:w-48" />}
    </div>
  )
}

const params = (p) => (p.period === 'year' ? { period: 'year', ...(p.academic_year_id ? { academic_year_id: p.academic_year_id } : {}) } : { period: 'month', month: p.month })

function useAnalytics(key, url, p, enabled = true) {
  return useQuery({ queryKey: ['analytics', key, p], enabled: enabled && !!url, retry: false, queryFn: () => api.get(url, { params: params(p) }).then(r => r.data.data) })
}

function Block({ q, children }) {
  if (q.isPending) return <Card><Loader type="skeleton" rows={4} /></Card>
  if (q.isError) return <Card><ErrorState onRetry={q.refetch} /></Card>
  return children(q.data)
}

function Compare({ data }) {
  const { t } = useTranslation()
  if (!data.period.previous) return null
  return <p className="text-sm text-content-muted" data-testid="anl-compare">{t('anl.compared_with', { label: data.period.previous.label ?? `${data.period.previous.from} – ${data.period.previous.to}` })}</p>
}

export function StudentView({ data }) {
  const { t } = useTranslation()
  const prev = data.previous ?? {}
  const a = data.attendance
  return (
    <div className="flex flex-col gap-4" data-testid="anl-student">
      <p className="font-semibold" dir="auto">{data.student.name}{data.student.batch ? ` · ${data.student.batch}` : ''}</p>
      <Compare data={data} />
      <div className="grid gap-3 sm:grid-cols-3">
        <StatCard label={t('anl.avg_marks')} value={fmt(data.results.avg_percentage)} delta={delta(data.results.avg_percentage, prev.avg_percentage)} hint={t('anl.vs_previous')} />
        <StatCard label={t('anl.attendance_rate')} value={fmt(a.rate)} delta={delta(a.rate, prev.attendance_rate)} hint={t('anl.vs_previous')} />
        <StatCard label={t('anl.weak_subjects')} value={data.results.weak_subjects.length} />
      </div>
      <Card>
        {data.results.exams.length === 0 ? <EmptyState title={t('anl.no_results')} /> : (
          <LineChart data={data.results.exams} xKey="name" yKey="avg_percentage" title={t('anl.result_trend')} />
        )}
      </Card>
      {data.results.subjects.length > 0 && (
        <Card>
          <h3 className="mb-2 font-medium">{t('anl.subjects')}</h3>
          <ul className="flex flex-col gap-1" data-testid="anl-subjects">
            {data.results.subjects.map(s => (
              <li key={s.id} className="flex justify-between gap-3" data-weak={s.weak ? '1' : '0'}>
                <span dir="auto">{s.name}{s.weak && <span className="text-sm text-content-muted"> · {t('anl.weak')}</span>}</span>
                <span dir="ltr">{fmt(s.avg_percentage)} ({s.lowest}–{s.highest})</span>
              </li>
            ))}
          </ul>
        </Card>
      )}
      <Card>
        <p className="mb-2 text-sm text-content-muted">{t('anl.attendance_counts', { present: a.present, late: a.late, absent: a.absent, leave: a.leave })}</p>
        <BarChart data={a.series.filter(x => x.rate !== null)} xKey="bucket" yKey="rate" title={t('anl.attendance_trend')} />
      </Card>
    </div>
  )
}

export function BatchView({ data, onStudent }) {
  const { t } = useTranslation()
  const prev = data.previous ?? {}
  return (
    <div className="flex flex-col gap-4" data-testid="anl-batch">
      <Compare data={data} />
      <div className="grid gap-3 sm:grid-cols-4">
        <StatCard label={t('anl.students')} value={data.students} />
        <StatCard label={t('anl.avg_marks')} value={fmt(data.results.avg_percentage)} delta={delta(data.results.avg_percentage, prev.avg_percentage)} hint={t('anl.vs_previous')} />
        <StatCard label={t('anl.pass_rate')} value={fmt(data.results.pass_rate)} delta={delta(data.results.pass_rate, prev.pass_rate)} hint={t('anl.vs_previous')} />
        <StatCard label={t('anl.attendance_rate')} value={fmt(data.attendance.rate)} delta={delta(data.attendance.rate, prev.attendance_rate)} hint={t('anl.vs_previous')} />
      </div>
      <Card>
        {data.results.exams.length === 0 ? <EmptyState title={t('anl.no_results')} /> : <BarChart data={data.results.exams} xKey="name" yKey="pass_rate" title={t('anl.pass_rate_by_exam')} />}
      </Card>
      <Card><LineChart data={data.attendance.series.filter(x => x.rate !== null)} xKey="bucket" yKey="rate" title={t('anl.attendance_trend')} /></Card>
      {onStudent && data.student_list?.length > 0 && (
        <Card>
          <h3 className="mb-2 font-medium">{t('anl.students')}</h3>
          <ul className="flex flex-col gap-1" data-testid="anl-student-list">
            {data.student_list.map(s => (
              <li key={s.id} className="flex items-center justify-between gap-3">
                <span dir="auto">{s.roll_no ? `${s.roll_no}. ` : ''}{s.name}</span>
                <Button variant="secondary" data-action="open-student" onClick={() => onStudent(s.id)}>{t('anl.open')}</Button>
              </li>
            ))}
          </ul>
        </Card>
      )}
    </div>
  )
}

export function InstitutionView({ data }) {
  const { t } = useTranslation()
  const prev = data.previous ?? {}
  return (
    <div className="flex flex-col gap-4" data-testid="anl-institution">
      <Compare data={data} />
      {data.students && (
        <>
          <div className="grid gap-3 sm:grid-cols-3 lg:grid-cols-5">
            <StatCard label={t('anl.active_students')} value={data.students.active} />
            <StatCard label={t('anl.avg_marks')} value={fmt(data.results.avg_percentage)} delta={delta(data.results.avg_percentage, prev.avg_percentage)} hint={t('anl.vs_previous')} />
            <StatCard label={t('anl.admissions')} value={data.students.admissions} />
            <StatCard label={t('anl.attendance_rate')} value={fmt(data.attendance.rate)} delta={delta(data.attendance.rate, prev.attendance_rate)} hint={t('anl.vs_previous')} />
            <StatCard label={t('anl.pass_rate')} value={fmt(data.results.pass_rate)} delta={delta(data.results.pass_rate, prev.pass_rate)} hint={t('anl.vs_previous')} />
          </div>
          {prev.admissions !== undefined && <p className="text-sm text-content-muted" data-testid="anl-prev-admissions">{t('anl.admissions')} · {t('anl.previous_n', { n: prev.admissions })}</p>}
          <Card><BarChart data={data.students.admission_series} xKey="bucket" yKey="value" title={t('anl.admission_trend')} /></Card>
          <Card><LineChart data={data.attendance.series.filter(x => x.rate !== null)} xKey="bucket" yKey="rate" title={t('anl.attendance_trend')} /></Card>
          <Card>
            <h3 className="mb-2 font-medium">{t('anl.risk')}</h3>
            <ul className="grid gap-2 sm:grid-cols-4" data-testid="anl-risk">
              {Object.entries(data.risk.open).map(([kind, n]) => (
                <li key={kind} data-kind={kind}><span className="text-sm text-content-muted">{t(`anl.risk_kinds.${kind}`)}</span><br />{t('anl.risk_levels', { high: n.high, watch: n.watch })}</li>
              ))}
            </ul>
            <p className="mt-2 text-sm text-content-muted">{t('anl.risk_raised', { n: data.risk.raised })}</p>
          </Card>
        </>
      )}
      {data.fees && (
        <>
          <div className="grid gap-3 sm:grid-cols-3" data-testid="anl-fees">
            <StatCard label={t('anl.collected')} value={data.fees.collected} />
            <StatCard label={t('anl.due')} value={data.fees.due} />
            <StatCard label={t('anl.students_with_due')} value={data.fees.students_with_due} />
          </div>
          {prev.collected !== undefined && <p className="text-sm text-content-muted" data-testid="anl-prev-collected">{t('anl.collected')} · {t('anl.previous_n', { n: prev.collected })}</p>}
          <Card><BarChart data={data.fees.series.map(x => ({ ...x, amount: Number(x.collected) }))} xKey="bucket" yKey="amount" title={t('anl.collection_trend')} /></Card>
        </>
      )}
    </div>
  )
}

// D248 ANL.3: the same figures as a PDF report for the chosen period
function Report({ url, p, name }) {
  const { t } = useTranslation()
  return <div className="self-start" data-testid="anl-pdf"><PrintButton url={url} params={params(p)} filename={`analytics-${name}.pdf`} label={t('anl.pdf')} /></div>
}

function StudentPanel({ id, p, url, pdf }) {
  const q = useAnalytics(['student', id, url], url ?? (id ? `/analytics/students/${id}` : null), p)
  return <><Report url={pdf ?? `/analytics/students/${id}/report.pdf`} p={p} name={`student-${id ?? 'me'}`} /><Block q={q}>{d => <StudentView data={d} />}</Block></>
}

function BatchPanel({ id, p, onStudent }) {
  const q = useAnalytics(['batch', id], id ? `/analytics/batches/${id}` : null, p)
  if (!id) return null
  return <><Report url={`/analytics/batches/${id}/report.pdf`} p={p} name={`batch-${id}`} /><Block q={q}>{d => <BatchView data={d} onStudent={onStudent} />}</Block></>
}

const InstitutionPanel = ({ q, p }) => <><Report url="/analytics/institution.pdf" p={p} name="institution" /><Block q={q}>{d => <InstitutionView data={d} />}</Block></>

export default function Analytics({ mode = 'admin' }) {
  const { t } = useTranslation()
  const term = useTerms()
  const [p, setP] = useState({ period: 'month', month: thisMonth(), academic_year_id: null })
  const [tab, setTab] = useState(mode === 'admin' ? 'institution' : null)
  const [batch, setBatch] = useState(null)
  const [student, setStudent] = useState(null)
  const [child, setChild] = useState(null)

  const years = useQuery({ queryKey: ['academic-years'], enabled: mode === 'admin', retry: false, queryFn: () => api.get('/academic-years').then(r => r.data.data) })
  const batches = useQuery({ queryKey: ['analytics', 'batches', mode], enabled: mode === 'admin' || mode === 'teacher', queryFn: () => api.get(mode === 'teacher' ? '/teacher/batches' : '/batches').then(r => r.data.data) })
  const children = useQuery({ queryKey: ['parent', 'children'], enabled: mode === 'parent', queryFn: () => api.get('/parent/children').then(r => r.data.data) })
  const inst = useAnalytics('institution', '/analytics/institution', p, mode === 'accountant' || (mode === 'admin' && tab === 'institution'))

  const picker = <PeriodPicker value={p} onChange={setP} years={years.data} />
  const batchPick = batches.data && (
    <Select name="batch" label={term('batch')} value={batch ?? ''} placeholder={t('anl.pick')} className="sm:w-64"
      onChange={e => { setBatch(e.target.value ? Number(e.target.value) : null); setStudent(null) }}
      options={batches.data.map(b => ({ value: b.id, label: batchLabel(b) }))} />
  )

  let body
  if (mode === 'accountant') body = <InstitutionPanel q={inst} p={p} />
  else if (mode === 'student') body = <StudentPanel url="/student/analytics" pdf="/student/analytics.pdf" p={p} />
  else if (mode === 'parent') {
    if (children.isPending) body = <Loader type="skeleton" rows={3} />
    else if (children.isError) body = <ErrorState onRetry={children.refetch} />
    else if (!children.data.length) body = <EmptyState />
    else {
      const id = child ?? children.data[0].id
      body = (
        <>
          {children.data.length > 1 && <Select name="child" label={t('anl.child')} value={String(id)} className="sm:w-64"
            onChange={e => setChild(Number(e.target.value))} options={children.data.map(c => ({ value: String(c.id), label: c.name }))} />}
          <StudentPanel id={id} url={`/parent/children/${id}/analytics`} pdf={`/parent/children/${id}/analytics.pdf`} p={p} />
        </>
      )
    }
  } else {
    const drill = (
      <>
        {batches.isPending ? <Loader type="skeleton" rows={2} /> : batches.isError ? <ErrorState onRetry={batches.refetch} /> : batches.data.length === 0 ? <EmptyState /> : batchPick}
        {student
          ? <><Button variant="secondary" data-action="back" onClick={() => setStudent(null)} className="self-start">{t('anl.back_to_batch')}</Button><StudentPanel id={student} p={p} /></>
          : batch ? <BatchPanel id={batch} p={p} onStudent={setStudent} /> : null}
      </>
    )
    body = mode === 'teacher' ? drill : (
      <>
        <div className="flex gap-2" role="tablist">
          {['institution', 'batch'].map(k => <Button key={k} role="tab" aria-selected={tab === k} data-tab={k} variant={tab === k ? 'primary' : 'secondary'} onClick={() => setTab(k)}>{k === 'batch' ? term('batch') : t('anl.institution')}</Button>)}
        </div>
        {tab === 'institution' ? <InstitutionPanel q={inst} p={p} /> : drill}
      </>
    )
  }

  return (
    <div className="flex flex-col gap-4" data-testid="analytics">
      <PageHeader title={t('anl.title')} />
      {picker}
      {body}
    </div>
  )
}
