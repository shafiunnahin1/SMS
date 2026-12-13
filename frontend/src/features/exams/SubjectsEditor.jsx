import { useEffect, useState } from 'react'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { Plus, Trash2 } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Button from '../../components/Button'
import { Input } from '../../components/FormField'

const emptyPart = (i) => ({ key: `part${i + 1}`, label: '', full: '', pass: '' })
// D162 (6): without a question paper the head sets the parts by hand; a known kind keeps its key (so JSON MCQ import finds `mcq`)
const KINDS = ['mcq', 'cq', 'short', 'practical']

// The exam's subjects: schedule, full/pass marks and optional parts (e.g. written 70 + MCQ 30; the parts must add up to the full
// marks - the API checks). Saving a new scale re-grades marks already entered (server side).
// D297 EXG.3: a subject without marks can be taken out; the admin can add another subject of the class (programId set)
export default function SubjectsEditor({ examId, subjects, locked, onSaved, programId = null }) {
  const { t } = useTranslation()
  const [rows, setRows] = useState(subjects)
  const [saving, setSaving] = useState(false)
  const [errors, setErrors] = useState({})
  useEffect(() => { setRows(subjects) }, [subjects])
  const set = (i, k, v) => setRows(rs => rs.map((r, j) => (j === i ? { ...r, [k]: v } : r)))
  const setPart = (i, p, k, v) => set(i, 'components', rows[i].components.map((c, j) => (j === p ? { ...c, [k]: v } : c)))

  const save = async () => {
    setSaving(true); setErrors({})
    try {
      const body = rows.map((r, i) => ({ subject_id: r.subject_id, full_marks: r.full_marks, pass_marks: r.pass_marks, exam_date: r.exam_date || null,
        start_time: r.start_time || null, end_time: r.end_time || null, room: r.room || null, sort_order: i, entry_deadline: r.entry_deadline ? r.entry_deadline.replace('T', ' ').slice(0, 16) : null,
        components: r.components?.length ? r.components : null }))
      await api.put(`/exams/${examId}/subjects`, { subjects: body })
      useUiStore.getState().addToast(t('common.saved'))
      onSaved()
    } catch (e) {
      const d = e.response?.data
      if (d?.errors) setErrors(d.errors)
      // a rule over the whole subject (e.g. the parts do not add up to the full marks) has no field of its own: always say it
      if (e.response?.status === 422 && d?.message) useUiStore.getState().addToast(d.error === 'components_total' ? t('exams.parts_total') : d.message, 'error')
    } finally { setSaving(false) }
  }
  const err = (i, k) => errors[`subjects.${i}.${k}`]?.[0]
  const classSubjects = useQuery({ queryKey: ['subjects', { program_id: programId }], enabled: Boolean(programId) && !locked,
    queryFn: () => api.get('/subjects', { params: { program_id: programId } }).then(r => r.data.data) })
  const missing = (classSubjects.data ?? []).filter(s => !rows.some(r => r.subject_id === s.id))
  const addSubject = (id) => { const s = missing.find(x => String(x.id) === id); if (s) setRows(rs => [...rs, { subject_id: s.id, name: s.name, full_marks: s.full_marks ?? 100, pass_marks: s.pass_marks ?? 33, components: [] }]) }
  const removeSubject = (r) => useUiStore.getState().openConfirm({
    title: t('exams.remove_subject', { name: r.name }), type: 'danger', confirmLabel: t('common.delete'),
    onConfirm: async () => {
      if (!subjects.some(x => x.subject_id === r.subject_id)) { setRows(rs => rs.filter(x => x.subject_id !== r.subject_id)); return }   // not saved yet
      try { await api.delete(`/exams/${examId}/subjects/${r.subject_id}`); useUiStore.getState().addToast(t('common.deleted')); onSaved() }
      catch (e) { if (e.response?.data?.message) useUiStore.getState().addToast(e.response.data.message, 'error') }
    },
  })

  return (
    <div className="flex flex-col gap-3" data-testid="exam-subjects">
      {rows.map((r, i) => (
        <fieldset key={r.subject_id} disabled={locked} className="rounded-token [border:1px_solid_var(--line)] p-density grid gap-3 sm:grid-cols-6">
          <legend className="flex items-center gap-2 px-1 font-semibold"><span dir="auto">{r.name}</span>
            {!locked && rows.length > 1 && <Button variant="ghost" aria-label={`${t('common.delete')} ${r.name}`} onClick={() => removeSubject(r)} data-action="remove-subject"><Trash2 aria-hidden="true" className="h-4 w-4" /></Button>}
          </legend>
          <Input label={t('exams.full_marks')} ltr inputMode="decimal" value={r.full_marks ?? ''} error={err(i, 'full_marks')} onChange={e => set(i, 'full_marks', e.target.value)} />
          <Input label={t('exams.pass_marks')} ltr inputMode="decimal" value={r.pass_marks ?? ''} error={err(i, 'pass_marks')} onChange={e => set(i, 'pass_marks', e.target.value)} />
          <Input label={t('exams.date')} type="date" ltr value={r.exam_date ?? ''} onChange={e => set(i, 'exam_date', e.target.value)} />
          <Input label={t('exams.start_time')} type="time" ltr value={r.start_time ?? ''} onChange={e => set(i, 'start_time', e.target.value)} />
          <Input label={t('exams.end_time')} type="time" ltr value={r.end_time ?? ''} error={err(i, 'end_time')} onChange={e => set(i, 'end_time', e.target.value)} />
          <Input label={t('exams.room')} value={r.room ?? ''} onChange={e => set(i, 'room', e.target.value)} />
          <Input label={t('exams.entry_deadline')} type="datetime-local" ltr value={(r.entry_deadline ?? '').replace(' ', 'T')} onChange={e => set(i, 'entry_deadline', e.target.value)} />
          <div className="sm:col-span-6 flex flex-col gap-2">
            {(r.components ?? []).map((c, p) => (
              <div key={p} className="grid grid-cols-2 items-end gap-2 rounded-token p-2 [border:1px_dashed_var(--line)] sm:grid-cols-[1fr_5rem_5rem_auto] sm:border-0 sm:p-0">
                <span className="col-span-2 flex flex-col gap-2 sm:col-span-1 sm:flex-row">
                  <label className="flex flex-col gap-1 text-sm"><span>{t('exams.part_kind')}</span>
                    <select className="h-10 rounded-token px-2 bg-surface text-content [border:1px_solid_var(--line)]" name={`part_kind_${i}_${p}`} value={KINDS.includes(c.key) ? c.key : ''}
                      onChange={e => { const k = e.target.value; set(i, 'components', rows[i].components.map((x, j) => (j === p ? { ...x, key: k || `part${p + 1}`, label: k ? t(`exams.kind.${k}`) : x.label } : x))) }}>
                      <option value="">{t('exams.kind_custom')}</option>
                      {KINDS.map(k => <option key={k} value={k}>{t(`exams.kind.${k}`)}</option>)}
                    </select></label>
                  <Input label={t('exams.part_label')} value={c.label} onChange={e => setPart(i, p, 'label', e.target.value)} />
                </span>
                <Input label={t('exams.full_marks')} ltr inputMode="decimal" value={c.full} onChange={e => setPart(i, p, 'full', e.target.value)} />
                <Input label={t('exams.pass_marks')} ltr inputMode="decimal" value={c.pass} onChange={e => setPart(i, p, 'pass', e.target.value)} />
                <Button variant="ghost" aria-label={`${t('common.delete')} ${c.label}`} onClick={() => set(i, 'components', r.components.filter((_, j) => j !== p))}>
                  <Trash2 aria-hidden="true" className="h-4 w-4" />
                </Button>
              </div>
            ))}
            <div><Button variant="ghost" onClick={() => set(i, 'components', [...(r.components ?? []), emptyPart((r.components ?? []).length)])}>
              <Plus aria-hidden="true" className="h-4 w-4" />{t('exams.add_part')}
            </Button></div>
          </div>
        </fieldset>
      ))}
      {!locked && missing.length > 0 && (
        <label className="flex flex-col gap-1 text-sm sm:max-w-xs"><span>{t('exams.add_subject')}</span>
          <select className="h-10 rounded-token px-2 bg-surface text-content [border:1px_solid_var(--line)]" value="" onChange={e => addSubject(e.target.value)} data-action="add-subject">
            <option value="">—</option>{missing.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
          </select></label>)}
      {!locked && <div className="flex justify-end"><Button onClick={save} loading={saving}>{t('common.save')}</Button></div>}
    </div>
  )
}
