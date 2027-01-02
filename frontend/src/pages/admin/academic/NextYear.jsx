import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { UserPlus, ArrowUpCircle, X } from 'lucide-react'
import api from '../../../api/axios'
import { useTerms } from '../../../hooks/useTerms'
import { useUiStore } from '../../../store/uiStore'
import PageHeader from '../../../components/PageHeader'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import List from '../../../ui/variants/List'
import Modal from '../../../ui/variants/Modal'
import { Input, Select } from '../../../components/FormField'
import Ltr from '../../../components/bidi/Ltr'
import { useYears } from '../../../features/academic/useYears'
import StudentForm from '../../../features/students/StudentForm'   // D335 FAF.1: the one admission form
import Check from '../../../features/academic/Check'
import { toFormData, multipart } from '../../../features/students/formData'
import { usePageEdit, usePageRole } from '../../../features/admin-panel/usePageRole'
import { dhakaDay } from '../../../i18n/format'
import { batchName } from '../../../lib/batchLabel'

// D300 (2)(3) AY.2: who is in which class of a coming academic year. Admission (one student, the admission desk) and promotion
// (the principal, many at once, without admission) are independent; everyone keeps the current class until the year switch.
export default function NextYear() {
  const { t } = useTranslation()
  const term = useTerms()
  const qc = useQueryClient()
  const isAdmin = usePageEdit()   // YE.2 (D337 (5), D317 (C)(a)): the admin, or a person with this page ticked "edit", may do every admin action here
  const years = useYears()
  const today = dhakaDay()
  const open = (years.data ?? []).filter(y => y.end_date >= today)
  const [pickedYear, setYear] = useState(null)
  const yearId = pickedYear ?? String((open.find(y => y.is_current && y.promotions_due) ?? open.find(y => !y.is_current) ?? open[0])?.id ?? '')   // D399 YR.1: this year first while promotions into it are due
  const [programId, setProgramId] = useState('')
  const [state, setState] = useState('')   // D317 (E) filters
  const [onlyDue, setOnlyDue] = useState(false)
  const programs = useQuery({ queryKey: ['programs', {}], queryFn: () => api.get('/programs').then(r => r.data.data) })
  const program = (programs.data ?? []).find(p => String(p.id) === String(programId))
  const rows = useQuery({ queryKey: ['year-students', yearId, programId], enabled: Boolean(yearId),
    queryFn: () => api.get(`/academic/years/${yearId}/students`, { params: { program_id: programId || undefined } }).then(r => r.data.data) })
  const [dialog, setDialog] = useState(null)
  const [special, setSpecial] = useState(null)   // D317 (C)(a)
  const refresh = () => qc.invalidateQueries({ queryKey: ['year-students'] })

  const cancel = (r) => useUiStore.getState().openConfirm({
    title: t('next_year.cancel_confirm', { name: r.student.name }), type: 'danger', confirmLabel: t('next_year.cancel'),
    onConfirm: async () => {
      try {
        const receipts = (await api.delete(`/academic/years/${yearId}/students/${r.student.id}`)).data?.data?.receipts ?? []
        if (receipts.length) useUiStore.getState().addToast(t('next_year.refund_hint', { receipts: receipts.join(', ') }))   // D317 (C)(b)
      } catch { /* the interceptor shows it */ } finally { refresh() }
    } })
  const OPEN = ['waiting', 'pending_paid', 'promoted_awaiting_admission', 'confirmed']

  const columns = [
    { key: 'roll', label: t('next_year.roll'), render: r => <Ltr>{r.roll_no ?? '—'}</Ltr> },
    { key: 'name', label: t('students.name'), primary: true, render: r => <span dir="auto">{r.student.name} <span className="text-content-muted text-sm"><Ltr>{r.student.student_id}</Ltr></span></span> },
    { key: 'class', label: term('program'), render: r => <span dir="auto">{r.program.name}{r.group ? ` · ${r.group.name}` : ''}</span> },
    { key: 'now', label: t('next_year.now'), render: r => r.now ? <span dir="auto">{r.now.program} · {r.now.batch} · <Ltr>{r.now.roll_no ?? '—'}</Ltr></span> : '—' },
    { key: 'status', label: t('next_year.status'), render: r => t(`next_year.states.${r.status}`) },   // D317 (E)
    { key: 'due', label: t('next_year.due'), numeric: true, render: r => Number(r.due) > 0 ? <Ltr>{r.due}</Ltr> : '—' },
    { key: 'source', label: t('next_year.source'), render: r => <>{t(`next_year.sources.${r.source}`)}{r.promotion_kind === 'special' && <span className="text-xs text-content-muted"> · {t('next_year.special_mark')}</span>}</> },
    ...(isAdmin ? [{ key: 'act', label: '', action: true, render: r => OPEN.includes(r.status) && (<span className="flex gap-1">
      {!r.promoted_at && r.source !== 'repeat' && r.now && ['waiting', 'pending_paid'].includes(r.status) && <Button variant="ghost" onClick={() => setSpecial(r)}>{t('next_year.special')}</Button>}   {/* D317 (C)(a); YE.2 fix: only a current student whose promotion is still due - not a newcomer or a confirmed place */}
      <Button variant="ghost" onClick={() => cancel(r)} aria-label={`${t('next_year.cancel')} ${r.student.name}`}><X aria-hidden="true" className="h-4 w-4" /></Button></span>) }] : []),
  ]

  if (years.isPending) return <Loader />
  if (years.isError) return <ErrorState onRetry={years.refetch} />
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('next_year.title')} actions={yearId && programId ? <>
        <Button variant="secondary" onClick={() => setDialog('admit')}><UserPlus aria-hidden="true" className="h-4 w-4" />{t('next_year.admit')}</Button>
        {isAdmin && <Button onClick={() => setDialog('promote')}><ArrowUpCircle aria-hidden="true" className="h-4 w-4" />{t('next_year.promote')}</Button>}
      </> : null} />
      {!open.length ? <Card><EmptyState title={t('next_year.no_year')} /></Card> : (
        <Card className="flex flex-col gap-3">
          <div className="flex flex-wrap gap-3">
            <Select label={t('academic.years.year')} value={yearId} onChange={e => setYear(e.target.value)} className="sm:w-48"
              options={open.map(y => ({ value: String(y.id), label: y.is_current ? `${y.name} (${t('academic.years.current')})` : y.name }))} />
            <Select label={term('program')} placeholder={t('common.all')} value={programId} onChange={e => setProgramId(e.target.value)} className="sm:w-56"
              options={(programs.data ?? []).map(p => ({ value: String(p.id), label: p.name }))} />
            <Select label={t('next_year.status')} placeholder={t('next_year.all_states')} value={state} onChange={e => setState(e.target.value)} className="sm:w-56"
              options={['waiting', 'pending_paid', 'promoted_awaiting_admission', 'confirmed'].map(k => ({ value: k, label: t(`next_year.states.${k}`) }))} />
            <label className="flex items-center gap-2 text-sm self-end pb-2"><input type="checkbox" checked={onlyDue} onChange={e => setOnlyDue(e.target.checked)} />{t('next_year.has_due')}</label>
          </div>
          {!programId && <p className="text-sm text-content-muted">{t('next_year.pick_class')}</p>}
          <List columns={columns} rows={(rows.data ?? []).filter(r => (!state || r.status === state) && (!onlyDue || Number(r.due) > 0))} loading={rows.isPending} error={rows.isError} onRetry={rows.refetch} />
        </Card>)}
      <Modal open={dialog === 'admit'} onClose={() => setDialog(null)} title={t('next_year.admit')}>
        {dialog === 'admit' && <Admit yearId={yearId} program={program} onDone={() => { setDialog(null); refresh() }} />}
      </Modal>
      <Modal open={Boolean(special)} onClose={() => setSpecial(null)} title={t('next_year.special')}>
        {special && <SpecialPromotion yearId={yearId} row={special} onDone={() => { setSpecial(null); refresh() }} />}
      </Modal>
      <Modal open={dialog === 'promote'} onClose={() => setDialog(null)} title={t('next_year.promote')}>
        {dialog === 'promote' && <Promote yearId={yearId} program={program} onDone={() => { setDialog(null); refresh() }} />}
      </Modal>
    </div>
  )
}

