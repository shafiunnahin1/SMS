import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { FileText, Plus } from 'lucide-react'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Modal from '../../ui/variants/Modal'
import Button from '../../components/Button'
import Ltr from '../../components/bidi/Ltr'
import PaperPicker from './PaperPicker'

const norm = (s) => String(s ?? '').replace(/\s+/g, ' ').trim().toLowerCase()

// D341 EXF.4: add subjects to a class exam from final question papers. Each picked paper - every subject block of it - gets a class subject -
// matched by name, else chosen - and is shown for review; saving adds the subject and links the paper (D158), which sets the full marks
// and the question kinds with their marks from the paper. A subject already in the exam is skipped with a reason; if a link fails the
// just-added subject is removed again.
export default function FromPapers({ examId, classSubjects, existing, onSaved }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const [picking, setPicking] = useState(false)
  const [rows, setRows] = useState([])            // [{ key, paper, qbSubjectId, block, subjectId }]
  const [saving, setSaving] = useState(false)
  const taken = (id) => existing.some(s => s.subject_id === Number(id))
  const close = () => { setOpen(false); setRows([]) }

  // a paper of several subjects (e.g. the science paper: physics, chemistry, biology) gives one row per subject, each linked by its block
  const onPick = async (paper, _block, names = []) => {
    const blocks = names.length > 1 ? names.map(b => ({ qbSubjectId: b.id, block: b.name })) : [{ qbSubjectId: null, block: names[0]?.name }]
    setRows(r => [...r, ...blocks.map((b, j) => {
      const match = classSubjects.find(s => norm(s.name) === norm(b.block))
      return { key: `${paper.id}-${b.qbSubjectId ?? 0}-${r.length + j}`, paper, qbSubjectId: b.qbSubjectId, block: b.block, subjectId: match ? String(match.id) : '' }
    })])
  }
  const set = (key, subjectId) => setRows(r => r.map(x => (x.key === key ? { ...x, subjectId } : x)))
  const reasonOf = (row, i) => !row.subjectId ? t('exams.fp_pick_subject')
    : taken(row.subjectId) ? t('exams.fp_already')
    : rows.slice(0, i).some(x => x.subjectId === row.subjectId && x.paper.id === row.paper.id && x.qbSubjectId === row.qbSubjectId) ? t('exams.fp_twice') : null
  const ready = rows.filter((r, i) => !reasonOf(r, i))

  const save = async () => {
    setSaving(true)
    let done = 0
    // one subject may take several papers (e.g. an MCQ paper and a creative paper, D159 (2)): it is added once, every paper linked; the kinds add up
    for (const id of [...new Set(ready.map(r => r.subjectId))]) {
      const s = classSubjects.find(x => String(x.id) === id)
      try {
        await api.put(`/exams/${examId}/subjects`, { subjects: [{ subject_id: s.id, full_marks: s.full_marks ?? 100, pass_marks: s.pass_marks ?? 33, sort_order: existing.length + done, components: null }] })
      } catch (e) { useUiStore.getState().addToast(e.response?.data?.message ?? t('common.error'), 'error'); continue }
      let linked = 0
      for (const r of ready.filter(x => x.subjectId === id)) {
        try { await api.put(`/exams/${examId}/subjects/${s.id}/paper`, { qb_paper_id: r.paper.id, qb_subject_id: r.qbSubjectId }); linked++ }
        catch (e) { useUiStore.getState().addToast(`${s.name}: ${e.response?.data?.message ?? t('common.error')}`, 'error') }
      }
      if (linked) done++
      else { try { await api.delete(`/exams/${examId}/subjects/${s.id}`) } catch { /* the subject stays without a paper; the page shows it */ } }
    }
    setSaving(false)
    if (done) useUiStore.getState().addToast(t('exams.fp_added', { count: done }))
    onSaved(); close()
  }

  return (
    <>
      <Button write variant="secondary" onClick={() => setOpen(true)} data-action="from-papers"><FileText aria-hidden="true" className="h-4 w-4" />{t('exams.fp_open')}</Button>
      <Modal open={open} onClose={close} title={t('exams.fp_open')}>
        <div className="flex flex-col gap-3" data-testid="from-papers">
          <p className="text-sm text-content-muted">{t('exams.fp_hint')}</p>
          {rows.length > 0 && <ul className="flex flex-col divide-y divide-line">
            {rows.map((r, i) => {
              const why = reasonOf(r, i)
              return (
                <li key={r.key} className="flex flex-col gap-2 py-2" data-row={r.paper.id}>
                  <span className="font-semibold" dir="auto">{r.paper.title}{r.block ? <> — {r.block}</> : null}
                    {r.paper.total_marks != null && <span className="text-sm font-normal text-content-muted"> · {t('exams.full_short', { n: '' })}<Ltr>{Number(r.paper.total_marks)}</Ltr></span>}</span>
                  <label className="flex flex-col gap-1 text-sm"><span>{t('exams.subjects')}</span>
                    <select className="h-10 rounded-token px-2 bg-surface text-content [border:1px_solid_var(--line)]" value={r.subjectId} onChange={e => set(r.key, e.target.value)} data-action="fp-subject">
                      <option value="">—</option>{classSubjects.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
                    </select></label>
                  {why && <span className="text-xs text-content-muted" data-testid="fp-skip">{why}</span>}
                </li>
              )
            })}
          </ul>}
          <Button variant="ghost" onClick={() => setPicking(true)} data-action="fp-add-paper"><Plus aria-hidden="true" className="h-4 w-4" />{t('exams.fp_add_paper')}</Button>
          <div className="flex justify-end gap-2">
            <Button variant="secondary" onClick={close}>{t('common.cancel')}</Button>
            <Button write onClick={save} loading={saving} disabled={!ready.length} data-action="fp-save">{t('exams.fp_save', { count: new Set(ready.map(r => r.subjectId)).size })}</Button>
          </div>
        </div>
      </Modal>
      <PaperPicker open={picking} onClose={() => setPicking(false)} onPick={onPick} wholePaper />
    </>
  )
}
