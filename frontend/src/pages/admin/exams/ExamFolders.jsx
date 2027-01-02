import { useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { ArrowUp, FileText, Folder, Plus } from 'lucide-react'
import api from '../../../api/axios'
import { useCrud } from '../../../features/academic/useCrud'
import { useExamBase } from '../../../features/exams/examBase'
import ExamBatches from '../../../features/exams/ExamBatches'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import StatusBadge from '../../../components/StatusBadge'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import Ltr from '../../../components/bidi/Ltr'
import DirIcon from '../../../components/DirIcon'
import { GroupForm } from './ExamGroups'
import { batchName } from '../../../lib/batchLabel'

// D323 EXM.1 /admin/exams (and /teacher/exams): one exams page as folders - year > exam group > class > exam (an exam holds one
// or more subjects). A group opens its page (classes, routine, new exam); the exams made before the groups (D297 "old exams")
// keep a folder of their own in their year. The place is kept in the address (?year=&old=1&cls=). /admin/exams/results lands here.
const classKey = (e) => `${e.program_id ?? e.program?.id ?? 0}-${e.batch_id ?? e.batch?.id ?? 0}`
const className = (e) => `${e.program?.name ?? ''}${e.batch ? ` — ${batchName(e.batch)}` : ''}`

export default function ExamFolders() {
  const { t } = useTranslation()
  const { base, isAdmin } = useExamBase()
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const [adding, setAdding] = useState(false)
  const [fixing, setFixing] = useState(false)   // D398 BRD.2: the exams whose batch is not known
  const groups = useQuery({ queryKey: ['exam-groups'], queryFn: () => api.get('/exam-groups').then(r => r.data) })
  const hasOld = (groups.data?.old_exams ?? 0) > 0
  const { list: exams } = useCrud('exams', { params: { exam_group_id: 'none' }, enabled: hasOld })
  const year = params.get('year')
  const old = params.get('old') === '1'
  const cls = params.get('cls')
  const go = (next) => setParams(Object.fromEntries(Object.entries(next).filter(([, v]) => v != null)))
  const olds = useMemo(() => (hasOld ? exams.data ?? [] : []), [hasOld, exams.data])

  const view = useMemo(() => {
    const gs = groups.data?.data ?? []
    if (!year) {
      const years = [...new Set([...gs.map(g => String(g.academic_year)), ...olds.map(e => String(e.academic_year))])].sort((a, b) => b.localeCompare(a))
      return { folders: years.map(y => ({ key: y, name: <Ltr>{y}</Ltr>,
        count: gs.filter(g => String(g.academic_year) === y).reduce((n, g) => n + g.exams_count, 0) + olds.filter(e => String(e.academic_year) === y).length,
        open: () => go({ year: y }) })), files: [] }
    }
    if (!old) {
      const inYear = olds.filter(e => String(e.academic_year) === year)
      const folders = gs.filter(g => String(g.academic_year) === year).map(g => ({ key: `g${g.id}`, name: <span dir="auto">{g.name}</span>, count: g.exams_count,
        sub: g.programs.map(p => p.name).join(', ') || t('exam_groups.no_classes'), open: () => navigate(`${base}/groups/${g.id}`) }))
      if (inYear.length) folders.push({ key: 'old', name: t('exam_groups.old'), count: inYear.length, open: () => go({ year, old: '1' }) })
      return { folders, files: [] }
    }
    const inOld = olds.filter(e => String(e.academic_year) === year)
    if (!cls) {
      const byClass = new Map()
      inOld.forEach(e => { const k = classKey(e); if (!byClass.has(k)) byClass.set(k, { key: k, name: <span dir="auto">{className(e)}</span>, count: 0, open: () => go({ year, old: '1', cls: k }) }); byClass.get(k).count += 1 })
      return { folders: [...byClass.values()], files: [] }
    }
    return { folders: [], files: inOld.filter(e => classKey(e) === cls) }
  }, [groups.data, olds, year, old, cls, base]) // eslint-disable-line react-hooks/exhaustive-deps

  const up = () => go(cls ? { year, old: '1' } : old ? { year } : {})
  const pending = groups.isPending || (hasOld && exams.isPending)
  const crumb = 'rounded-token px-2 py-1 text-primary-fg hover:bg-primary-soft'

  return (
    <div className="flex flex-col gap-4" data-testid="exam-folders">
      <PageHeader title={t('exam_groups.title_merged')} actions={<Button onClick={() => setAdding(true)} data-action="add-group"><Plus aria-hidden="true" className="h-4 w-4" />{t('exam_groups.add')}</Button>} />
      <p className="text-sm text-content-muted">{t('exam_groups.hint')}</p>
      {isAdmin && groups.data?.unset_batches > 0 && (
        <Card className="flex flex-wrap items-center justify-between gap-2" data-testid="unset-batches">
          <p className="min-w-0 flex-1 text-sm">{t('exam_students.unset_n', { n: groups.data.unset_batches })}</p>
          <Button variant="secondary" onClick={() => setFixing(true)} data-action="fix-batches">{t('exam_students.title')}</Button>
        </Card>
      )}
      <Card className="flex flex-wrap items-center gap-2" aria-label={t('results_ws.breadcrumb')} data-testid="exam-breadcrumb">
        <button type="button" className={crumb} onClick={() => go({})}>{t('exam_groups.title_merged')}</button>
        {year && <span className="inline-flex items-center gap-2"><DirIcon icon="next" className="h-4 w-4 text-content-muted" />
          <button type="button" className={crumb} onClick={() => go({ year })}><Ltr>{year}</Ltr></button></span>}
        {old && <span className="inline-flex items-center gap-2"><DirIcon icon="next" className="h-4 w-4 text-content-muted" />
          <button type="button" className={crumb} onClick={() => go({ year, old: '1' })}>{t('exam_groups.old')}</button></span>}
        {cls && <span className="inline-flex items-center gap-2"><DirIcon icon="next" className="h-4 w-4 text-content-muted" />
          <span className="px-2 py-1" dir="auto">{className(olds.find(e => classKey(e) === cls) ?? {})}</span></span>}
        {year && <Button variant="secondary" onClick={up} data-action="back"><ArrowUp aria-hidden="true" className="h-4 w-4" />{t('qbpf.back')}</Button>}
      </Card>

      {groups.isError || exams.isError ? <ErrorState onRetry={() => { groups.refetch(); if (hasOld) exams.refetch() }} />
        : pending ? <Card aria-busy="true"><div className="h-24 animate-pulse rounded-token bg-surface-muted" /></Card>
        : view.folders.length === 0 && view.files.length === 0 ? <Card><EmptyState title={t('exam_groups.none')} /></Card> : (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4" data-testid="exam-grid">
          {view.folders.map(f => (
            <Card key={f.key} className="p-0" data-testid="exam-folder">
              <button type="button" className="flex w-full flex-col items-center gap-2 p-5 text-center hover:bg-primary-soft" onClick={f.open} data-action="open-folder" data-folder={f.key}>
                <Folder aria-hidden="true" className="h-9 w-9 text-primary-fg" />
                <span className="break-words font-semibold">{f.name}</span>
                {f.sub && <span className="text-sm" dir="auto">{f.sub}</span>}
                <span className="text-sm text-content-muted">{t('results_ws.exam_count', { n: f.count })}</span>
              </button>
            </Card>
          ))}
          {view.files.map(e => (
            <Card key={e.id} className="p-0" data-testid="exam-file">
              <button type="button" className="flex w-full flex-col items-center gap-2 p-5 text-center hover:bg-primary-soft" onClick={() => navigate(`${base}/${e.id}`)} data-action="open-exam">
                <FileText aria-hidden="true" className="h-9 w-9 text-primary-fg" />
                <span className="break-words font-semibold" dir="auto">{e.name}</span>
                <span className="text-sm text-content-muted">{t(`exams.types.${e.exam_type}`)}</span>
                <StatusBadge status={e.status} />
              </button>
            </Card>
          ))}
        </div>
      )}
      <ExamBatches open={fixing} onClose={() => setFixing(false)} />
      <GroupForm open={adding} onClose={() => setAdding(false)} suggestions={groups.data?.suggestions ?? []} onSaved={g => navigate(`${base}/groups/${g.id}`)} />
    </div>
  )
}
