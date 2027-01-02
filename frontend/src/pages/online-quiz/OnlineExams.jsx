import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useTerms } from '../../hooks/useTerms'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import Ltr from '../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input, Select, Textarea } from '../../components/FormField'
import { useStaffCan } from '../../features/staff/StaffDepartment'
import { useAuthStore } from '../../store/authStore'
import { usePageRole } from '../../features/admin-panel/usePageRole'
import Tabs from '../../ui/variants/Tabs'
import { batchName } from '../../lib/batchLabel'

const fieldErrors = (e) => Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, m]) => [k, m[0]]))
const TOGGLES = ['shuffle_questions', 'show_result_instantly', 'timed_scoring', 'auto_advance', 'no_back', 'require_fullscreen']
const LETTERS = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H']
const pad = (n) => String(n).padStart(2, '0')
const local = (iso) => { if (!iso) return ''; const d = new Date(iso); return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}` }
const when = (iso) => iso ? local(iso).replace('T', ' ') : ''
const BLANK = { program_id: '', batch_id: '', subject_id: '', title: '', description: '', duration_minutes: '30', pass_marks: '', start_time: '', end_time: '',
  questions_per_page: '', proctor_mode: 'none', shuffle_questions: true, show_result_instantly: false, timed_scoring: false, auto_advance: false, no_back: false, require_fullscreen: false }
const QBLANK = { question: '', type: 'mcq', options: ['', '', '', ''], correct_answer: 'A', marks: '1', min_marks: '', time_limit_seconds: '', explanation: '' }

// D247 OQZ.2 /admin/quiz, /teacher/quiz, /staff/quiz: online exams - list, add / edit (target, window, toggles: timed scoring, page size,
// auto page change, no way back, full screen, camera), questions (one by one or pasted in bulk with a preview) until the first student
// starts, publish (the camera fee is taken from the central wallet), results with ranks and full-screen exits (printable), marking
// short answers. A teacher sees only their own exams; read-only staff change nothing.
export default function OnlineExams() {
  const { t } = useTranslation()
  const terms = useTerms()
  const qc = useQueryClient()
  const canManage = useStaffCan('staff.online_quiz.manage')
  const [tab, setTab] = useState('list')
  const [open, setOpen] = useState(null)
  const [view, setView] = useState('questions')
  const [f, setF] = useState(BLANK)
  const [editing, setEditing] = useState(null)
  const [errors, setErrors] = useState({})
  const exams = useQuery({ queryKey: ['oqz', 'list'], queryFn: () => api.get('/online-exams').then(r => r.data.data) })
  const options = useQuery({ queryKey: ['oqz', 'options'], enabled: canManage, queryFn: () => api.get('/online-exams/options').then(r => r.data.data) })
  const toast = (m, type) => useUiStore.getState().addToast(m, type)
  const refresh = () => qc.invalidateQueries({ queryKey: ['oqz'] })
  const set = (k) => (e) => setF({ ...f, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value })

  const save = async (e) => {
    e.preventDefault(); setErrors({})
    const body = Object.fromEntries(Object.entries(f).map(([k, v]) => [k, v === '' ? null : v]))
    try {
      const r = editing ? await api.put(`/online-exams/${editing}`, body) : await api.post('/online-exams', body)
      setF(BLANK); setEditing(null); refresh(); toast(t('oqz.saved'), 'success'); setTab('list'); if (!editing) { setOpen(r.data.data.id); setView('questions') }
    } catch (err) { setErrors(fieldErrors(err)) }
  }
  const edit = (x) => { setEditing(x.id); setF(Object.fromEntries(Object.keys(BLANK).map(k => [k, k.endsWith('_time') ? local(x[k]) : (x[k] ?? '')]))); setErrors({}); setOpen(null); setTab('add') }
  const remove = (x) => useUiStore.getState().openConfirm({ title: t('oqz.delete'), description: t('oqz.delete_hint', { title: x.title }), confirmLabel: t('oqz.delete'), type: 'danger',
    onConfirm: async () => { try { await api.delete(`/online-exams/${x.id}`); refresh() } catch { /* interceptor */ } } })
  const publish = (x) => useUiStore.getState().openConfirm({ title: t('oqz.publish'), description: x.proctor_mode !== 'none' ? t('oqz.publish_fee_hint') : t('oqz.publish_hint'), confirmLabel: t('oqz.publish'),
    onConfirm: async () => { try { await api.post(`/online-exams/${x.id}/publish`); refresh(); toast(t('oqz.published'), 'success') } catch { /* interceptor */ } } })

  const o = options.data ?? { programs: [], batches: [], subjects: [] }
  const exam = (exams.data ?? []).find(x => x.id === open)
  const tabs = ['list', ...(canManage ? ['add'] : [])]
  return (
    <div className="flex flex-col gap-4" data-testid="online-exams">
      <PageHeader title={t('oqz.title')}
        tabs={<Tabs items={tabs.map(k => ({ key: k, label: t(`oqz.tabs.${k}`) }))} value={tab} onChange={(k) => { setTab(k); setOpen(null); if (k === 'add' && !editing) setF(BLANK) }} label={t('oqz.title')} />} />
      {tab === 'list' && !open && <Card>
        {exams.isPending ? <Loader type="skeleton" rows={3} /> : exams.isError ? <ErrorState onRetry={exams.refetch} /> : !exams.data.length ? <EmptyState title={t('oqz.none')} /> : (
          <ul className="flex flex-col divide-y divide-line" data-testid="exams">{exams.data.map(x => (
            <li key={x.id} className="py-2 flex flex-col gap-1" data-testid="exam">
              <div className="flex flex-wrap items-center gap-2">
                <span className="font-medium" dir="auto">{x.title}</span>
                <span className="rounded-full bg-surface-muted px-2 py-0.5 text-xs">{t(`oqz.state.${x.state}`)}</span>
                {x.proctor_mode !== 'none' && <span className="text-xs text-content-muted">{t(`oqz.proctor.${x.proctor_mode}`)}</span>}
                {x.timed_scoring && <span className="text-xs text-content-muted">{t('oqz.f.timed_scoring')}</span>}
              </div>
              <p className="text-sm text-content-muted" dir="auto">{[x.batch ?? x.program, x.subject, x.created_by].filter(Boolean).join(' · ')} · <Ltr>{when(x.start_time)} – {when(x.end_time)}</Ltr></p>
              <p className="text-xs">{t('oqz.counts', { q: x.questions_count, marks: x.total_marks ?? 0, a: x.attempts_count })}{x.charged_amount && <> · {t('oqz.charged')}: <Ltr>{x.charged_amount}</Ltr></>}</p>
              <div className="flex flex-wrap gap-2">
                <Button variant="ghost" onClick={() => { setOpen(x.id); setView('questions') }} data-action="questions">{t('oqz.questions')}</Button>
                {x.status === 'published' && <Button variant="ghost" onClick={() => { setOpen(x.id); setView('results') }} data-action="results">{t('oqz.results')}</Button>}
                {canManage && !x.attempts_count && <Button variant="ghost" onClick={() => edit(x)} data-action="edit">{t('oqz.edit')}</Button>}
                {canManage && x.status === 'draft' && <Button variant="ghost" onClick={() => publish(x)} data-action="publish">{t('oqz.publish')}</Button>}
                {canManage && x.status === 'draft' && <Button variant="ghost" onClick={() => remove(x)} data-action="delete">{t('oqz.delete')}</Button>}
              </div>
            </li>
          ))}</ul>
        )}
      </Card>}
      {tab === 'list' && open && exam && <div className="flex flex-col gap-3">
        <div className="flex flex-wrap items-center gap-2 print:hidden">
          <Button variant="ghost" onClick={() => setOpen(null)}>{t('oqz.back')}</Button>
          <h2 className="font-semibold" dir="auto">{exam.title}</h2>
        </div>
        {view === 'questions' ? <Questions exam={exam} canManage={canManage && !exam.attempts_count} onChange={refresh} /> : <Results exam={exam} canManage={canManage} />}
      </div>}
      {tab === 'add' && canManage && <Card>
        <form onSubmit={save} className="grid gap-3 sm:grid-cols-2" data-testid="exam-form">
          <Input name="title" label={t('oqz.f.title')} value={f.title} onChange={set('title')} error={errors.title} required className="sm:col-span-2" />
          <Select name="program_id" label={terms('program')} placeholder={t('oqz.pick')} value={f.program_id} onChange={(e) => setF({ ...f, program_id: e.target.value, batch_id: '', subject_id: '' })} error={errors.program_id} required
            options={o.programs.map(p => ({ value: p.id, label: p.name }))} />
          <Select name="batch_id" label={terms('batch')} placeholder={t('oqz.whole', { program: terms('program') })} value={f.batch_id} onChange={set('batch_id')} error={errors.batch_id}
            options={o.batches.filter(b => String(b.program_id) === String(f.program_id)).map(b => ({ value: b.id, label: batchName(b) }))} />
          <Select name="subject_id" label={t('oqz.f.subject')} placeholder={t('oqz.pick')} value={f.subject_id} onChange={set('subject_id')} error={errors.subject_id} required
            options={o.subjects.filter(s => !s.program_id || String(s.program_id) === String(f.program_id)).map(s => ({ value: s.id, label: s.name }))} />
          <Input name="duration_minutes" type="number" ltr label={t('oqz.f.duration_minutes')} value={f.duration_minutes} onChange={set('duration_minutes')} error={errors.duration_minutes} required />
          <Input name="start_time" type="datetime-local" ltr label={t('oqz.f.start_time')} value={f.start_time} onChange={set('start_time')} error={errors.start_time} required />
          <Input name="end_time" type="datetime-local" ltr label={t('oqz.f.end_time')} value={f.end_time} onChange={set('end_time')} error={errors.end_time} required />
          <Input name="pass_marks" type="number" ltr label={t('oqz.f.pass_marks')} value={f.pass_marks} onChange={set('pass_marks')} error={errors.pass_marks} />
          <Input name="questions_per_page" type="number" ltr label={t('oqz.f.questions_per_page')} hint={t('oqz.per_page_hint')} value={f.questions_per_page} onChange={set('questions_per_page')} error={errors.questions_per_page} />
          <Select name="proctor_mode" label={t('oqz.f.proctor_mode')} value={f.proctor_mode} onChange={set('proctor_mode')} error={errors.proctor_mode} disabled={!!editing && exams.data?.find(x => x.id === editing)?.status !== 'draft'}
            options={['none', 'photo', 'video'].map(k => ({ value: k, label: t(`oqz.proctor.${k}`) }))} />
          {f.proctor_mode !== 'none' && <p className="text-sm text-content-muted sm:col-span-2">{t('oqz.fee_hint')}</p>}
          <fieldset className="flex flex-col gap-2 sm:col-span-2">
            {TOGGLES.map(k => <label key={k} className="flex items-start gap-2 text-sm">
              <input type="checkbox" name={k} checked={!!f[k]} onChange={set(k)} className="mt-1" />
              <span><span className="font-medium">{t(`oqz.f.${k}`)}</span> <span className="text-content-muted">{t(`oqz.h.${k}`)}</span></span>
            </label>)}
          </fieldset>
          <Textarea name="description" label={t('oqz.f.description')} value={f.description ?? ''} onChange={set('description')} error={errors.description} className="sm:col-span-2" />
          <div className="flex gap-2 sm:col-span-2">
            <Button type="submit" data-action="save">{t('oqz.save')}</Button>
            {editing && <Button variant="ghost" onClick={() => { setEditing(null); setF(BLANK); setTab('list') }}>{t('oqz.cancel')}</Button>}
          </div>
        </form>
      </Card>}
    </div>
  )
}

function Questions({ exam, canManage, onChange }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const list = useQuery({ queryKey: ['oqz', 'questions', exam.id], queryFn: () => api.get(`/online-exams/${exam.id}/questions`).then(r => r.data.data) })
  const [q, setQ] = useState(QBLANK)
  const [editing, setEditing] = useState(null)
  const [errors, setErrors] = useState({})
  const [bulk, setBulk] = useState({ text: '', marks: '1', preview: null })
  const timed = exam.timed_scoring || exam.auto_advance
  const refresh = () => { qc.invalidateQueries({ queryKey: ['oqz', 'questions', exam.id] }); onChange() }
  const set = (k) => (e) => setQ({ ...q, [k]: e.target.value })
  const save = async (e) => {
    e.preventDefault(); setErrors({})
    const body = { ...Object.fromEntries(Object.entries(q).map(([k, v]) => [k, v === '' ? null : v])), options: q.type === 'mcq' ? q.options.filter(x => x.trim() !== '') : null }
    try {
      if (editing) await api.put(`/online-exam-questions/${editing}`, body); else await api.post(`/online-exams/${exam.id}/questions`, body)
      setQ(QBLANK); setEditing(null); refresh(); useUiStore.getState().addToast(t('oqz.saved'), 'success')
    } catch (err) { setErrors(fieldErrors(err)) }
  }
  const edit = (x) => { setEditing(x.id); setErrors({}); setQ({ ...QBLANK, ...Object.fromEntries(Object.entries(x).map(([k, v]) => [k, v ?? ''])), options: x.options ?? ['', '', '', ''], marks: String(x.marks) }) }
  const remove = async (x) => { try { await api.delete(`/online-exam-questions/${x.id}`); refresh() } catch { /* interceptor */ } }
  const preview = async () => { try { const r = await api.post(`/online-exams/${exam.id}/questions/bulk`, { text: bulk.text }); setBulk({ ...bulk, preview: r.data.data }) } catch { /* interceptor */ } }
  const addBulk = async () => {
    try { const r = await api.post(`/online-exams/${exam.id}/questions/bulk`, { text: bulk.text, marks: bulk.marks || null, save: true }); setBulk({ text: '', marks: '1', preview: null }); refresh(); useUiStore.getState().addToast(r.data.message, 'success') } catch { /* interceptor */ }
  }
  const total = (list.data ?? []).reduce((s, x) => s + Number(x.marks), 0)
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card className="flex flex-col gap-2">
        <h3 className="font-semibold">{t('oqz.questions')} · {t('oqz.total_marks', { n: total })}</h3>
        {!canManage && exam.attempts_count > 0 && <p className="text-sm text-content-muted">{t('oqz.frozen')}</p>}
        {list.isPending ? <Loader type="skeleton" rows={3} /> : list.isError ? <ErrorState onRetry={list.refetch} /> : !list.data.length ? <EmptyState title={t('oqz.no_questions')} /> : (
          <ol className="flex flex-col divide-y divide-line" data-testid="questions">{list.data.map((x, n) => (
            <li key={x.id} className="py-2 flex flex-col gap-1" data-testid="question">
              <p dir="auto"><Ltr>{n + 1}.</Ltr> {x.question}</p>
              {x.options && <ul className="text-sm">{x.options.map((op, k) => <li key={k} className={LETTERS[k] === x.correct_answer ? 'font-semibold' : ''} dir="auto"><Ltr>{LETTERS[k]}.</Ltr> {op}</li>)}</ul>}
              <p className="text-xs text-content-muted">{t(`oqz.types.${x.type}`)} · {x.type !== 'mcq' && <>{t('oqz.answer')}: <span dir="auto">{x.type === 'true_false' ? t(`oqz.tf.${x.correct_answer}`) : x.correct_answer}</span> · </>}
                {x.min_marks != null ? t('oqz.marks_range', { min: x.min_marks, max: x.marks }) : t('oqz.marks_n', { n: x.marks })}{x.time_limit_seconds && <> · {t('oqz.seconds_n', { n: x.time_limit_seconds })}</>}</p>
              {canManage && <div className="flex gap-2"><Button variant="ghost" onClick={() => edit(x)} data-action="edit-question">{t('oqz.edit')}</Button><Button variant="ghost" onClick={() => remove(x)} data-action="delete-question">{t('oqz.delete')}</Button></div>}
            </li>
          ))}</ol>
        )}
      </Card>
      {canManage && <div className="flex flex-col gap-4">
        <Card>
          <form onSubmit={save} className="flex flex-col gap-3" data-testid="question-form">
            <h3 className="font-semibold">{editing ? t('oqz.edit_question') : t('oqz.add_question')}</h3>
            <Textarea name="question" label={t('oqz.f.question')} rows={2} value={q.question} onChange={set('question')} error={errors.question} required />
            <Select name="type" label={t('oqz.f.type')} value={q.type} onChange={(e) => setQ({ ...q, type: e.target.value, correct_answer: e.target.value === 'mcq' ? 'A' : e.target.value === 'true_false' ? 'true' : '' })} error={errors.type}
              options={['mcq', 'true_false', ...(exam.timed_scoring ? [] : ['short_answer'])].map(k => ({ value: k, label: t(`oqz.types.${k}`) }))} />
            {q.type === 'mcq' && <div className="grid gap-2 sm:grid-cols-2">{q.options.map((op, k) => (
              <Input key={k} name={`option_${k}`} label={`${t('oqz.option')} ${LETTERS[k]}`} value={op} onChange={(e) => setQ({ ...q, options: q.options.map((v, j) => j === k ? e.target.value : v) })} error={errors[`options.${k}`]} />
            ))}{q.options.length < 8 && <Button variant="ghost" onClick={() => setQ({ ...q, options: [...q.options, ''] })}>{t('oqz.add_option')}</Button>}</div>}
            {q.type === 'mcq' && <Select name="correct_answer" label={t('oqz.answer')} value={q.correct_answer} onChange={set('correct_answer')} error={errors.correct_answer}
              options={q.options.map((v, k) => ({ value: LETTERS[k], label: `${LETTERS[k]}${v ? ` — ${v}` : ''}` })).filter((_, k) => q.options[k].trim() !== '')} />}
            {q.type === 'true_false' && <Select name="correct_answer" label={t('oqz.answer')} value={q.correct_answer} onChange={set('correct_answer')} error={errors.correct_answer} options={['true', 'false'].map(k => ({ value: k, label: t(`oqz.tf.${k}`) }))} />}
            {q.type === 'short_answer' && <Input name="correct_answer" label={t('oqz.model_answer')} value={q.correct_answer} onChange={set('correct_answer')} error={errors.correct_answer} required />}
            <div className="grid gap-2 sm:grid-cols-3">
              <Input name="marks" type="number" ltr label={exam.timed_scoring ? t('oqz.f.max_marks') : t('oqz.f.marks')} value={q.marks} onChange={set('marks')} error={errors.marks} required />
              {exam.timed_scoring && <Input name="min_marks" type="number" ltr label={t('oqz.f.min_marks')} value={q.min_marks} onChange={set('min_marks')} error={errors.min_marks} required />}
              {timed && <Input name="time_limit_seconds" type="number" ltr label={t('oqz.f.time_limit_seconds')} value={q.time_limit_seconds} onChange={set('time_limit_seconds')} error={errors.time_limit_seconds} required />}
            </div>
            {exam.timed_scoring && <p className="text-xs text-content-muted">{t('oqz.timed_hint')}</p>}
            <Textarea name="explanation" label={t('oqz.f.explanation')} rows={2} value={q.explanation ?? ''} onChange={set('explanation')} error={errors.explanation} />
            <div className="flex gap-2"><Button type="submit" data-action="save-question">{t('oqz.save')}</Button>
              {editing && <Button variant="ghost" onClick={() => { setEditing(null); setQ(QBLANK) }}>{t('oqz.cancel')}</Button>}</div>
          </form>
        </Card>
        {!timed && <Card className="flex flex-col gap-2" data-testid="bulk">
          <h3 className="font-semibold">{t('oqz.bulk_title')}</h3>
          <p className="text-xs text-content-muted">{t('oqz.bulk_hint')}</p>
          <Textarea name="bulk" rows={6} value={bulk.text} onChange={(e) => setBulk({ ...bulk, text: e.target.value, preview: null })} aria-label={t('oqz.bulk_title')} />
          <div className="flex flex-wrap items-end gap-2">
            <Input name="bulk_marks" type="number" ltr label={t('oqz.marks_each')} value={bulk.marks} onChange={(e) => setBulk({ ...bulk, marks: e.target.value })} className="w-28" />
            <Button variant="secondary" onClick={preview} disabled={!bulk.text.trim()} data-action="preview">{t('oqz.preview')}</Button>
            {bulk.preview?.ready > 0 && <Button onClick={addBulk} data-action="add-bulk">{t('oqz.add_n', { n: bulk.preview.ready })}</Button>}
          </div>
          {bulk.preview && <ol className="flex flex-col gap-1 text-sm" data-testid="bulk-preview">{bulk.preview.questions.map((x, k) => (
            <li key={k} className={x.type && x.correct_answer ? '' : 'text-content-muted'} dir="auto"><Ltr>{k + 1}.</Ltr> {x.question} {!(x.type && x.correct_answer) && <span>({t('oqz.incomplete')})</span>}</li>
          ))}</ol>}
        </Card>}
      </div>}
    </div>
  )
}

function Results({ exam, canManage }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const res = useQuery({ queryKey: ['oqz', 'results', exam.id], queryFn: () => api.get(`/online-exams/${exam.id}/results`).then(r => r.data.data) })
  const [attempt, setAttempt] = useState(null)
  const one = useQuery({ queryKey: ['oqz', 'attempt', attempt], enabled: !!attempt, queryFn: () => api.get(`/exam-attempts/${attempt}`).then(r => r.data.data) })
  const [marks, setMarks] = useState({})
  const [reason, setReason] = useState('')
  const [showRec, setShowRec] = useState(false)
  const isAdmin = usePageRole() === 'admin'   // D353 (3): also a person with this page ticked
  const mine = useAuthStore((s) => s.user?.id) === exam.created_by_id
  const examiner = isAdmin || mine
  const rec = useQuery({ queryKey: ['oqz', 'recordings', attempt], enabled: !!attempt && showRec, queryFn: () => api.get(`/exam-attempts/${attempt}/recordings`).then(r => r.data.data) })
  const after = (m) => { qc.invalidateQueries({ queryKey: ['oqz'] }); useUiStore.getState().addToast(m, 'success') }
  const cancel = async () => { try { const r = await api.patch(`/exam-attempts/${attempt}/cancel`, { reason }); setReason(''); after(r.data.message) } catch { /* interceptor */ } }
  const restore = async () => { try { const r = await api.patch(`/exam-attempts/${attempt}/restore`); after(r.data.message) } catch { /* interceptor */ } }
  const grade = async () => {
    const body = Object.fromEntries(Object.entries(marks).filter(([, v]) => v !== ''))
    if (!Object.keys(body).length) return
    try { await api.patch(`/exam-attempts/${attempt}/grade`, { marks: body }); setMarks({}); qc.invalidateQueries({ queryKey: ['oqz'] }); useUiStore.getState().addToast(t('oqz.saved'), 'success') } catch { /* interceptor */ }
  }
  return (
    <div className="grid gap-4 lg:grid-cols-2">
      <Card className="flex flex-col gap-2">
        <div className="flex flex-wrap items-center gap-2">
          <h3 className="font-semibold">{t('oqz.results')}</h3>
          <Button variant="secondary" className="print:hidden" onClick={() => window.print()} data-action="print">{t('oqz.print')}</Button>
        </div>
        {res.isPending ? <Loader type="skeleton" rows={3} /> : res.isError ? <ErrorState onRetry={res.refetch} /> : !res.data.students.length ? <EmptyState title={t('oqz.no_students')} /> : <>
          <p className="text-sm text-content-muted">{t('oqz.sat_n', { n: res.data.sat, of: res.data.students.length, marks: res.data.total_marks })}</p>
          <div className="overflow-x-auto"><table className="w-full text-sm" data-testid="results">
            <thead><tr className="text-start"><th className="text-start">{t('oqz.rank')}</th><th className="text-start">{t('oqz.student')}</th><th className="text-start">{t('oqz.score')}</th><th className="text-start">{t('oqz.status_h')}</th><th className="text-start">{t('oqz.exits')}</th></tr></thead>
            <tbody>{res.data.students.map(s => <tr key={s.student_id} className="border-t border-line" data-student={s.student_id}>
              <td><Ltr>{s.rank ?? '–'}</Ltr></td>
              <td>{s.attempt_id ? <button type="button" className="underline print:no-underline" onClick={() => { setAttempt(s.attempt_id); setMarks({}) }} data-attempt={s.attempt_id}>{s.name}</button> : <span dir="auto">{s.name}</span>}</td>
              <td><Ltr>{s.score ?? '–'}{s.percentage != null && ` (${s.percentage}%)`}</Ltr></td>
              <td>{t(`oqz.attempt.${s.status}`)}{s.to_mark > 0 && <> · {t('oqz.to_mark', { n: s.to_mark })}</>}{s.passed === false && <> · {t('oqz.failed')}</>}</td>
              <td><Ltr>{s.exits ?? 0}</Ltr></td>
            </tr>)}</tbody>
          </table></div>
        </>}
      </Card>
      {attempt && <Card className="flex flex-col gap-2 print:hidden" data-testid="attempt">
        {one.isPending ? <Loader type="skeleton" rows={3} /> : one.isError ? <ErrorState onRetry={one.refetch} /> : <>
          <div className="flex flex-wrap items-center gap-2"><h3 className="font-semibold" dir="auto">{one.data.name}</h3><span className="text-sm"><Ltr>{one.data.score ?? '–'}</Ltr></span>
            <Button variant="ghost" onClick={() => { setAttempt(null); setShowRec(false) }}>{t('oqz.close')}</Button></div>
          {one.data.status === 'cancelled' && <p className="text-sm" data-testid="cancelled-note">{t('oqz.cancelled_note', { reason: one.data.cancel_reason ?? '' })}
            {isAdmin && canManage && <> <Button variant="secondary" onClick={restore} data-action="restore">{t('oqz.restore')}</Button></>}</p>}
          {canManage && examiner && one.data.status !== 'cancelled' && one.data.status !== 'in_progress' && <div className="flex flex-wrap items-end gap-2" data-testid="cancel-box">
            <Input name="reason" label={t('oqz.cancel_reason')} value={reason} onChange={(e) => setReason(e.target.value)} className="flex-1" />
            <Button variant="danger" onClick={cancel} disabled={reason.trim().length < 3} data-action="cancel-attempt">{t('oqz.cancel_attempt')}</Button>
          </div>}
          {examiner && one.data.proctor_mode !== 'none' && <div className="flex flex-col gap-2" data-testid="recordings">
            {!showRec ? <Button variant="ghost" onClick={() => setShowRec(true)} data-action="recordings">{t('oqz.recordings_n', { n: one.data.recordings_count })}</Button>
              : rec.isPending ? <Loader type="skeleton" rows={1} /> : rec.isError ? <ErrorState onRetry={rec.refetch} /> : !rec.data.length ? <p className="text-sm text-content-muted">{t('oqz.no_recordings')}</p> : (
                <div className="grid grid-cols-2 gap-2 sm:grid-cols-3">{rec.data.map(x => x.kind === 'photo'
                  ? <img key={x.id} src={x.url} alt={t('oqz.photo_n', { n: x.sequence })} className="w-full rounded" loading="lazy" />
                  : <video key={x.id} src={x.url} controls muted className="w-full rounded" aria-label={t('oqz.video_n', { n: x.sequence })} />)}</div>)}
            <p className="text-xs text-content-muted">{t('oqz.recordings_hint')}</p>
          </div>}
          {one.data.proctor_events.length > 0 && <p className="text-xs text-content-muted">{t('oqz.events_n', { n: one.data.proctor_events.length })}: <Ltr>{one.data.proctor_events.map(e => when(e.at).slice(11)).join(', ')}</Ltr></p>}
          <ol className="flex flex-col divide-y divide-line">{one.data.answers.map((a, k) => (
            <li key={a.id} className="py-2 text-sm flex flex-col gap-1">
              <p dir="auto"><Ltr>{k + 1}.</Ltr> {a.question}</p>
              <p>{t('oqz.given')}: <span dir="auto">{a.answer || '–'}</span> · {t('oqz.answer')}: <span dir="auto">{a.correct_answer}</span> · {t('oqz.got', { n: a.got ?? 0, of: a.marks })}</p>
              {a.type === 'short_answer' && canManage && a.answer && <Input name={`mark_${a.id}`} type="number" ltr className="w-28" label={t('oqz.give_marks', { of: a.marks })} value={marks[a.id] ?? (a.marked ? String(a.got) : '')} onChange={(e) => setMarks({ ...marks, [a.id]: e.target.value })} />}
            </li>
          ))}</ol>
          {canManage && one.data.answers.some(a => a.type === 'short_answer' && a.answer) && <Button onClick={grade} data-action="grade">{t('oqz.save_marks')}</Button>}
        </>}
      </Card>}
    </div>
  )
}