function GroupPick({ program, value, onChange }) {
  const { t } = useTranslation()
  const groups = useQuery({ queryKey: ['academic-groups'], enabled: Boolean(program?.has_groups), queryFn: () => api.get('/academic-groups', { params: { active: 1 } }).then(r => r.data.data) })
  if (!program?.has_groups) return null
  return <Select label={t('academic.group')} placeholder={t('academic.pick')} value={value} onChange={e => onChange(e.target.value)} options={(groups.data ?? []).map(g => ({ value: String(g.id), label: g.name }))} />
}

function Admit({ yearId, program, onDone }) {
  const { t } = useTranslation()
  const canFind = usePageRole() !== 'teacher'   // the find-and-admit is admin / staff only (D353: and a teacher with this page ticked)
  const [mode, setMode] = useState(canFind ? 'find' : 'new')
  return (
    <div className="flex flex-col gap-3">
      {canFind && <div className="flex gap-2" role="tablist">
        <Button variant={mode === 'find' ? 'primary' : 'ghost'} onClick={() => setMode('find')}>{t('next_year.mode_find')}</Button>
        <Button variant={mode === 'new' ? 'primary' : 'ghost'} onClick={() => setMode('new')}>{t('next_year.mode_new')}</Button>
      </div>}
      {mode === 'find' ? <FindAdmit yearId={yearId} program={program} onDone={onDone} /> : <NewStudent yearId={yearId} program={program} onDone={onDone} />}
    </div>
  )
}

