import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useTerms } from '../../hooks/useTerms'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Select } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import Modal from '../../ui/variants/Modal'
import { studentsYear } from './studentsYear'

const options = (list) => list.map(y => ({ value: y.id, label: studentsYear(y) }))

// D398 (2) BRD.2, the admin's list: whose students sit each exam. params {} = the exams whose batch is not known, {exam_group_id} = all
// of one group, {exam_id} = one exam. One exam, or all of a group at once; the server refuses a choice that would leave a mark out.
export default function ExamBatches({ open, onClose, params = {} }) {
  const { t } = useTranslation()
  const term = useTerms()
  const qc = useQueryClient()
  const [busy, setBusy] = useState(false)
  const [error, setError] = useState(null)
  const q = useQuery({ queryKey: ['exam-batches', params], enabled: open, queryFn: () => api.get('/exams/batches', { params }).then(r => r.data.data) })
  const save = async (ids, year) => {
    if (!year) return
    setBusy(true); setError(null)
    try {
      await api.put('/exams/batches', { exam_ids: ids, academic_year_id: Number(year) })
      useUiStore.getState().addToast(t('common.saved'))
      for (const key of ['exam-batches', 'exam-groups', 'exams', 'results']) qc.invalidateQueries({ queryKey: [key] })
    } catch (e) { setError(e.response?.data?.message ?? t('common.error')) } finally { setBusy(false) }
  }
  const close = () => { setError(null); onClose() }
  const all = q.data ?? []
  const groups = [...new Set(all.map(e => e.group?.id ?? 0))].map(g => all.filter(e => (e.group?.id ?? 0) === g))
  // all at once: only the years that every exam of the group can take
  const common = (rows) => rows[0].options.filter(y => rows.every(e => e.options.some(o => o.id === y.id)))
    .map(y => (rows.every(e => e.options.find(o => o.id === y.id).exam === y.exam) ? y : { ...y, exam: null }))
  return (
    <Modal open={open} onClose={close} title={t('exam_students.title')} size="wide">
      <div className="flex flex-col gap-4" data-testid="exam-batches">
        <p className="text-sm text-content-muted">{t('exam_students.hint')}</p>
        {error && <p role="alert" className="text-sm text-red-600">{error}</p>}
        {q.isPending ? <Loader type="form" fields={3} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : !groups.length ? <EmptyState title={t('exam_students.none')} /> : groups.map(rows => (
          <section key={rows[0].group?.id ?? 0} className="flex flex-col gap-2" data-group={rows[0].group?.id ?? 0}>
            <div className="flex flex-wrap items-end justify-between gap-2">
              <h3 className="font-semibold" dir="auto">{rows[0].group?.name ?? t('exam_groups.old')}</h3>
              {rows.length > 1 && rows[0].group && common(rows).length > 0 && (
                <Select data-write="1" label={t('exam_students.all', { n: rows.length })} value="" disabled={busy} placeholder={t('exam_students.pick')} options={options(common(rows))} onChange={e => save(rows.map(r => r.id), e.target.value)} />)}
            </div>
            <ul className="flex flex-col divide-y divide-line">
              {rows.map(e => (
                <li key={e.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm" data-exam={e.id}>
                  <span className="min-w-40 flex-1">
                    <span className="block font-semibold" dir="auto">{e.name}</span>
                    <span className="block text-content-muted"><span dir="auto">{e.section || e.program || term('program')}</span> · <Ltr>{e.start_date ?? '—'}</Ltr> · {t('exam_students.marks', { n: e.marks })}</span>
                  </span>
                  <Select data-write="1" aria-label={`${t('exam_students.of')}: ${e.name}`} value={e.academic_year_id ?? ''} disabled={busy || (e.section && e.options.length < 2 && e.academic_year_id !== null)}
                    placeholder={e.academic_year_id === null ? t('exam_students.pick') : undefined} options={options(e.options)} onChange={ev => save([e.id], ev.target.value)} />
                </li>
              ))}
            </ul>
          </section>
        ))}
        <div className="flex justify-end"><Button variant="secondary" onClick={close}>{t('common.close')}</Button></div>
      </div>
    </Modal>
  )
}
