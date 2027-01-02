import { useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import { useUiStore } from '../../store/uiStore'
import { useModules } from '../../hooks/useModules'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import Loader from '../../components/Loader'
import { EmptyState, ErrorState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'
import { everyRow } from './ResourcePage'
import AttendanceRequests from './AttendanceRequests'
import { MissingDays } from '../hr/LateDays'
import { problem } from './problem'

// /admin/hr/attendance: every working teacher and staff member on one day, with what the attendance device or a person wrote. Only the
// changed rows are sent, so an untouched row keeps who marked it. Teachers and staff are two tables with a route each.
const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' })
const STATUSES = ['present', 'absent', 'late', 'leave']
const KINDS = { teacher: 'teacher-attendance', staff: 'hr/staff-attendance' }
const hm = (v) => (v ?? '').slice(0, 5)
const works = (p, date) => p.status !== 'inactive' && !(p.joining_date && p.joining_date.slice(0, 10) > date) && !(p.leaving_date && p.leaving_date.slice(0, 10) < date)

async function sheet(date, withStaff) {
  const people = { teacher: everyRow('teachers'), staff: withStaff ? everyRow('hr/staff') : [] }
  const marks = { teacher: everyRow(KINDS.teacher, { date }), staff: withStaff ? everyRow(KINDS.staff, { date }) : [] }
  const rows = []
  for (const kind of ['teacher', 'staff']) {
    const [who, done] = await Promise.all([people[kind], marks[kind]])
    const by = new Map(done.map(m => [m[`${kind}_id`], m]))
    for (const p of who.filter(p => works(p, date) || by.has(p.id))) {
      const m = by.get(p.id)
      rows.push({ id: `${kind}:${p.id}`, kind, personId: p.id, userId: p.user_id, name: p.name, designation: p.designation, status: m?.status ?? '', check_in: hm(m?.check_in), check_out: hm(m?.check_out), excused: m?.late_excused === true })
    }
  }
  return rows
}

export default function StaffAttendanceSheet() {
  const { t } = useTranslation()
  const { has } = useModules()
  const [date, setDate] = useState(today)
  const day = useRef(null)
  const withStaff = has('hr_payroll')   // the staff list belongs to the pay module; without it the page has the teachers
  const q = useQuery({ queryKey: ['staff-attendance-sheet', date, withStaff], queryFn: () => sheet(date, withStaff) })
  return (
    <div className="flex flex-col gap-4">
      <PageHeader title={t('r3.hr.attendance')} subtitle={t('r3.hr.att_hint')} />
      <AttendanceRequests />
      <MissingDays date={date} onDay={d => { setDate(d); day.current?.scrollIntoView?.({ behavior: 'smooth', block: 'start' }) }} />
      <div ref={day}>
      <Card className="flex flex-col gap-4">
        <Input label={t('r3.date')} type="date" ltr max={today()} value={date} onChange={e => e.target.value && setDate(e.target.value)} className="sm:max-w-xs" />
        {q.isPending ? <Loader type="skeleton" rows={5} /> : q.isError ? <ErrorState onRetry={q.refetch} /> : <Sheet key={`${date}:${q.dataUpdatedAt}`} rows={q.data} date={date} />}
      </Card>
      </div>
    </div>
  )
}

function Sheet({ rows, date }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const user = useAuthStore(s => s.user)
  const role = useAuthStore(s => s.role)
  const [changed, setChanged] = useState({})
  const [saving, setSaving] = useState(false)
  const mine = (r) => role !== 'admin' && r.userId != null && r.userId === user?.id   // the server refuses one's own row (D206)
  const now = (r) => ({ ...r, ...changed[r.id] })
  const set = (r, v) => setChanged(c => ({ ...c, [r.id]: { ...c[r.id], ...v } }))
  const rest = rows.filter(r => !mine(r) && !now(r).status)
  const ready = rows.filter(r => changed[r.id] && now(r).status)

  const save = async () => {
    setSaving(true)
    try {
      for (const kind of ['teacher', 'staff']) {
        const records = ready.filter(r => r.kind === kind).map(now).map(r => ({ [`${kind}_id`]: r.personId, status: r.status, check_in: r.check_in || null, check_out: r.check_out || null }))
        if (records.length) await api.post(`/${KINDS[kind]}`, { date, records })
      }
      useUiStore.getState().addToast(t('r3.hr.att_saved', { n: ready.length }))
      qc.invalidateQueries({ queryKey: ['staff-attendance-sheet'] })
    } catch (e) {
      if ([404, 409, 422].includes(e.response?.status)) useUiStore.getState().addToast(problem(e, t), 'error')
    } finally { setSaving(false) }
  }

  // D383 (12) WIFI.6: a wrong entry goes; no router or device fills that day again, only a person
  const cancel = (r) => useUiStore.getState().openConfirm({ title: t('r3.hr.att_cancel'), description: t('r3.hr.att_cancel_hint', { name: r.name }), confirmLabel: t('r3.hr.att_cancel'), type: 'danger',
    onConfirm: async () => {
      try {
        await api.post(`/${KINDS[r.kind]}/cancel`, { [`${r.kind}_id`]: r.personId, date })
        useUiStore.getState().addToast(t('r3.hr.att_cancelled'))
      } catch (e) { if ([404, 409, 422].includes(e.response?.status)) useUiStore.getState().addToast(problem(e, t), 'error') }
      qc.invalidateQueries({ queryKey: ['staff-attendance-sheet'] })
    } })
  const undo = (r) => r.status && !mine(r) && <Button write variant="ghost" aria-label={`${r.name} ${t('r3.hr.att_cancel')}`} onClick={() => cancel(r)}>{t('r3.hr.att_cancel')}</Button>
  const empty = rows.filter(r => !r.status)

  // the label stands above the field on a phone and in the table's head on a wide screen
  const status = (r, label) => <Select label={label && t('r3.status')} aria-label={`${r.name} ${t('r3.status')}`} value={now(r).status} disabled={mine(r)} placeholder="—" onChange={e => set(r, { status: e.target.value })}
    options={STATUSES.map(s => ({ value: s, label: t(`status.${s}`) }))} />
  const time = (r, k, label) => <Input type="time" ltr label={label && t(`r3.hr.${k}`)} aria-label={`${r.name} ${t(`r3.hr.${k}`)}`} value={now(r)[k]} disabled={mine(r)} onChange={e => set(r, { [k]: e.target.value })} />
  const who = (r) => <span dir="auto">{r.name}{mine(r) && <span className="block text-xs text-content-muted">{t('r3.hr.att_own')}</span>}{r.excused && now(r).status === 'late' && <span className="block text-xs text-content-muted">{t('r3.hr.lex.excused')}</span>}</span>
  const post = (r) => <span dir="auto">{r.designation || t(`r3.values.${r.kind}`)}</span>
  if (!rows.length) return <EmptyState />
  return (
    <>
      <div className="flex flex-wrap gap-2 print:hidden" data-write>
        <Button variant="secondary" disabled={!rest.length} onClick={() => setChanged(c => ({ ...c, ...Object.fromEntries(rest.map(r => [r.id, { ...c[r.id], status: 'present' }])) }))} data-action="all-present">{t('r3.hr.att_all')}</Button>
        <Button write loading={saving} disabled={!ready.length} onClick={save} data-action="save">{t('common.save')}</Button>
      </div>
      {empty.length > 0 && <p className="text-sm" data-testid="no-entry"><span className="font-medium">{t('r3.hr.att_no_entry', { n: empty.length })}</span> <span dir="auto" className="text-content-muted">{empty.map(r => r.name).join(', ')}</span></p>}
      <div className="hidden md:block overflow-x-auto" data-print-table>
        <table className="w-full text-sm">
          <thead><tr className="border-b text-content-muted">{['r3.name', 'r3.hr.designation', 'r3.status', 'r3.hr.check_in', 'r3.hr.check_out'].map(k => <th key={k} scope="col" className="py-2 px-3 text-start font-medium">{t(k)}</th>)}<th scope="col" className="print:hidden"><span className="sr-only">{t('r3.hr.att_cancel')}</span></th></tr></thead>
          <tbody>{rows.map(r => <tr key={r.id} className="border-b"><td className="py-2 px-3">{who(r)}</td><td className="py-2 px-3">{post(r)}</td>
            <td className="py-2 px-3">{status(r)}</td><td className="py-2 px-3">{time(r, 'check_in')}</td><td className="py-2 px-3">{time(r, 'check_out')}</td><td className="py-2 px-3 print:hidden">{undo(r)}</td></tr>)}</tbody>
        </table>
      </div>
      <ul className="md:hidden flex flex-col divide-y divide-line" data-print-cards>
        {rows.map(r => <li key={r.id} className="flex flex-col gap-2 py-3"><div><div className="font-medium">{who(r)}</div><div className="text-sm text-content-muted">{post(r)}</div></div>
          {status(r, true)}<div className="grid grid-cols-2 gap-2"><div className="min-w-0">{time(r, 'check_in', true)}</div><div className="min-w-0">{time(r, 'check_out', true)}</div></div>{undo(r)}</li>)}
      </ul>
    </>
  )
}
