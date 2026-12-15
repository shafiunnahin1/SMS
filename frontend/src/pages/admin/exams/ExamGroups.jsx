import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useNavigate } from 'react-router-dom'
import { useForm } from 'react-hook-form'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Plus } from 'lucide-react'
import api from '../../../api/axios'
import { useUiStore } from '../../../store/uiStore'
import { useTerms } from '../../../hooks/useTerms'
import PageHeader from '../../../components/PageHeader'
import PageGuide from '../../../features/guide/PageGuide'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import Modal from '../../../ui/variants/Modal'
import { Input, Select } from '../../../components/FormField'
import Ltr from '../../../components/bidi/Ltr'
import { useExamBase } from '../../../features/exams/examBase'

// D297 EXG.3 /admin/exams (and /teacher/exams): exam groups (1st term, annual, weekly ...) with their classes; a card opens the
// group; exams made before the groups are listed under "old exams".
export default function ExamGroups() {
  const { t } = useTranslation()
  const { base } = useExamBase()
  const navigate = useNavigate()
  const [adding, setAdding] = useState(false)
  const groups = useQuery({ queryKey: ['exam-groups'], queryFn: () => api.get('/exam-groups').then(r => r.data) })

  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('exam_groups.title')} actions={<Button onClick={() => setAdding(true)} data-action="add-group"><Plus aria-hidden="true" className="h-4 w-4" />{t('exam_groups.add')}</Button>} />
      <PageGuide page="exams" />   {/* D317 GDE.1 */}
      <p className="text-sm text-content-muted">{t('exam_groups.hint')}</p>
      {groups.isPending ? <Loader type="cards" /> : groups.isError ? <ErrorState onRetry={groups.refetch} /> : (
        <>
          {!groups.data.data.length && <EmptyState title={t('exam_groups.none')} />}
          <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-testid="exam-groups">
            {groups.data.data.map(g => (
              <li key={g.id}>
                <Link to={`${base}/groups/${g.id}`} className="flex h-full flex-col gap-1 rounded-token p-density [border:1px_solid_var(--line)] hover:bg-primary-soft">
                  <span className="font-semibold" dir="auto">{g.name}</span>
                  <span className="text-sm text-content-muted"><Ltr>{g.academic_year}</Ltr> · {t(`exam_groups.kind_${g.kind ?? 'main'}`)} · {t('exam_groups.exams_n', { n: g.exams_count })}</span>
                  <span className="text-sm" dir="auto">{g.programs.map(p => p.name).join(', ') || t('exam_groups.no_classes')}</span>
                </Link>
              </li>
            ))}
            {groups.data.old_exams > 0 && (
              <li>
                <Link to={`${base}/old`} className="flex h-full flex-col gap-1 rounded-token p-density [border:1px_dashed_var(--line)] hover:bg-primary-soft" data-action="old-exams">
                  <span className="font-semibold">{t('exam_groups.old')}</span>
                  <span className="text-sm text-content-muted">{t('exam_groups.exams_n', { n: groups.data.old_exams })}</span>
                </Link>
              </li>
            )}
          </ul>
        </>
      )}
      <GroupForm open={adding} onClose={() => setAdding(false)} suggestions={groups.data?.suggestions ?? []} onSaved={g => navigate(`${base}/groups/${g.id}`)} />
    </div>
  )
}

/** New or edited exam group: a name (suggestions offered, any name allowed), the year and the classes in it */
export function GroupForm({ open, onClose, group = null, suggestions = [], onSaved }) {
  const { t } = useTranslation()
  const term = useTerms()
  const qc = useQueryClient()
  const programs = useQuery({ queryKey: ['programs', {}], enabled: open, queryFn: () => api.get('/programs').then(r => r.data.data) })
  const { register, handleSubmit, setError, formState: { errors, isSubmitting } } = useForm({
    values: open ? { name: group?.name ?? '', academic_year: group?.academic_year ?? new Date().getFullYear(), kind: group?.kind ?? 'main', note: group?.note ?? '',
      program_ids: (group?.programs ?? []).map(p => String(p.id)) } : undefined,
  })
  const onSubmit = async (v) => {
    const body = { name: v.name, academic_year: Number(v.academic_year), kind: v.kind || 'main', note: v.note || null, program_ids: (v.program_ids || []).map(Number) }
    try {
      const { data } = group ? await api.put(`/exam-groups/${group.id}`, body) : await api.post('/exam-groups', body)
      useUiStore.getState().addToast(t('common.saved'))
      qc.invalidateQueries({ queryKey: ['exam-groups'] })
      onClose(); onSaved?.(data.data)
    } catch (e) {
      Object.entries(e.response?.data?.errors ?? {}).forEach(([f, m]) => setError(f.startsWith('program_ids') ? 'program_ids' : f, { message: m[0] }))
      if (e.response?.status === 422 && e.response.data?.error) useUiStore.getState().addToast(e.response.data.message, 'error')
    }
  }
  return (
    <Modal open={open} onClose={onClose} title={group ? t('exam_groups.edit') : t('exam_groups.add')}>
      <form onSubmit={handleSubmit(onSubmit)} className="flex flex-col gap-3" noValidate data-testid="group-form">
        <Input label={t('exam_groups.name')} list="exam-group-names" hint={t('exam_groups.name_hint')} error={errors.name?.message} {...register('name', { required: t('exam_groups.name') })} />
        <datalist id="exam-group-names">{suggestions.map(s => <option key={s} value={s} />)}</datalist>
        <Input label={t('exams.year')} ltr inputMode="numeric" error={errors.academic_year?.message} {...register('academic_year', { required: t('exams.year') })} />
        {/* D341 EXF.3: main exam or continuous assessment */}
        <Select label={t('exam_groups.kind')} options={[{ value: 'main', label: t('exam_groups.kind_main') }, { value: 'continuous', label: t('exam_groups.kind_continuous') }]}
          error={errors.kind?.message} {...register('kind')} data-testid="group-kind" />
        <span className="-mt-2 text-xs text-content-muted">{t('exam_groups.kind_hint')}</span>
        <fieldset className="flex flex-col gap-2">
          <legend className="text-sm text-content-muted">{t('exam_groups.classes', { unit: term('programs') })}</legend>
          {programs.isPending ? <Loader type="form" fields={2} /> : (
            <div className="grid gap-2 sm:grid-cols-2">
              {(programs.data ?? []).map(p => (
                <label key={p.id} className="flex items-center gap-2 text-sm"><input type="checkbox" value={String(p.id)} {...register('program_ids')} /><span dir="auto">{p.name}</span></label>
              ))}
            </div>
          )}
          {errors.program_ids && <span className="text-sm text-danger">{errors.program_ids.message}</span>}
        </fieldset>
        <Input label={t('exam_groups.note')} error={errors.note?.message} {...register('note')} />
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button>
          <Button type="submit" loading={isSubmitting}>{t('common.save')}</Button>
        </div>
      </form>
    </Modal>
  )
}
