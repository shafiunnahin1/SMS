import { useState } from 'react'
import { useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router-dom'
import { Plus } from 'lucide-react'
import { useTerms } from '../../../hooks/useTerms'
import { useInstitutionStore } from '../../../store/institutionStore'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import StatusBadge from '../../../components/StatusBadge'
import List from '../../../ui/variants/List'
import Modal from '../../../ui/variants/Modal'
import { Select } from '../../../components/FormField'
import Ltr from '../../../components/bidi/Ltr'
import BatchForm from '../../../features/academic/BatchForm'
import { useCrud } from '../../../features/academic/useCrud'
import { useYears } from '../../../features/academic/useYears'
import { useUiStore } from '../../../store/uiStore'

const STATUSES = ['upcoming', 'running', 'completed', 'archived']

// Step 4.1 /admin/batches: a school's sections, a coaching's batches (the institution's term). A row opens the detail page.
export default function BatchList() {
  const { t } = useTranslation()
  const term = useTerms()
  const navigate = useNavigate()
  const usePrograms = useInstitutionStore(s => s.settings?.use_programs) !== false
  const [programId, setProgramId] = useState('')
  const [status, setStatus] = useState('')
  const qc = useQueryClient()
  const years = useYears()
  const [pickedYear, setYear] = useState(null)
  // D300 (1): the current academic year by default; '' = every year
  const yearId = pickedYear ?? String((years.data ?? []).find(y => y.is_current)?.id ?? '')
  const programs = useCrud('programs', { enabled: usePrograms })
  const { list } = useCrud('batches', { params: { program_id: programId || undefined, status: status || undefined, academic_year_id: yearId || undefined } })
  const nextYear = () => useUiStore.getState().openConfirm({
    title: t('academic.years.next_confirm'), description: t('academic.years.next_hint'), confirmLabel: t('academic.years.next'),
    onConfirm: async () => {
      try { const { data } = await api.post('/academic/years/next'); setYear(String(data.data.id)) } catch { /* the interceptor shows the error */ }
      finally { qc.invalidateQueries({ queryKey: ['academic-years-list'] }) }
    } })
  const [adding, setAdding] = useState(false)
  const columns = [
    { key: 'name', label: t('academic.name'), primary: true, render: r => <span dir="auto">{r.name}</span> },
    ...(usePrograms ? [{ key: 'program', label: term('program'), render: r => <span dir="auto">{r.program?.name}</span> }] : []),
    { key: 'teacher', label: t('academic.class_teacher'), render: r => <span dir="auto">{r.teacher?.name ?? '—'}</span> },
    { key: 'students', label: t('academic.students_count'), render: r => <Ltr>{r.students_count} / {r.max_capacity}</Ltr> },
    { key: 'status', label: t('academic.status'), render: r => <StatusBadge status={r.status} /> },
  ]
  return (
    <div>
      <PageHeader title={term('batches')} actions={<>
        {(years.data ?? []).length > 0 && <Button variant="secondary" onClick={nextYear}><Plus aria-hidden="true" className="h-4 w-4" />{t('academic.years.next')}</Button>}
        <Button onClick={() => setAdding(true)}><Plus aria-hidden="true" className="h-4 w-4" />{t('academic.add_unit', { unit: term('batch') })}</Button>
      </>} />
      <Card className="flex flex-col gap-3">
        <div className="flex flex-wrap gap-3">
          {(years.data ?? []).length > 0 && <Select label={t('academic.years.year')} placeholder={t('common.all')} value={yearId} onChange={e => setYear(e.target.value)} className="sm:w-48"
            options={years.data.map(y => ({ value: String(y.id), label: y.is_current ? `${y.name} (${t('academic.years.current')})` : y.name }))} />}
          {usePrograms && <Select label={term('program')} placeholder={t('common.all')} options={(programs.list.data ?? []).map(p => ({ value: p.id, label: p.name }))} value={programId} onChange={e => setProgramId(e.target.value)} className="sm:w-56" />}
          <Select label={t('academic.status')} placeholder={`${t('academic.statuses.upcoming')} + ${t('academic.statuses.running')}`}
            options={[...STATUSES.map(s => ({ value: s, label: t(`academic.statuses.${s}`) })), { value: 'all', label: t('common.all') }]} value={status} onChange={e => setStatus(e.target.value)} className="sm:w-56" />
        </div>
        <List columns={columns} rows={list.data ?? []} loading={list.isPending} error={list.isError} onRetry={list.refetch} onRowClick={r => navigate(`/admin/batches/${r.id}`)} />
      </Card>
      <Modal open={adding} onClose={() => setAdding(false)} title={t('academic.add_unit', { unit: term('batch') })}>
        {adding && <BatchForm yearId={yearId} onDone={b => { setAdding(false); navigate(`/admin/batches/${b.id}`) }} onCancel={() => setAdding(false)} />}
      </Modal>
    </div>
  )
}
