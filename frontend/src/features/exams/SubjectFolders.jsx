import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import { Folder, MoreVertical } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'
import Modal from '../../ui/variants/Modal'
import SubjectsEditor, { KINDS } from './SubjectsEditor'

// D338 EXF.1: an exam's subjects as folder cards - name, full marks, question kinds and how many have marks ("45/75"); a click opens
// the subject's mark sheet. The ⋮ menu: question kinds, schedule, link a question paper, the teacher (the subjects page) and remove
// (D340 DEL.1: with marks after a warning). A published exam shows the cards without the changing actions; the admin can still remove.
export default function SubjectFolders({ examId, subjects, locked, onSaved, programId = null, entryLink, onPapers, canTeacher, isAdmin = false }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [menu, setMenu] = useState(null)
  const [edit, setEdit] = useState(null)        // { subject, mode: 'kinds' | 'schedule' }
  const kindLabel = (c) => (KINDS.includes(c.key) ? t(`exams.kind.${c.key}`) : c.label)
  const classSubjects = useQuery({ queryKey: ['subjects', { program_id: programId }], enabled: Boolean(programId) && !locked,
    queryFn: () => api.get('/subjects', { params: { program_id: programId } }).then(r => r.data.data) })
  const missing = (classSubjects.data ?? []).filter(s => !subjects.some(r => r.subject_id === s.id))
  const addSubject = async (id) => {
    const s = missing.find(x => String(x.id) === id)
    if (!s) return
    try {
      await api.put(`/exams/${examId}/subjects`, { subjects: [{ subject_id: s.id, full_marks: s.full_marks ?? 100, pass_marks: s.pass_marks ?? 33, sort_order: subjects.length, components: null }] })
      useUiStore.getState().addToast(t('common.saved')); onSaved()
    } catch (e) { useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error') }
  }
  // D340 DEL.1: a subject with marks is removed after a warning that names how many; a published exam's only by the admin
  const remove = (s) => {
    const n = s.progress?.entered ?? 0
    useUiStore.getState().openConfirm({
    title: t('exams.remove_subject', { name: s.name }), type: 'danger', confirmLabel: t('common.delete'),
    description: [n > 0 ? t('exams.marks_will_go', { count: n }) : '', locked ? t('exams.published_delete_warn') : ''].filter(Boolean).join(' ') || undefined,
    onConfirm: async () => {
      try { await api.delete(`/exams/${examId}/subjects/${s.subject_id}`, { params: (n > 0 || locked) ? { confirm: 1 } : undefined }); useUiStore.getState().addToast(t('common.deleted')); onSaved() }
      catch (e) { useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error') }
    },
  })
  }
  const act = (fn) => { setMenu(null); fn() }

  return (
    <div className="flex flex-col gap-3">
      <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-testid="exam-subjects">
        {subjects.map(s => {
          const p = s.progress
          return (
            <fieldset key={s.subject_id} className="m-0 min-w-0 p-0" data-subject={s.subject_id}>
              <legend className="sr-only">{s.name}</legend>
              <Card className="flex h-full flex-col gap-2" data-testid="subject-folder">
                <div className="flex items-start gap-2">
                  <button type="button" className="flex min-w-0 flex-1 items-start gap-2 text-start" onClick={() => navigate(entryLink(s.subject_id))} data-action="open-subject">
                    <Folder aria-hidden="true" className="h-6 w-6 shrink-0 text-primary-fg" />
                    <span className="flex min-w-0 flex-col">
                      <span className="break-words font-semibold" dir="auto">{s.name}</span>
                      <span className="text-xs text-content-muted">{t('exams.full_short', { n: Number(s.full_marks) })}</span>
                    </span>
                  </button>
                  {(!locked || isAdmin) && <button type="button" className="rounded-token p-2 text-content-muted hover:bg-surface-muted" aria-label={t('exams.folder_menu', { name: s.name })}
                    aria-expanded={menu === s.subject_id} onClick={() => setMenu(menu === s.subject_id ? null : s.subject_id)} data-action="subject-menu">
                    <MoreVertical aria-hidden="true" className="h-5 w-5" /></button>}
                </div>
                <span className="flex flex-wrap gap-1 text-xs" data-testid="subject-kinds">
                  {(s.components ?? []).length
                    ? s.components.map(c => <span key={c.key} className="rounded-token bg-surface-muted px-2 py-0.5"><span dir="auto">{kindLabel(c)}</span> <Ltr>{Number(c.full)}</Ltr></span>)
                    : <span className="text-content-muted">{t('exams.no_parts')}</span>}
                </span>
                {p && <span className="text-sm" data-testid="subject-progress">
                  <span className="inline-block rounded-token bg-primary-soft px-2 py-0.5 font-semibold text-primary-fg">{t('exams.progress', { done: p.entered, total: p.total })}</span></span>}
                {menu === s.subject_id && <div className="flex flex-col gap-1 rounded-token bg-surface-muted p-2" data-testid="subject-menu">
                  {!locked && <>
                  <Button variant="ghost" onClick={() => act(() => setEdit({ subject: s, mode: 'kinds' }))} data-action="menu-kinds">{t('exams.menu_kinds')}</Button>
                  <Button variant="ghost" onClick={() => act(() => setEdit({ subject: s, mode: 'schedule' }))} data-action="menu-schedule">{t('exams.menu_schedule')}</Button>
                  <Button variant="ghost" onClick={() => act(onPapers)} data-action="menu-paper">{t('exams.menu_paper')}</Button>
                  </>}
                  {canTeacher && !locked && <Link to="/admin/academic/subjects" className="inline-flex h-10 items-center justify-center rounded-token px-3 text-sm hover:bg-surface" data-action="menu-teacher">{t('exams.menu_teacher')}</Link>}
                  {subjects.length > 1 && <Button variant="danger" onClick={() => act(() => remove(s))} data-action="menu-remove">{t('exams.menu_remove')}</Button>}
                </div>}
              </Card>
            </fieldset>
          )
        })}
      </div>
      {!locked && missing.length > 0 && (
        <label className="flex flex-col gap-1 text-sm sm:max-w-xs"><span>{t('exams.add_subject')}</span>
          <select className="h-10 rounded-token px-2 bg-surface text-content [border:1px_solid_var(--line)]" value="" onChange={e => addSubject(e.target.value)} data-action="add-subject">
            <option value="">—</option>{missing.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
          </select></label>)}
      <Modal open={Boolean(edit)} onClose={() => setEdit(null)} title={edit ? `${edit.subject.name} — ${t(edit.mode === 'kinds' ? 'exams.menu_kinds' : 'exams.menu_schedule')}` : ''}>
        {edit && <SubjectsEditor examId={examId} subjects={[edit.subject]} locked={locked} mode={edit.mode} onSaved={() => { setEdit(null); onSaved() }} />}
      </Modal>
    </div>
  )
}
