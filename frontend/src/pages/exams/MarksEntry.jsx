import { useEffect, useMemo, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useParams } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Trash2 } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import Ltr from '../../components/bidi/Ltr'
import McqImport from '../../features/exams/McqImport'
import { useAuthStore } from '../../store/authStore'
import SubmissionBar from '../../features/exams/SubmissionBar'
import { usePageAccess } from '../../features/admin-panel/usePageRole'

// Step 4.5 marks entry (admin: /admin/exams/:examId/entry/:subjectId, teacher: /teacher/marks/:examId/:subjectId). The sheet
// brings the limits and parts; the browser only bounds the inputs - the grade comes back from the server after saving (grading.md).
export default function MarksEntry() {
  const { examId, subjectId } = useParams()
  const { t } = useTranslation()
  const qc = useQueryClient()
  const sheet = useQuery({ queryKey: ['entry', examId, subjectId], queryFn: () => api.get(`/exams/${examId}/subjects/${subjectId}/entry`).then(r => r.data.data) })
  const [marks, setMarks] = useState({})
  const [saving, setSaving] = useState(false)
  const [rowErrors, setRowErrors] = useState({})
  const role = useAuthStore(s => s.role)
  const viewOnly = usePageAccess() === 'view'   // D353 (3)

  const initial = useMemo(() => Object.fromEntries((sheet.data?.rows ?? []).map(r => [r.student_id, {
    marks: r.result?.marks_obtained != null ? String(Number(r.result.marks_obtained)) : '',
    parts: Object.fromEntries(Object.entries(r.result?.component_marks ?? {}).map(([k, v]) => [k, String(v)])),
    absent: Boolean(r.result?.is_absent),
  }])), [sheet.data])
  useEffect(() => { setMarks(initial) }, [initial])

  if (sheet.isPending) return <Loader type="page" />
  if (sheet.isError) return <ErrorState onRetry={sheet.refetch} />
  const { exam, subject, rows } = sheet.data
  const parts = subject.components ?? []
  const set = (sid, patch) => setMarks(m => ({ ...m, [sid]: { ...m[sid], ...patch } }))
  const published = exam.status === 'published'
  const correcting = published && role === 'admin'                      // D161 (3): after publishing only the head corrects, one mark at a time
  const sub = sheet.data.submission ?? { status: 'draft' }
  const held = role !== 'admin' && ['submitted', 'unlock_requested'].includes(sub.status)   // D162 (2): submitted marks are the head's
  const locked = (published && !correcting) || held || viewOnly
  const filled = (m) => m.absent || (parts.length ? parts.every(p => m.parts[p.key] !== undefined && m.parts[p.key] !== '') : m.marks !== '')

  const body = (m) => m.absent ? { is_absent: true }
    : parts.length ? { components: Object.fromEntries(parts.map(p => [p.key, Number(m.parts[p.key])])) } : { marks_obtained: Number(m.marks) }
  const changed = (r) => JSON.stringify(marks[r.student_id]) !== JSON.stringify(initial[r.student_id])
  const correct = async () => {
    const todo = rows.filter(r => r.result?.id && marks[r.student_id] && filled(marks[r.student_id]) && changed(r))
    if (!todo.length) return
    setSaving(true)
    try {
      for (const r of todo) await api.put(`/results/${r.result.id}`, body(marks[r.student_id]))
      useUiStore.getState().addToast(t('exams.marks_corrected', { count: todo.length }))
      qc.invalidateQueries({ queryKey: ['entry', examId, subjectId] })
      qc.invalidateQueries({ queryKey: ['results'] })
    } catch (e) { useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error') } finally { setSaving(false) }
  }
  const save = async () => {
    const payload = rows.filter(r => marks[r.student_id] && filled(marks[r.student_id])).map(r => {
      const m = marks[r.student_id]
      if (m.absent) return { student_id: r.student_id, is_absent: true }
      return parts.length
        ? { student_id: r.student_id, components: Object.fromEntries(parts.map(p => [p.key, Number(m.parts[p.key])])) }
        : { student_id: r.student_id, marks_obtained: Number(m.marks) }
    })
    if (!payload.length) return
    setSaving(true); setRowErrors({})
    try {
      await api.post('/results/bulk', { exam_id: Number(examId), subject_id: Number(subjectId), rows: payload })
      useUiStore.getState().addToast(t('exams.marks_saved', { count: payload.length }))
      qc.invalidateQueries({ queryKey: ['entry', examId, subjectId] })
      qc.invalidateQueries({ queryKey: ['results'] })
    } catch (e) {
      const d = e.response?.data
      if (d?.errors) setRowErrors(d.errors)
      if (e.response?.status === 422 && d?.message) useUiStore.getState().addToast(d.message, 'error')
    } finally { setSaving(false) }
  }
  // D340 DEL.1: delete one student's mark, or all marks of this subject, after a confirmation (published: the admin only)
  const reload = () => { qc.invalidateQueries({ queryKey: ['entry', examId, subjectId] }); qc.invalidateQueries({ queryKey: ['results'] }); qc.invalidateQueries({ queryKey: ['exams'] }) }
  const fail = (e) => useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error')
  const saved = rows.filter(r => r.result?.id)
  const deleteOne = (r) => useUiStore.getState().openConfirm({
    title: t('exams.delete_mark_confirm', { name: r.name }), type: 'danger', confirmLabel: t('common.delete'),
    onConfirm: async () => { try { await api.delete(`/results/${r.result.id}`); useUiStore.getState().addToast(t('common.deleted')); reload() } catch (e) { fail(e) } },
  })
  const deleteAll = () => useUiStore.getState().openConfirm({
    title: t('exams.delete_all_marks_confirm', { count: saved.length }), type: 'danger', confirmLabel: t('common.delete'),
    onConfirm: async () => { try { await api.delete(`/exams/${examId}/subjects/${subjectId}/marks`, { params: { confirm: 1 } }); useUiStore.getState().addToast(t('common.deleted')); reload() } catch (e) { fail(e) } },
  })
  const numberInput = (value, max, onChange, label) => (
    <input type="number" inputMode="decimal" min="0" max={max} step="0.5" dir="ltr" value={value} readOnly={locked} onChange={e => onChange(e.target.value)} aria-label={label}
      className="h-10 w-full rounded-token px-2 bg-surface text-content [border:1px_solid_var(--line)] text-end" />
  )

  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={<span dir="auto">{subject.name} — {exam.name}</span>} />
      <div className="flex flex-wrap gap-2 text-xs" data-testid="marks-summary">
        <span className="rounded-token bg-surface-muted px-2 py-1">{t('exams.full_marks')} <Ltr className="font-semibold">{Number(subject.full_marks)}</Ltr></span>
        <span className="rounded-token bg-surface-muted px-2 py-1">{t('exams.pass_marks')} <Ltr className="font-semibold">{Number(subject.pass_marks)}</Ltr></span>
        {parts.map(p => <span key={p.key} className="rounded-token bg-primary-soft px-2 py-1">{p.label} <Ltr className="font-semibold">{Number(p.full)}</Ltr></span>)}
      </div>
      {subject.religion_unset > 0 && <Card><p className="text-sm" data-testid="religion-unset">{t('religions.unset', { count: subject.religion_unset })}</p></Card>}   {/* D314 */}
      {published && <Card><p className="text-sm">{t(correcting ? 'exams.correct_hint' : 'exams.locked_hint')}</p></Card>}
      {!published && sub.entry_deadline && <p className="text-sm" data-testid="entry-deadline">{t('exams.entry_deadline')}: <Ltr>{sub.entry_deadline}</Ltr>{sub.overdue && <strong> · {t('exams.overdue')}</strong>}{sub.late && <> · {t('exams.late_submit')}</>}</p>}   {/* D197 AAD.6 */}
      {!published && <SubmissionBar examId={examId} subjectId={subjectId} state={sub} isAdmin={role === 'admin'}
        onChanged={() => qc.invalidateQueries({ queryKey: ['entry', examId, subjectId] })} />}
      {!locked && exam.status !== 'published' && parts.some(p => p.key === 'mcq') && rows.length > 0 && (
        <McqImport examId={examId} subjectId={subjectId} exam={exam.name} subject={subject.name} rows={rows} full={Number(parts.find(p => p.key === 'mcq').full)}
          onSaved={() => { qc.invalidateQueries({ queryKey: ['entry', examId, subjectId] }); qc.invalidateQueries({ queryKey: ['results'] }) }} />
      )}
      {!rows.length ? <EmptyState title={t('exams.no_students')} /> : (
        <Card className="flex flex-col gap-3">
          <ul className="flex flex-col divide-y divide-line" data-testid="marks-entry">
            {rows.map((r, i) => {
              const m = marks[r.student_id] ?? { marks: '', parts: {}, absent: false }
              const err = rowErrors[`rows.${i}.marks_obtained`]?.[0]
              return (
                <li key={r.student_id} data-row={r.student_id} className="flex flex-col gap-2 py-3">
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <bdi className="block truncate font-medium">{r.name}</bdi>
                      <span className="text-xs text-content-muted" data-testid="student-id">{/* D159 (3): the permanent ID beside the roll */}{r.roll_no != null && <>{t('mcq_import.roll')} <Ltr>{r.roll_no}</Ltr> · </>}{t('mcq_import.id')} <Ltr>{r.code}</Ltr>{r.batch ? ` · ${r.batch}` : ''}</span>
                    </div>
                    <span className="flex shrink-0 items-center gap-1">
                      <span className={`rounded-token px-2 py-1 text-sm font-semibold ${r.result?.grade ? 'bg-primary-soft text-primary-fg' : ''}`} data-testid="grade">{r.result?.grade ?? ''}</span>
                      {!locked && r.result?.id && <button type="button" onClick={() => deleteOne(r)} aria-label={`${t('exams.delete_mark')}: ${r.name}`} title={t('exams.delete_mark')}
                        className="rounded-token p-2 text-content-muted hover:bg-surface-muted" data-action="delete-mark"><Trash2 aria-hidden="true" className="h-4 w-4" /></button>}
                    </span>
                  </div>
                  <div className="grid grid-cols-2 items-end gap-2 sm:grid-cols-4">
                    {!m.absent && (parts.length
                      ? parts.map(p => <label key={p.key} className="flex min-w-0 flex-col gap-1 text-xs text-content-muted"><span className="truncate">{p.label} <Ltr>({Number(p.full)})</Ltr></span>
                          {numberInput(m.parts[p.key] ?? '', p.full, v => set(r.student_id, { parts: { ...m.parts, [p.key]: v } }), `${r.name} ${p.label}`)}</label>)
                      : <label className="flex min-w-0 flex-col gap-1 text-xs text-content-muted"><span>{t('exams.marks')} <Ltr>({Number(subject.full_marks)})</Ltr></span>
                          {numberInput(m.marks, subject.full_marks, v => set(r.student_id, { marks: v }), `${r.name} ${t('exams.marks')}`)}</label>)}
                    <label className="inline-flex h-10 items-center gap-2 rounded-token px-2 text-sm [border:1px_solid_var(--line)]">
                      <input type="checkbox" checked={m.absent} disabled={locked} onChange={e => set(r.student_id, { absent: e.target.checked })} className="h-4 w-4 accent-[var(--color-primary)]" />
                      {t('status.absent')}
                    </label>
                  </div>
                  {err && <span className="text-xs text-red-600">{err}</span>}
                </li>
              )
            })}
          </ul>
          {!locked && <div className="sticky bottom-[var(--tab-bar,0px)] -mx-4 flex flex-wrap justify-end gap-2 bg-surface px-4 py-2 [border-top:1px_solid_var(--line)] sm:static sm:mx-0 sm:border-0 sm:p-0">{saved.length > 0 && <Button variant="danger" onClick={deleteAll} data-action="delete-all-marks"><Trash2 aria-hidden="true" className="h-4 w-4" />{t('exams.delete_all_marks')}</Button>}<Button onClick={correcting ? correct : save} loading={saving} data-action="save">{t(correcting ? 'exams.save_correction' : role === 'admin' ? 'common.save' : 'exams.save_draft')}</Button></div>}
        </Card>
      )}
    </div>
  )
}
