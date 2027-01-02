import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery } from '@tanstack/react-query'
import { Link, useNavigate } from 'react-router-dom'
import { Plus, FileSpreadsheet, Printer } from 'lucide-react'
import { useModules } from '../../../hooks/useModules'
import api from '../../../api/axios'
import { useTerms } from '../../../hooks/useTerms'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import List from '../../../ui/variants/List'
import { Input, Select } from '../../../components/FormField'
import AddressFilter from '../../../features/students/AddressFilter'   // D318 AFL.1
import Ltr from '../../../components/bidi/Ltr'
import StatusBadge from '../../../components/StatusBadge'
import SessionTag from '../../../components/SessionTag'
import { batchLabel, batchName } from '../../../lib/batchLabel'

// GET /students (Step 4.2; walking-skeleton slice). The batch column label comes from the institution's terms (D5).
export default function StudentList() {
  const { t } = useTranslation()
  const term = useTerms()
  const navigate = useNavigate()
  const { has } = useModules()
  const [q, setQ] = useState('')
  const [page, setPage] = useState(1)
  const [admission, setAdmission] = useState('')   // D275 ADF.4: 'incomplete' lists the admissions waiting for their fee
  const [programId, setProgramId] = useState('')   // owner 2026-12-10: filter by class and section
  const [batchId, setBatchId] = useState('')
  const [addr, setAddr] = useState({})   // D318 AFL.1: the present-address filter
  const [groupId, setGroupId] = useState('')   // D296 (4): only for a class with groups
  const programs = useQuery({ queryKey: ['programs'], queryFn: () => api.get('/programs').then(r => r.data.data) })
  const hasGroups = Boolean((programs.data ?? []).find(p => String(p.id) === programId)?.has_groups)
  const groups = useQuery({ queryKey: ['academic-groups'], queryFn: () => api.get('/academic-groups', { params: { active: 1 } }).then(r => r.data.data), enabled: hasGroups })
  const batches = useQuery({ queryKey: ['batches', { program_id: programId, group_id: groupId }], queryFn: () => api.get('/batches', { params: { program_id: programId || undefined, group_id: groupId || undefined } }).then(r => r.data.data) })
  const query = useQuery({
    queryKey: ['students', q, page, admission, programId, groupId, batchId, addr],
    queryFn: () => api.get('/students', { params: { q: q || undefined, page, admission: admission || undefined,
      program_id: programId || undefined, group_id: groupId || undefined, batch_id: batchId || undefined, addr: Object.keys(addr).length ? addr : undefined } }).then(r => r.data),
    placeholderData: (prev) => prev,
  })
  const columns = [
    { key: 'name', label: t('students.name'), render: r => <span className="inline-flex flex-wrap items-center gap-2"><span dir="auto">{r.name}</span><SessionTag session={r.session} />
      {r.admission_complete === false && <StatusBadge status="admission_incomplete" />}</span> },
    { key: 'student_id', label: t('students.student_id'), render: r => <Ltr>{r.student_id}</Ltr> },
    { key: 'program', label: term('program'), render: r => <span dir="auto">{r.program?.name}</span> },
    { key: 'batch', label: term('batch'), render: r => <span dir="auto">{batchName(r.batch)}</span> },
    { key: 'roll_no', label: t('students.roll'), numeric: true },
    { key: 'guardian_phone', label: t('students.guardian_phone'), render: r => <Ltr>{r.guardian_phone}</Ltr> },
  ]
  return (
    <div>
      <PageHeader title={t('students.title')} actions={<>
        {has('data_migration') && <Link to="/admin/settings/imports" className="inline-flex items-center gap-2 h-10 px-4 rounded-token bg-surface text-content text-sm font-medium [border:1px_solid_var(--line)] hover:bg-surface-muted">
          <FileSpreadsheet aria-hidden="true" className="h-4 w-4" />{t('students.import')}</Link>}
        {/* D361 PRB.2: the whole list (every page, these filters) on A4 */}
        <Link to={`/admin/students/print?f=${encodeURIComponent(JSON.stringify({ q: q || undefined, admission: admission || undefined, program_id: programId || undefined,
          group_id: groupId || undefined, batch_id: batchId || undefined, addr: Object.keys(addr).length ? addr : undefined }))}`} data-testid="print-all"
          className="inline-flex items-center gap-2 h-10 px-4 rounded-token bg-surface text-content text-sm font-medium [border:1px_solid_var(--line)] hover:bg-surface-muted">
          <Printer aria-hidden="true" className="h-4 w-4" />{t('student_print.open')}</Link>
        <Link to="/admin/students/add" className="inline-flex items-center gap-2 h-10 px-4 rounded-token bg-primary text-on-primary text-sm font-medium hover:opacity-90">
          <Plus aria-hidden="true" className="h-4 w-4" />{t('students.add')}
        </Link></>} />
      <Card className="flex flex-col gap-3">
        {query.data?.missing_required > 0 && <p role="status" className="rounded-token bg-primary-soft px-3 py-2 text-sm text-content" data-testid="missing-required">
          {t('sf.missing', { count: query.data.missing_required })}</p>}
        <div className="grid gap-3 sm:grid-cols-4">
          <Input className="sm:col-span-4" type="search" placeholder={t('students.search_hint')} aria-label={t('common.search')} value={q} onChange={e => { setQ(e.target.value); setPage(1) }} />
          <Select aria-label={t('students.admission_incomplete')} value={admission} onChange={e => { setAdmission(e.target.value); setPage(1) }} data-testid="admission-filter"
            options={[{ value: '', label: t('students.filter_all') }, { value: 'incomplete', label: t('students.filter_incomplete') }]} />
          <Select aria-label={term('program')} value={programId} onChange={e => { setProgramId(e.target.value); setGroupId(''); setBatchId(''); setPage(1) }} data-testid="program-filter"
            options={[{ value: '', label: `${term('program')}: ${t('common.all')}` }, ...(programs.data ?? []).map(p => ({ value: String(p.id), label: p.name }))]} />
          {hasGroups && <Select aria-label={t('academic.group')} value={groupId} onChange={e => { setGroupId(e.target.value); setBatchId(''); setPage(1) }} data-testid="group-filter"
            options={[{ value: '', label: `${t('academic.group')}: ${t('common.all')}` }, ...(groups.data ?? []).map(g => ({ value: String(g.id), label: g.name }))]} />}
          <Select aria-label={term('batch')} value={batchId} onChange={e => { setBatchId(e.target.value); setPage(1) }} data-testid="batch-filter"
            options={[{ value: '', label: `${term('batch')}: ${t('common.all')}` }, ...(batches.data ?? []).map(b => ({ value: String(b.id), label: batchLabel(b, { withProgram: !programId }) }))]} />
          <AddressFilter value={addr} onChange={a => { setAddr(a); setPage(1) }} />
        </div>
        <List columns={columns} rows={query.data?.data ?? []} onRowClick={r => navigate(`/admin/students/${r.id}`)} loading={query.isPending} error={query.isError} onRetry={query.refetch}
          pagination={query.data?.meta ? { page: query.data.meta.current_page, last: query.data.meta.last_page, onChange: setPage } : null} />
      </Card>
    </div>
  )
}