// D332 NYA.4 / D335 FAF.1: a brand-new student, admitted straight into the class (confirmed; an unpaid fee stays due) with the full
// admission form; the class box gives way to this year's class, an optional roll and who referred the student
function NewStudent({ yearId, program, onDone }) {
  const { t } = useTranslation()
  const admin = usePageEdit()
  const [more, setMore] = useState({ roll_no: '', group_id: '', referred: false, referred_by: '', consent_data: true, consent_sms: true })
  const [moreErrors, setMoreErrors] = useState({})
  const set = (k, v) => setMore(m => ({ ...m, [k]: v }))
  const people = useQuery({ queryKey: ['academic-referrers'], enabled: more.referred, queryFn: () => api.get('/academic/referrers').then(r => r.data.data) })
  const onSubmit = async (body, photo, setError) => {
    setMoreErrors({})
    if (program?.has_groups && !more.group_id) { setMoreErrors({ group_id: t('next_year.group_needed') }); return }
    if (more.referred && !more.referred_by) { setMoreErrors({ referred_by: t('next_year.referrer_needed') }); return }
    const extraBody = { program_id: program.id, group_id: more.group_id || undefined, roll_no: more.roll_no || undefined, referred_by: more.referred ? more.referred_by : undefined,
      ...(admin ? { consent_data: more.consent_data, consent_sms: more.consent_sms } : {}) }
    try {
      await api.post(`/academic/years/${yearId}/new-student`, toFormData({ ...body, ...extraBody, photo }), multipart)
      useUiStore.getState().addToast(t('common.saved')); onDone()
    } catch (e) {
      Object.entries(e.response?.data?.errors ?? {}).forEach(([f, m]) => (['roll_no', 'group_id', 'referred_by', 'program_id'].includes(f) ? setMoreErrors(x => ({ ...x, [f]: m[0] })) : setError(f, { message: m[0] })))
    }
  }
  const extra = () => <>
    <div className="sm:col-span-2"><GroupPick program={program} value={more.group_id} onChange={v => set('group_id', v)} />{moreErrors.group_id && <p className="text-xs text-red-600">{moreErrors.group_id}</p>}</div>
    <Input type="number" min="1" max="9999" label={t('next_year.roll')} hint={t('next_year.roll_hint')} error={moreErrors.roll_no} name="roll_no" value={more.roll_no} onChange={e => set('roll_no', e.target.value)} />
    <div className="sm:col-span-2 flex flex-col gap-2">
      <Check label={t('next_year.referred')} checked={more.referred} onChange={e => setMore(m => ({ ...m, referred: e.target.checked, referred_by: '' }))} />
      {more.referred && (people.isPending ? <Loader type="skeleton" rows={1} /> : people.isError ? <ErrorState onRetry={people.refetch} /> : (
        <Select label={t('next_year.referrer')} placeholder={t('academic.pick')} error={moreErrors.referred_by} value={more.referred_by} onChange={e => set('referred_by', e.target.value)}
          options={(Array.isArray(people.data) ? people.data : []).map(u => ({ value: String(u.id), label: u.name }))} />))}
    </div>
    {admin && <fieldset className="sm:col-span-2 flex flex-col gap-1">
      <legend className="text-sm font-medium mb-1">{t('students.consent_title')}</legend>
      <Check label={t('students.consent_data')} checked={more.consent_data} onChange={e => set('consent_data', e.target.checked)} />
      <Check label={t('students.consent_sms')} checked={more.consent_sms} onChange={e => set('consent_sms', e.target.checked)} />
    </fieldset>}
    <p className="text-xs text-content-muted sm:col-span-2">{t('next_year.direct_hint')}</p>
  </>
  return (
    <div className="flex flex-col gap-3" data-testid="new-student-form">
      <p className="text-sm" dir="auto">{t('next_year.new_into', { name: program?.name })}</p>
      <StudentForm extra={extra} onSubmit={onSubmit} limited={!admin} />
    </div>
  )
}

