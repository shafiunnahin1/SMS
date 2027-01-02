import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router-dom'
import { useTerms } from '../../../hooks/useTerms'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import StatusBadge from '../../../components/StatusBadge'
import List from '../../../ui/variants/List'
import Ltr from '../../../components/bidi/Ltr'
import { useExamBase } from '../../../features/exams/examBase'
import RowActions from '../../../features/academic/RowActions'
import { useCrud } from '../../../features/academic/useCrud'
import { batchName } from '../../../lib/batchLabel'

export const EXAM_TYPES = ['term', 'class_test', 'weekly', 'model_test', 'admission']

// Step 4.5: exams of a class/course (or one batch). D297 EXG.3: this list now shows only the old exams (made before exam groups,
// /admin/exams/old) - nothing was moved or deleted; new exams are made inside an exam group. A row opens the exam.
export default function ExamList() {
  const { t } = useTranslation()
  const term = useTerms()
  const navigate = useNavigate()
  const { base } = useExamBase()
  const { list, remove } = useCrud('exams', { params: { exam_group_id: 'none' } })
  const columns = [
    { key: 'name', label: t('exams.name'), primary: true, render: r => <span dir="auto">{r.name}</span> },
    { key: 'program', label: term('program'), render: r => <span dir="auto">{r.program?.name}{r.batch ? ` — ${batchName(r.batch)}` : ''}</span> },
    { key: 'exam_type', label: t('exams.type'), render: r => t(`exams.types.${r.exam_type}`) },
    { key: 'academic_year', label: t('exams.year'), render: r => <Ltr>{r.academic_year}</Ltr> },
    { key: 'status', label: t('academic.status'), render: r => <StatusBadge status={r.status} /> },
    { key: 'actions', label: t('common.actions'), action: true, render: r => <RowActions name={r.name} onDelete={r.has_results ? null : () => remove(r)} /> },
  ]
  return (
    <div>
      <PageHeader title={t('exam_groups.old')} actions={<Link to={base} className="text-sm underline">{t('exam_groups.title')}</Link>} />
      <p className="mb-3 text-sm text-content-muted">{t('exam_groups.old_hint')}</p>
      <Card><List columns={columns} rows={list.data ?? []} loading={list.isPending} error={list.isError} onRetry={list.refetch} onRowClick={r => navigate(`${base}/${r.id}`)} /></Card>
    </div>
  )
}
