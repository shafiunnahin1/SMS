import { useState } from 'react'
import { useQueries, useQuery } from '@tanstack/react-query'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import Button from '../../components/Button'
import Modal from '../../ui/variants/Modal'
import { Input, Select } from '../../components/FormField'
import { useAuthStore } from '../../store/authStore'
import { useUiStore } from '../../store/uiStore'
import { useModules } from '../../hooks/useModules'
import { clean } from '../academic/useCrud'
import { useOptions, usePayees } from '../r3/ResourcePage'
import { newKey } from './cover'
import PeriodChoices from './PeriodChoices'
import LeaveBalance from '../hr/LeaveBalance'

// The new-leave form of the leave page. As before it makes a request that waits for approval. D366 (8) LCR.4: ticked "asked by
// phone", the leave is approved in the same step, with the substitutes of a teacher's periods chosen here.
export default function LeaveEntry({ onClose, onSaved }) {
  const { t } = useTranslation()
  const { has } = useModules()
  const me = useAuthStore(s => s.user)
  const people = usePayees(true, 'user_id').filter(p => p.value !== `teacher:${me?.id}`)   // nobody enters their own (D366 (7))
  const types = useOptions('hr/leave-types')
  const { register, handleSubmit, watch, setError, formState: { errors, isSubmitting } } = useForm({ defaultValues: { who: '', leave_type_id: '', from_date: '', to_date: '', approve: false } })
  const [who, from, to, approve] = watch(['who', 'from_date', 'to_date', 'approve'])
  const [pick, setPick] = useState({})
  const teacher = who?.startsWith('teacher:') ? who.split(':')[1] : null
  const wanted = Boolean(approve && teacher && from && to && from <= to && has('substitution'))
  const plan = useQuery({ queryKey: ['cover-plan', teacher, from, to], enabled: wanted, retry: false, gcTime: 0,
    queryFn: () => api.get('/hr/leaves/cover-plan', { params: { user_id: teacher, from_date: from, to_date: to } }).then(r => r.data.data.periods) })
  const periods = (wanted && plan.data) || []
  const id = (p) => `${teacher}|${p.routine_id}|${p.occurrence_date}`
  const free = useQueries({ queries: periods.map(p => ({ queryKey: ['cover-candidates', 'plan', id(p)], retry: false,
    queryFn: () => api.get('/hr/leaves/cover-plan/candidates', { params: { user_id: teacher, routine_id: p.routine_id, occurrence_date: p.occurrence_date } }).then(r => r.data.data) })) })
  const save = async ({ who: w, approve: now, reason, leave_address: address, ...v }) => {
    const body = { ...clean(v), ...(reason ? { reason } : {}), ...(address?.trim() ? { leave_address: address.trim() } : {}), [w.startsWith('teacher:') ? 'user_id' : 'staff_id']: Number(w.split(':')[1]) }
    try {
      if (!now) await api.post('/hr/leaves', body)
      else {
        const { data } = await api.post('/hr/leaves', { ...body, approve: true, ...(wanted ? { cover_choices: periods.map(p => ({ routine_id: p.routine_id, occurrence_date: p.occurrence_date, substitute_teacher_id: pick[id(p)] ? Number(pick[id(p)]) : null })) } : {}) },
          { headers: { 'Idempotency-Key': newKey() } })
        if (data.cover_gaps?.length) useUiStore.getState().addToast(`${t('substitution.gaps_result', { n: data.cover_gaps.length })} ${data.cover_gaps.map(g => `${g.occurrence_date}: ${t(`substitution.reasons.${g.reason}`, g.reason)}`).join('; ')}`, 'warning')
      }
      useUiStore.getState().addToast(t('common.saved'))
      onSaved()
    } catch (e) {
      // the interceptor tells the rest (no network, 401, 403, 419, 429, 5xx)
      if (![400, 404, 409, 422].includes(e.response?.status)) return
      const wrong = Object.entries(e.response.data?.errors ?? {})
      wrong.forEach(([f, m]) => setError(['user_id', 'staff_id'].includes(f) ? 'who' : f, { message: m[0] }))
      if (!wrong.some(([f]) => ['user_id', 'staff_id', 'leave_type_id', 'from_date', 'to_date', 'reason', 'leave_address'].includes(f))) useUiStore.getState().addToast(wrong[0]?.[1]?.[0] ?? e.response.data?.message ?? t('common.error'), 'error')
    }
  }
  const need = (label) => ({ required: t(label) })
  return (
    <Modal open size="wide" onClose={onClose} title={t('r3.hr.new_leave')}>
      <form onSubmit={handleSubmit(save)} className="grid gap-3 sm:grid-cols-2" noValidate>
        <Select label={t('r3.hr.payee')} placeholder="—" options={people} error={errors.who?.message} {...register('who', need('r3.hr.payee'))} />
        <Select label={t('r3.type')} placeholder="—" options={types} error={errors.leave_type_id?.message} {...register('leave_type_id', need('r3.type'))} />
        <Input label={t('r3.from')} type="date" ltr error={errors.from_date?.message} {...register('from_date', need('r3.from'))} />
        <Input label={t('r3.to')} type="date" ltr error={errors.to_date?.message} {...register('to_date', need('r3.to'))} />
        <div className="sm:col-span-2"><Input label={t('r3.reason')} error={errors.reason?.message} {...register('reason')} /></div>
        <div className="sm:col-span-2"><Input label={t('leave_address.ask')} error={errors.leave_address?.message} {...register('leave_address', { maxLength: { value: 255, message: t('leave_address.long') } })} /></div>
        {who && <div className="sm:col-span-2"><LeaveBalance leave={{ [teacher ? 'user_id' : 'staff_id']: Number(who.split(':')[1]), from_date: from, to_date: to }} /></div>}
        <label className="flex items-start gap-2 text-sm sm:col-span-2"><input type="checkbox" className="mt-1" {...register('approve')} /><span>{t('substitution.by_phone')}<span className="block text-content-muted">{t('substitution.by_phone_hint')}</span></span></label>
        {wanted && <div className="flex flex-col gap-2 sm:col-span-2" data-testid="entry-periods">
          {plan.isPending ? <p className="text-sm text-content-muted">…</p> : plan.isError ? <p className="text-sm">{t('common.error')} <Button variant="ghost" onClick={() => plan.refetch()}>{t('common.retry')}</Button></p>
            : !periods.length ? <p className="text-sm text-content-muted">{t('substitution.no_classes')}</p>
              : <PeriodChoices periods={periods.map((p, n) => ({ ...p, key: id(p), free: free[n] }))} chosen={p => pick[p.key] ?? ''} onPick={(p, v) => setPick(x => ({ ...x, [p.key]: v }))} />}
        </div>}
        <div className="flex justify-end gap-2 sm:col-span-2">
          <Button variant="secondary" onClick={onClose}>{t('common.cancel')}</Button>
          <Button type="submit" loading={isSubmitting} disabled={wanted && !plan.isSuccess}>{t(approve ? 'substitution.save_approved' : 'common.save')}</Button>
        </div>
      </form>
    </Modal>
  )
}
