import { useState } from 'react'
import { useQueries, useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { useUiStore } from '../../store/uiStore'
import { useAuthStore } from '../../store/authStore'
import { useModules } from '../../hooks/useModules'
import Ltr from '../../components/bidi/Ltr'
import { COVER_KEYS, newKey, started, tellRefusal } from './cover'
import PeriodChoices from './PeriodChoices'
import LeaveAddress from '../hr/LeaveAddress'
import LeaveBalance from '../hr/LeaveBalance'

// D201 SUBM.1, D366 LCR.4: on the HR leave page, a pending Teacher leave that has class periods stands with its whole plan - who
// agreed, who has not answered, what is open. The approver keeps it or picks another free teacher (or an explicit gap) and approves
// it in one step. The approval sends every period's choice and the scope digest it was read with; the server answers which choices
// stayed a gap and why. Shows nothing when there is no such leave or the substitution module is off.
function OneLeave({ leave, first, onDone }) {
  const { t } = useTranslation()
  const [open, setOpen] = useState(first)   // the free teachers of a leave are asked for only when it is open
  const [pick, setPick] = useState({})
  const [busy, setBusy] = useState(false)
  const q = useQuery({ queryKey: ['cover-leave', leave.id], retry: false, queryFn: () => api.get(`/hr/leaves/${leave.id}/substitution-slots`).then(r => r.data.data) })
  const slots = (q.data?.slots ?? []).filter(s => s.status !== 'cancelled')
  const live = slots.filter(s => !started(s))
  const candidates = useQueries({ queries: live.map(s => ({ queryKey: ['cover-candidates', s.id, s.version], retry: false, enabled: open,
    queryFn: () => api.get(`/hr/leaves/${leave.id}/substitution-slots/${s.id}/candidates`).then(r => r.data.data) })) })
  if (!slots.length) return null
  const chosen = (s) => pick[s.id] ?? (['nominated', 'offered', 'confirmed'].includes(s.status) && s.substitute ? String(s.substitute.id) : '')
  const count = { agreed: slots.filter(s => s.status === 'confirmed').length, waiting: slots.filter(s => ['nominated', 'offered'].includes(s.status)).length }
  count.open = slots.length - count.agreed - count.waiting
  const approve = async () => {
    setBusy(true)
    let gaps = null
    try {
      const { data } = await api.request({ method: 'patch', url: `/hr/leaves/${leave.id}/approve`, headers: { 'Idempotency-Key': newKey() }, data: {
        cover_choices: live.map(s => ({ routine_id: s.routine_id, occurrence_date: s.occurrence_date, substitute_teacher_id: chosen(s) ? Number(chosen(s)) : null })),
        expected_versions: { occurrence_scope: q.data.occurrence_scope } } })
      useUiStore.getState().addToast(t('common.saved'))
      gaps = data.cover_gaps ?? []
    } catch (e) { tellRefusal(e) /* a changed plan is 409: the list reloads */ } finally { setBusy(false); onDone(gaps?.length ? { name: slots[0].original_teacher, gaps } : null) }
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="leave-cover-approval">
      <button type="button" aria-expanded={open} onClick={() => setOpen(o => !o)} className="flex w-full flex-wrap items-center justify-between gap-2 rounded-token text-start focus:outline-none focus-visible:ring-2 focus-visible:ring-primary-fg">
        <span className="font-semibold"><span dir="auto">{slots[0].original_teacher}</span> · <Ltr>{q.data.leave.from_date} → {q.data.leave.to_date}</Ltr></span>
        <span className="text-sm text-content-muted">{t('substitution.plan.count', count)}</span>
      </button>
      {open && <>
        {(leave.leave_type || leave.reason) && <p className="text-sm text-content-muted" dir="auto">{[leave.leave_type, leave.reason].filter(Boolean).join(' · ')}</p>}
        <LeaveAddress leave={leave} />
        <LeaveBalance leave={leave} />
        <PeriodChoices periods={slots.map(s => ({ ...s, key: s.id, over: started(s), current: s.substitute, free: candidates[live.indexOf(s)] }))}
          chosen={chosen} onPick={(s, v) => setPick(p => ({ ...p, [s.id]: v }))} />
        <div className="flex justify-end"><Button write loading={busy} onClick={approve}>{t('substitution.approve_with')}</Button></div>
      </>}
    </Card>
  )
}

export default function LeaveCoverApproval() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const { has } = useModules()
  const me = useAuthStore(s => s.user?.id)
  const [done, setDone] = useState([])   // the periods an approval left open; the approved leave itself is gone from here
  const pending = useQuery({ queryKey: ['hr/leaves', 'pending-cover'], enabled: has('substitution'), retry: false,
    queryFn: () => api.get('/hr/leaves', { params: { status: 'pending', per_page: 50 } }).then(r => (r.data.data ?? []).filter(l => l.user_id)) })
  const leaves = (pending.data ?? []).filter(l => l.user_id !== me)   // nobody approves their own (D366 (7))
  if (!leaves.length && !done.length) return null
  const reload = (left) => { if (left) setDone(d => [...d, left]); for (const k of COVER_KEYS) qc.invalidateQueries({ queryKey: [k] }) }
  return (
    <section className="flex flex-col gap-2 mb-4">
      <h2 className="font-semibold">{t('substitution.approve_title')}</h2>
      {done.map((d, i) => <p key={i} className="rounded-token bg-amber-100 p-2 text-sm text-amber-800" data-testid="cover-gaps"><span dir="auto">{d.name}</span>: {t('substitution.gaps_result', { n: d.gaps.length })} {d.gaps.map((g, n) => <span key={n}><Ltr>{g.occurrence_date}</Ltr>: {t(`substitution.reasons.${g.reason}`, g.reason)}; </span>)}</p>)}
      {leaves.length > 0 && <p className="text-sm text-content-muted">{t('substitution.approve_hint')}</p>}
      {leaves.map((l, n) => <OneLeave key={l.id} leave={l} first={n === 0} onDone={reload} />)}
    </section>
  )
}