function FindAdmit({ yearId, program, onDone }) {
  const { t } = useTranslation()
  const [q, setQ] = useState('')
  const [groupId, setGroupId] = useState('')
  const [busy, setBusy] = useState(false)
  const search = useQuery({ queryKey: ['students', 'find', q], enabled: q.length >= 2, queryFn: () => api.get('/students', { params: { q, per_page: 8 } }).then(r => r.data.data) })
  const admit = async (s) => {
    setBusy(true)
    try { await api.post(`/academic/years/${yearId}/students`, { student_id: s.id, program_id: program.id, group_id: groupId || null }); useUiStore.getState().addToast(t('common.saved')); onDone() }
    catch { /* the interceptor shows it */ } finally { setBusy(false) }
  }
  return (
    <div className="flex flex-col gap-3">
      <p className="text-sm" dir="auto">{t('next_year.admit_into', { name: program?.name })}</p>
      <GroupPick program={program} value={groupId} onChange={setGroupId} />
      <Input type="search" label={t('fees.find_student')} placeholder={t('students.search_hint')} value={q} onChange={e => setQ(e.target.value)} />
      {q.length >= 2 && (search.isPending ? <Loader type="skeleton" rows={3} /> : search.isError ? <ErrorState onRetry={search.refetch} /> : !search.data.length ? <EmptyState /> : (
        <ul className="flex flex-col gap-1">{search.data.map(s => (
          <li key={s.id}><button data-write="1" type="button" disabled={busy || (program?.has_groups && !groupId)} onClick={() => admit(s)} className="w-full text-start px-3 h-row rounded-token hover:bg-primary-soft flex items-center justify-between gap-2 disabled:opacity-50">
            <span dir="auto">{s.name}</span><span className="text-sm text-content-muted"><Ltr>{s.student_id}</Ltr> · {s.batch?.name}</span></button></li>))}
        </ul>))}
    </div>
  )
}

function Promote({ yearId, program, onDone }) {
  const { t } = useTranslation()
  const term = useTerms()
  const years = useYears()
  // D399 YR.1: into the year that has started the students come from the year before it
  const target = (years.data ?? []).find(y => String(y.id) === String(yearId))
  const current = target?.is_current ? (years.data ?? []).filter(y => y.start_date < target.start_date).sort((a, b) => (a.start_date < b.start_date ? 1 : -1))[0] : (years.data ?? []).find(y => y.is_current)
  const [batchId, setBatchId] = useState('')
  const [groupId, setGroupId] = useState('')
  const [picked, setPicked] = useState({})
  const [busy, setBusy] = useState(false)
  const [sheetId, setSheetId] = useState('')   // D345 FRR.2: last year's published result sheet of the class
  const batches = useQuery({ queryKey: ['batches', { academic_year_id: current?.id }], enabled: Boolean(current),
    queryFn: () => api.get('/batches', { params: { academic_year_id: current.id } }).then(r => r.data.data) })
  const batch = (batches.data ?? []).find(b => String(b.id) === String(batchId))
  const sheets = useQuery({ queryKey: ['year-result-sheets', yearId, batch?.program?.id ?? batch?.program_id], enabled: Boolean(yearId && batch),
    queryFn: () => api.get(`/academic/years/${yearId}/result-sheets`, { params: { program_id: batch?.program?.id ?? batch?.program_id } }).then(r => (Array.isArray(r.data.data) ? r.data.data : [])) })
  const result = Object.fromEntries(((sheets.data ?? []).find(x => String(x.id) === sheetId)?.results ?? []).map(r => [r.student_id, r]))
  const students = useQuery({ queryKey: ['batch-students', batchId], enabled: Boolean(batchId), queryFn: () => api.get(`/batches/${batchId}/students`).then(r => r.data.data) })
  // YE.2 fix: a student who already has a place in this year (promoted or admitted) is shown as such, not offered again
  const placed = useQuery({ queryKey: ['year-students', yearId, ''], enabled: Boolean(yearId),
    queryFn: () => api.get(`/academic/years/${yearId}/students`).then(r => r.data.data) })
  const placeOf = Object.fromEntries((placed.data ?? []).filter(r => r.status !== 'cancelled' && r.student?.id).map(r => [r.student.id, r]))
  const open = (students.data ?? []).filter(s => !placeOf[s.student_id] || (!placeOf[s.student_id].promoted_at && String(placeOf[s.student_id].program?.id) === String(program?.id)))
  const ids = Object.keys(picked).filter(k => picked[k] && open.some(s => String(s.student_id) === k)).map(Number)
  const all = (on) => setPicked(Object.fromEntries(open.map(s => [s.student_id, on])))
  const pickSheet = (v) => {
    setSheetId(v)
    const rs = Object.fromEntries(((sheets.data ?? []).find(x => String(x.id) === v)?.results ?? []).map(r => [r.student_id, r]))
    if (v) setPicked(Object.fromEntries(open.map(s => [s.student_id, Boolean(rs[s.student_id]?.is_pass)])))   // the passed pre-ticked
  }
  const promote = async () => {
    setBusy(true)
    try {
      const { data } = await api.post(`/academic/years/${yearId}/promote`, { program_id: program.id, group_id: groupId || null, student_ids: ids })
      useUiStore.getState().addToast(t('next_year.promoted', { n: data.data.promoted, skipped: data.data.skipped.length }))
      onDone()
    } catch { /* the interceptor shows it */ } finally { setBusy(false) }
  }
  return (
    <div className="flex flex-col gap-3">
      <p className="text-sm" dir="auto">{t('next_year.promote_into', { name: program?.name })}</p>
      <GroupPick program={program} value={groupId} onChange={setGroupId} />
      <Select label={t('next_year.from_section', { unit: term('batch') })} placeholder={t('academic.pick')} value={batchId} onChange={e => { setBatchId(e.target.value); setPicked({}); setSheetId('') }}
        options={(batches.data ?? []).map(b => ({ value: String(b.id), label: `${b.program?.name ?? ''} · ${batchName(b)}` }))} />
      {batchId && sheets.isSuccess && (sheets.data.length ? (
        <Select label={t('next_year.from_sheet')} placeholder={t('next_year.sheet_none')} value={sheetId} onChange={e => pickSheet(e.target.value)}
          options={sheets.data.map(x => ({ value: String(x.id), label: `${x.name} v${x.version}` }))} />
      ) : <p className="text-sm text-content-muted">{t('next_year.no_sheet')}</p>)}
      {batchId && (students.isPending ? <Loader type="skeleton" rows={4} /> : students.isError ? <ErrorState onRetry={students.refetch} /> : !students.data.length ? <EmptyState /> : (
        <div className="flex flex-col gap-1">
          <div className="flex gap-2"><Button variant="ghost" onClick={() => all(true)}>{t('next_year.all')}</Button><Button variant="ghost" onClick={() => all(false)}>{t('next_year.none')}</Button></div>
          {students.data.map(s => {
            const done = !open.includes(s)
            return (
              <label key={s.student_id} className="flex items-center gap-2 h-row">
                <input type="checkbox" disabled={done} checked={!done && Boolean(picked[s.student_id])} onChange={e => setPicked(p => ({ ...p, [s.student_id]: e.target.checked }))} />
                <Ltr>{s.roll_no ?? '—'}</Ltr> <span dir="auto">{s.name}</span>
                {sheetId && result[s.student_id] && !result[s.student_id].is_pass && <span className="text-xs text-danger" data-testid="failed-mark">{t('next_year.failed')}</span>}
                {done && <span className="text-xs text-content-muted" dir="auto">{t('next_year.already_placed', { name: placeOf[s.student_id]?.program?.name ?? '' })}</span>}
              </label>)
          })}
        </div>))}
      <Button write onClick={promote} loading={busy} disabled={!ids.length || (program?.has_groups && !groupId)}>{t('next_year.promote_n', { n: ids.length })}</Button>
    </div>
  )
}

// D317 (C)(a): a special promotion needs a written reason
function SpecialPromotion({ yearId, row, onDone }) {
  const { t } = useTranslation()
  const [reason, setReason] = useState('')
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const save = async () => {
    setBusy(true); setError(null)
    try { await api.post(`/academic/years/${yearId}/students/${row.student.id}/special-promote`, { reason }); onDone() }
    catch (e) { setError(e.response?.data?.errors?.reason?.[0] ?? e.response?.data?.message ?? '') }
    finally { setBusy(false) }
  }
  return (
    <div className="flex flex-col gap-3">
      <p className="text-sm" dir="auto">{row.student.name}</p>
      <p className="text-xs text-content-muted">{t('next_year.special_hint')}</p>
      <Input label={t('next_year.special_reason')} value={reason} onChange={e => setReason(e.target.value)} error={error} />
      <div className="flex justify-end"><Button write onClick={save} loading={busy} disabled={reason.trim().length < 3}>{t('next_year.special_save')}</Button></div>
    </div>
  )
}
