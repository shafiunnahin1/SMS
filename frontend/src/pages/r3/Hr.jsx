import { useState } from 'react'
export { default as SalarySetup } from '../../features/hr/SalarySetup'
export { default as LateDays } from '../../features/hr/LateDays'
export { default as StaffAttendance } from '../../features/r3/StaffAttendanceSheet'
import MyLeavePlans from '../../features/substitution/MyLeavePlans'
import { useModules } from '../../hooks/useModules'
import LeaveCoverApproval from '../../features/substitution/LeaveCoverApproval'
import { LeaveAddressModal, addressView } from '../../features/hr/LeaveAddress'
import { BalanceTable, LeaveBalanceModal } from '../../features/hr/LeaveBalance'
import LeaveEntry from '../../features/substitution/LeaveEntry'
import LeavePeriods from '../../features/substitution/LeavePeriods'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import { useLocale } from '../../ui/I18nProvider'
import { dayOf, fmtDate, fmtMoney, dhakaMonth } from '../../i18n/format'
import ResourcePage from '../../features/r3/ResourcePage'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { useUiStore } from '../../store/uiStore'
import List from '../../ui/variants/List'
import Modal from '../../ui/variants/Modal'
import StatusBadge from '../../components/StatusBadge'
import { EmptyState } from '../../components/StateViews'
import { Input, Select } from '../../components/FormField'
import Ltr from '../../components/bidi/Ltr'
import PayrollRules, { CutReasons, DayGroups } from '../../features/hr/PayrollRules'

// R3.4-R3.8 HR and payroll pages (docs/modules/staff-payroll.md, staff-leave.md). Salary data is sensitive (D33): the API alone decides
// who sees it; these pages only show what it returns. Every amount comes from the server's calculator.
const thisMonth = () => dhakaMonth()
const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' })
// the server refuses these without a reason, so the form asks for it
const REASON = [{ name: 'reason', label: 'r3.reason', required: true, wide: true }]
const PAYEE = [{ key: 'payee_name', label: 'r3.name', value: r => r.payee_name || r.payee_id }, { key: 'payee_type', label: 'r3.hr.payee_type', kind: 'enum' }]

export function Staff() {
  const f = [{ name: 'employee_id', label: 'r3.hr.employee_id', required: true }, { name: 'name', label: 'r3.name', required: true }, { name: 'designation', label: 'r3.hr.designation' },
    { name: 'department', label: 'r3.hr.department' }, { name: 'phone', label: 'r3.phone' }, { name: 'joining_date', label: 'r3.hr.joining_date', kind: 'date' }]
  return <ResourcePage title="r3.hr.staff" endpoint="hr/staff"
    columns={[{ key: 'employee_id', label: 'r3.hr.employee_id' }, { key: 'name', label: 'r3.name' }, { key: 'designation', label: 'r3.hr.designation' }, { key: 'status', label: 'r3.status', kind: 'status' }]}
    create={{ label: 'r3.hr.new_staff', fields: f }}
    edit={{ fields: [...f.slice(1), { name: 'leaving_date', label: 'r3.hr.leaving_date', kind: 'date' }, { name: 'status', label: 'r3.status', kind: 'select', options: ['active', 'inactive', 'on_leave'] }] }} />
}

export function Components() {
  return <ResourcePage title="r3.hr.components" endpoint="hr/salary-components"
    columns={[{ key: 'code', label: 'r3.code' }, { key: 'name', label: 'r3.name', value: r => (typeof r.name === 'object' ? (r.name?.bn ?? r.name?.en) : r.name) },
      { key: 'type', label: 'r3.type', kind: 'enum' }, { key: 'calc', label: 'r3.hr.calc', kind: 'enum' }, { key: 'is_active', label: 'r3.active', kind: 'bool' }]}
    create={{ label: 'r3.hr.new_component', defaults: { type: 'earning', calc: 'fixed' }, fields: [{ name: 'code', label: 'r3.code', required: true },
      { name: 'name_bn', label: 'r3.hr.name_bn', required: true }, { name: 'name_en', label: 'r3.hr.name_en', required: true },
      { name: 'type', label: 'r3.type', kind: 'select', options: ['earning', 'deduction'] }, { name: 'calc', label: 'r3.hr.calc', kind: 'select', options: ['fixed', 'percent_basic'] },
      { name: 'taxable', label: 'r3.hr.taxable', kind: 'checkbox' }],
      transform: ({ name_bn, name_en, ...v }) => ({ ...v, name: { bn: name_bn, en: name_en } }) }} />
}

export function Revisions() {
  return <ResourcePage title="r3.hr.revisions" endpoint="hr/revisions"
    columns={[...PAYEE, { key: 'kind', label: 'r3.type', kind: 'enum' }, { key: 'effective_from', label: 'r3.hr.effective_from', kind: 'date' },
      { key: 'new_basic', label: 'r3.hr.new_basic', kind: 'money' }, { key: 'status', label: 'r3.status', kind: 'status' }]}
    create={{ label: 'r3.hr.propose', defaults: { kind: 'increment', change_mode: 'amount', arrears_policy: 'none' }, fields: [{ name: 'payee', label: 'r3.hr.payee', kind: 'payee', wide: true },
      { name: 'kind', label: 'r3.type', kind: 'select', options: ['increment', 'decrement', 'promotion', 'correction'] },
      { name: 'change_mode', label: 'r3.hr.change_mode', kind: 'select', options: ['set', 'amount', 'percent'] }, { name: 'change_value', label: 'r3.hr.change_value', kind: 'money', required: true },
      { name: 'effective_from', label: 'r3.hr.effective_from', kind: 'date', required: true }, { name: 'arrears_policy', label: 'r3.hr.arrears', kind: 'select', options: ['none', 'auto'] },
      { name: 'reason', label: 'r3.reason', wide: true }] }}
    actions={[{ key: 'approve', label: 'r3.approve', when: r => r.status === 'proposed', path: r => `/hr/revisions/${r.id}/approve` },
      { key: 'reject', label: 'r3.reject', danger: true, when: r => r.status === 'proposed', path: r => `/hr/revisions/${r.id}/reject` }]}
    pdfs={[{ key: 'letter', label: 'r3.hr.letter', when: r => r.status === 'approved', path: r => `/hr/revisions/${r.id}/letter.pdf` }]} />
}

export function Bonus() {
  return <ResourcePage title="r3.hr.bonus" endpoint="hr/bonus-schemes"
    columns={[{ key: 'name', label: 'r3.name' }, { key: 'pay_month', label: 'r3.hr.month' }, { key: 'basis', label: 'r3.hr.basis', kind: 'enum' }, { key: 'value', label: 'r3.hr.value' }, { key: 'status', label: 'r3.status', kind: 'status' }]}
    create={{ label: 'r3.hr.new_bonus', defaults: { basis: 'basic', kind: 'festival' }, fields: [{ name: 'name', label: 'r3.name', required: true },
      { name: 'pay_month', label: 'r3.hr.month', required: true }, { name: 'basis', label: 'r3.hr.basis', kind: 'select', options: ['basic', 'gross', 'fixed'] },
      { name: 'value', label: 'r3.hr.value', kind: 'money', required: true }, { name: 'min_service_months', label: 'r3.hr.min_service' }, { name: 'max_amount', label: 'r3.hr.max_amount', kind: 'money' }] }}
    actions={[{ key: 'apply', label: 'r3.hr.apply', when: r => r.status === 'draft', path: r => `/hr/bonus-schemes/${r.id}/apply` },
      { key: 'cancel', label: 'r3.hr.cancel', danger: true, when: r => r.status === 'draft', path: r => `/hr/bonus-schemes/${r.id}/cancel` }]} />
}

export function Adjustments() {
  return <ResourcePage title="r3.hr.adjustments" endpoint="hr/adjustments"
    columns={[...PAYEE, { key: 'kind', label: 'r3.type', kind: 'enum' }, { key: 'direction', label: 'r3.hr.direction', kind: 'enum' }, { key: 'amount', label: 'r3.amount', kind: 'money' },
      { key: 'month', label: 'r3.hr.month' }, { key: 'status', label: 'r3.status', kind: 'status' }]}
    create={{ label: 'r3.hr.new_adjustment', defaults: { kind: 'overtime', direction: 'earning', month: thisMonth() }, fields: [{ name: 'payee', label: 'r3.hr.payee', kind: 'payee', wide: true },
      { name: 'kind', label: 'r3.type', kind: 'select', options: ['bonus', 'allowance', 'overtime', 'extra_class', 'arrear', 'fine', 'recovery', 'other'] },
      { name: 'direction', label: 'r3.hr.direction', kind: 'select', options: ['earning', 'deduction'] }, { name: 'amount', label: 'r3.amount', kind: 'money', required: true },
      { name: 'month', label: 'r3.hr.month', required: true }, { name: 'description', label: 'r3.note', wide: true }] }}
    actions={[{ key: 'approve', label: 'r3.approve', when: r => r.status === 'pending', path: r => `/hr/adjustments/${r.id}/approve` },
      { key: 'cancel', label: 'r3.hr.cancel', danger: true, when: r => ['pending', 'approved'].includes(r.status), path: r => `/hr/adjustments/${r.id}/cancel` }]} />
}

export function Advances() {
  const act = (a, when, fields) => ({ key: a, label: `r3.hr.adv.${a}`, when, path: r => `/hr/advances/${r.id}/${a}`, fields })
  return <ResourcePage title="r3.hr.advances" endpoint="hr/advances"
    columns={[...PAYEE, { key: 'amount', label: 'r3.amount', kind: 'money' }, { key: 'recovered', label: 'r3.hr.recovered', kind: 'money' },
      { key: 'installment_amount', label: 'r3.hr.installment', kind: 'money' }, { key: 'status', label: 'r3.status', kind: 'status' }]}
    create={{ label: 'r3.hr.new_advance', defaults: { recover_from_month: thisMonth() }, fields: [{ name: 'payee', label: 'r3.hr.payee', kind: 'payee', wide: true },
      { name: 'amount', label: 'r3.amount', kind: 'money', required: true }, { name: 'installments', label: 'r3.hr.installments' },
      { name: 'recover_from_month', label: 'r3.hr.recover_from', required: true }, { name: 'reason', label: 'r3.reason', wide: true }] }}
    actions={[act('approve', r => r.status === 'requested'), act('reject', r => r.status === 'requested'),
      act('disburse', r => r.status === 'approved', [{ name: 'date', label: 'r3.date', kind: 'date', required: true }, { name: 'payment_method', label: 'r3.method', kind: 'select', options: ['cash', 'bank', 'bkash', 'nagad', 'rocket', 'other'], required: true }]),
      act('skip-installment', r => r.status === 'active', [{ name: 'month', label: 'r3.hr.month', required: true }, { name: 'reason', label: 'r3.reason', required: true }]),
      act('write-off', r => r.status === 'active', [{ name: 'reason', label: 'r3.reason', required: true, wide: true }])]} />
}

/** who gets how much in one run - before the approval too, when it can still be sent back */
function RunItems({ run, onClose }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const q = useQuery({ queryKey: ['hr/payroll-runs', run.id, 'items'], queryFn: () => api.get(`/hr/payroll-runs/${run.id}`).then(r => (r.data.data.items ?? []).map(i => ({ ...i, stale: r.data.stale, unmarked: r.data.unmarked_days?.[i.id] ?? [], groups: r.data.days?.[i.id] }))) })
  const money = (key, label) => ({ key, label: t(label), numeric: true, render: r => <Ltr>{fmtMoney(r[key], locale)}</Ltr> })
  // D400 (2) PRL.2: once the pay method is set, the pay that waited for it is let go; the server refuses where it is still missing
  const qc = useQueryClient()
  const [busy, setBusy] = useState(false)
  const waiting = ['draft', 'reviewed', 'approved'].includes(run.status) ? (q.data ?? []).filter(i => i.status === 'held' && i.hold_reason === 'no_pay_account') : []
  const release = async () => {
    setBusy(true)
    let done = 0
    for (const i of waiting) try { await api.patch(`/hr/payroll-items/${i.id}`, { action: 'release' }); done++ } catch { /* counted below */ }
    const toast = useUiStore.getState().addToast
    if (done) toast(t('r3.hr.released', { n: done }))
    if (done < waiting.length) toast(t('r3.hr.release_left', { n: waiting.length - done }), 'error')
    await qc.invalidateQueries({ queryKey: ['hr/payroll-runs'] })
    setBusy(false)
  }
  return (
    <Modal open onClose={onClose} title={`${t('r3.hr.run_items')} · ${run.month}`} size="wide">
      {/* D400 (3): the attendance or the rules changed after the pay was worked out */}
      {q.data?.[0]?.stale && <p className="mb-3 border-s-4 border-primary ps-3 text-sm" role="alert" data-testid="stale-run">{t(`r3.hr.rules.stale_${run.status === 'reviewed' ? 'reviewed' : 'draft'}`)}</p>}
      {/* D383 (13): the days nobody entered anything for, apart from the days marked absent; the pay is the server's as before */}
      {q.data?.some(i => i.unmarked.length > 0) && <div className="mb-3 flex flex-col gap-1 text-sm" data-testid="unmarked-days"><p className="font-medium">{t('r3.hr.unmarked')}</p>
        <ul>{q.data.filter(i => i.unmarked.length > 0).map(i => <li key={i.id}><span dir="auto">{i.payee_name || i.payee_id}</span>: {i.unmarked.map(d => fmtDate(d, locale)).join(', ')}</li>)}</ul></div>}
      {waiting.length > 0 && <div className="mb-3 print:hidden" data-write><Button write variant="secondary" loading={busy} onClick={release} data-action="release-held">{t('r3.hr.release')}</Button></div>}
      <List rows={q.data} loading={q.isPending} error={q.isError} onRetry={q.refetch} columns={[
        { key: 'payee_name', label: t('r3.name'), primary: true, render: r => <span dir="auto">{r.payee_name || r.payee_id}</span> },
        money('net', 'r3.hr.net'), { key: 'status', label: t('r3.status'), render: r => <><StatusBadge status={r.status} />{r.status === 'held' && r.hold_reason && <span className="ms-1 text-xs text-content-muted">{holdReason(t, r.hold_reason)}</span>}
          {/* the card of a phone has room for three fields only, so the days and the reasons stand here */}
          <span className="mt-1 flex flex-col gap-1 md:hidden">{r.groups && <DayGroups days={{ ...r.groups, unmarked: r.unmarked.length }} />}{r.breakdown?.some(l => l.parts?.length) && <CutReasons item={r} />}</span></> },
        { key: 'days', label: t('r3.hr.paid_days'), render: r => <Ltr>{r.paid_days} / {r.days_in_month}</Ltr> },
        money('gross', 'r3.hr.gross'), money('total_deductions', 'r3.values.deduction'),
        // D400 (3) PRL.3
        ...(q.data?.some(i => i.groups) ? [{ key: 'groups', label: t('r3.hr.rules.days'), render: r => <DayGroups days={r.groups && { ...r.groups, unmarked: r.unmarked.length }} /> }] : []),
        ...(q.data?.some(i => (i.breakdown ?? []).some(l => l.parts?.length)) ? [{ key: 'cuts', label: t('r3.hr.rules.cuts'), render: r => <CutReasons item={r} /> }] : [])]} />
    </Modal>
  )
}
// the server's own two reasons have words; any other is what a person wrote
const holdReason = (t, v) => t(`r3.hr.hold.${v}`, { defaultValue: v })

export function Payroll() {
  const [open, setOpen] = useState(null)
  const tr = (a, when, danger) => ({ key: a, label: `r3.hr.run.${a}`, when, danger, fields: ['reject', 'cancel'].includes(a) ? REASON : undefined, path: r => `/hr/payroll-runs/${r.id}/${a}` })
  return <>{open && <RunItems run={open} onClose={() => setOpen(null)} />}<ResourcePage title="r3.hr.payroll" endpoint="hr/payroll-runs" intro="r3.hr.payroll_hint"
    columns={[{ key: 'month', label: 'r3.hr.month' }, { key: 'kind', label: 'r3.type', kind: 'enum' }, { key: 'label', label: 'r3.title' },
      { key: 'total_net', label: 'r3.hr.total_net', kind: 'money' }, { key: 'status', label: 'r3.status', kind: 'status' }]}
    create={{ label: 'r3.hr.new_run', defaults: { month: thisMonth(), kind: 'regular' }, fields: [{ name: 'month', label: 'r3.hr.month', required: true },
      { name: 'kind', label: 'r3.type', kind: 'select', options: ['regular', 'bonus'] }, { name: 'label', label: 'r3.title' }] }}
    actions={[tr('recompute', r => r.status === 'draft'), tr('review', r => r.status === 'draft'), tr('approve', r => r.status === 'reviewed'),
      tr('reject', r => r.status === 'reviewed', true), tr('pay', r => r.status === 'approved'), tr('cancel', r => ['draft', 'reviewed'].includes(r.status), true)]}
    pdfs={[{ key: 'register', label: 'r3.hr.register', when: r => ['approved', 'paid'].includes(r.status), path: r => `/hr/payroll-runs/${r.id}/register.pdf` }]}
    views={[{ key: 'items', label: 'r3.hr.run_items', onOpen: setOpen }]}><PayrollRules /></ResourcePage></>
}

export function ProvidentFund() {
  return <ResourcePage title="r3.hr.pf" endpoint="hr/pf/entries"
    columns={[...PAYEE, { key: 'month', label: 'r3.hr.month' }, { key: 'kind', label: 'r3.type', kind: 'enum' }, { key: 'amount', label: 'r3.amount', kind: 'money' }, { key: 'note', label: 'r3.note' }]}
    create={{ label: 'r3.hr.pf_entry', defaults: { kind: 'interest', month: thisMonth() }, fields: [{ name: 'payee', label: 'r3.hr.payee', kind: 'payee', wide: true },
      { name: 'kind', label: 'r3.type', kind: 'select', options: ['interest', 'adjustment'] }, { name: 'month', label: 'r3.hr.month', required: true },
      { name: 'amount', label: 'r3.amount', kind: 'money', required: true }, { name: 'note', label: 'r3.reason', required: true, wide: true }] }}
    pdfs={[{ key: 'statement', label: 'r3.don.statement', path: r => `/hr/pf/${r.payee_type}/${r.payee_id}/statement.pdf` }]} />
}

const LEAVE_COLS = [{ key: 'leave_type', label: 'r3.type' }, { key: 'from_date', label: 'r3.from', kind: 'date' }, { key: 'to_date', label: 'r3.to', kind: 'date' },
  { key: 'total_days', label: 'r3.hr.days' }, { key: 'reason', label: 'r3.reason' }, { key: 'status', label: 'r3.status', kind: 'status' }]
const LEAVE_DATES = [{ name: 'from_date', label: 'r3.from', kind: 'date', required: true }, { name: 'to_date', label: 'r3.to', kind: 'date', required: true }, { name: 'reason', label: 'r3.reason', wide: true },
  { name: 'leave_address', label: 'leave_address.ask', wide: true }]

export function Leave() {
  const { has } = useModules()
  const me = useAuthStore(s => s.user?.id)
  const [periods, setPeriods] = useState(null)
  const [balance, setBalance] = useState(null)
  const [address, setAddress] = useState(null)
  const tr = (a, when, danger) => ({ key: a, label: `r3.hr.leave.${a}`, when, danger, method: 'patch', fields: a === 'cancel' ? REASON : undefined, path: r => `/hr/leaves/${r.id}/${a}` })
  const typeFields = [{ name: 'name', label: 'r3.name', required: true }, { name: 'max_days_per_year', label: 'r3.hr.max_days', required: true }, { name: 'is_paid', label: 'r3.hr.paid_leave', kind: 'checkbox' }]
  // D201 SUBM.1: a pending Teacher leave with class periods is approved together with its substitutes (panel above the list)
  return <div className="flex flex-col gap-6"><LeaveCoverApproval />{address && <LeaveAddressModal leave={address} onClose={() => setAddress(null)} />}{balance && <LeaveBalanceModal leave={balance} onClose={() => setBalance(null)} />}{periods && <LeavePeriods leave={periods} onClose={() => setPeriods(null)} />}<ResourcePage title="r3.hr.leaves" endpoint="hr/leaves"
    columns={[{ key: 'name', label: 'r3.name' }, ...LEAVE_COLS]}
    createWith={{ label: 'r3.hr.new_leave', Form: LeaveEntry }}
    // D366 (6) LCR.4: the substitutes of an approved leave are changed here too
    views={[{ key: 'balance', label: 'leave_balance.title', onOpen: setBalance }, addressView(setAddress), { key: 'periods', label: 'substitution.change', onOpen: setPeriods, when: r => has('substitution') && r.user_id && r.user_id !== me && r.status === 'approved' && dayOf(r.to_date) >= today() }]}
    // D393 (3) LVF.3: the application on paper; one's own is printed on the own page
    pdfs={[{ key: 'application', label: 'leave_address.paper', when: r => r.user_id !== me, path: r => `/hr/leaves/${r.id}/application.pdf` }]}
    // an approved leave can be cancelled only before it starts (LeaveService)
    actions={[tr('approve', r => r.status === 'pending'), tr('reject', r => r.status === 'pending', true),
      tr('cancel', r => r.status === 'pending' || (r.status === 'approved' && dayOf(r.from_date) > today()), true)]} />
    <ResourcePage title="r3.hr.leave_types" endpoint="hr/leave-types" intro="r3.hr.leave_types_hint"
      columns={[{ key: 'name', label: 'r3.name' }, { key: 'max_days_per_year', label: 'r3.hr.max_days' }, { key: 'is_paid', label: 'r3.hr.paid_leave', kind: 'bool' }]}
      create={{ label: 'r3.hr.new_leave_type', defaults: { is_paid: true }, fields: typeFields }} edit={{ fields: typeFields }} /></div>
}

/** /teacher/leave: the teacher's own requests (the API answers with their own only, and with the kinds of leave to choose from).
 *  D366 LCR.3: with the substitution module a new one is kept as a draft first, so substitutes can be asked before it is handed in */
export function MyLeave() {
  const { t } = useTranslation()
  const { has } = useModules()
  const plan = has('substitution')
  const [address, setAddress] = useState(null)
  const types = useQuery({ queryKey: ['teacher/leave', 'types'], queryFn: () => api.get('/teacher/leave').then(r => ({ types: r.data.types ?? [], balance: r.data.balance })) })
  if (types.data && !types.data.types.length) return <><PageHeader title={t('r3.hr.my_leave')} /><EmptyState title={t('r3.hr.no_leave_types')} /></>
  return <ResourcePage title="r3.hr.my_leave" endpoint="teacher/leave" columns={LEAVE_COLS} intro={plan ? 'r3.hr.my_leave_hint' : undefined}
    create={{ label: 'r3.hr.ask_leave', transform: v => (plan ? { ...v, draft: true } : v), fields: [{ name: 'leave_type_id', label: 'r3.type', kind: 'select', required: true, wide: true,
      choices: (types.data?.types ?? []).map(o => ({ value: String(o.id), label: `${o.name} (${t('r3.hr.days_a_year', { n: o.max_days_per_year })})` })) }, ...LEAVE_DATES] }}
    actions={[{ key: 'cancel', label: 'r3.hr.leave.cancel', danger: true, method: 'patch', fields: REASON, when: r => r.status === 'pending', path: r => `/hr/leaves/${r.id}/cancel` }]}
    views={[addressView(setAddress)]}
    pdfs={[{ key: 'application', label: 'leave_address.paper', when: r => r.printable, path: r => `/teacher/leave/${r.id}/application.pdf` }]}>{address && <LeaveAddressModal leave={address} onClose={() => setAddress(null)} />}{types.data?.balance?.length > 0 && <Card className="mb-4"><BalanceTable rows={types.data.balance} title={t('leave_balance.mine')} /></Card>}<MyLeavePlans /></ResourcePage>
}

const HR_REPORTS = ['register', 'held', 'monthly-cost']
export function HrReports() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const [name, setName] = useState('register')
  const [month, setMonth] = useState(thisMonth)
  const q = useQuery({ queryKey: ['hr/reports', name, month], queryFn: () => api.get(`/hr/reports/${name}`, { params: { month } }).then(r => r.data.data), retry: false })
  // the register comes run by run: one line per person, then the total of the run
  const rows = (q.data ?? []).flatMap((r, i) => (r.run
    ? [...r.items.map(x => ({ id: x.id, name: x.payee_name || x.payee_id, slip_no: x.slip_no, gross: x.gross, total_deductions: x.total_deductions, net: x.net, status: x.status })),
      { id: `total-${r.run.id}`, name: t('r3.hr.run_total', { title: r.run.label || r.run.month }), net: r.net }]
    : name === 'held' ? [{ id: r.id, name: r.payee_name || r.payee_id, net: r.net, reason: holdReason(t, r.hold_reason) }] : [{ id: i, ...r, kind: t(`r3.values.${r.kind}`, { defaultValue: r.kind }) }]))
  const keys = rows[0] ? Object.keys(rows[0]).filter(k => k !== 'id') : []
  const money = (k) => /amount|gross|net|basic|total|cost|earnings|deductions/.test(k)
  return (
    <div>
      <PageHeader title={t('r3.hr.reports')} />
      <Card><div className="grid gap-3 sm:grid-cols-3">
        <Select label={t('r3.acc.report')} value={name} onChange={e => setName(e.target.value)} options={HR_REPORTS.map(r => ({ value: r, label: t(`r3.hr.report_names.${r}`) }))} />
        <Input label={t('r3.hr.month')} ltr value={month} onChange={e => setMonth(e.target.value)} />
      </div></Card>
      <Card><List rows={rows} loading={q.isFetching} error={q.isError} onRetry={q.refetch} columns={keys.map((k, i) => ({ key: k, label: t(`r3.cols.${k}`, { defaultValue: k }), primary: i === 0, numeric: money(k),
        render: r => k === 'status' ? (r[k] ? <StatusBadge status={r[k]} /> : null) : money(k) ? <Ltr>{r[k] == null ? '—' : fmtMoney(r[k], locale)}</Ltr> : <span dir="auto">{r[k] ?? '—'}</span> }))} /></Card>
    </div>
  )
}

// Annual increments: preview first (the server computes every new salary), then apply the previewed batch by its token
export function Increments() {
  const head = useAuthStore(s => s.role) === 'admin'   // whoever works here by a tick never proposes their own raise (D353 (4))
  return <ResourcePage title="r3.hr.increments" endpoint="hr/revisions" params={{ kind: 'increment' }} intro={head ? 'r3.hr.increments_hint' : 'r3.hr.increments_hint_own'}
    columns={[...PAYEE, { key: 'effective_from', label: 'r3.hr.effective_from', kind: 'date' }, { key: 'new_basic', label: 'r3.hr.new_basic', kind: 'money' }, { key: 'status', label: 'r3.status', kind: 'status' }]}
    create={{ label: 'r3.hr.batch_increment', path: '/hr/increment-batches', defaults: { who: 'both', arrears_policy: 'none' }, fields: [{ name: 'who', label: 'r3.hr.payee', kind: 'select', required: true, options: ['both', 'teacher', 'staff'] },
      { name: 'percent', label: 'r3.hr.percent' },
      { name: 'amount', label: 'r3.amount', kind: 'money' }, { name: 'effective_from', label: 'r3.hr.effective_from', kind: 'date', required: true },
      { name: 'label', label: 'r3.title' }, { name: 'arrears_policy', label: 'r3.hr.arrears', kind: 'select', options: ['none', 'auto'] }],
      // payee_types (docs/modules/staff-payroll.md section 3.2) is required: without it the server refused every batch
      transform: async ({ who, ...v }) => ({ preview_token: (await api.post('/hr/increment-batches/preview', { ...v, payee_types: who === 'both' ? ['teacher', 'staff'] : [who] })).data.data.preview_token }) }} />
}

// The teacher's own payslips (D33: own slips only, the API filters them)
export function MySalary() {
  return <ResourcePage title="r3.hr.my_salary" endpoint="teacher/salary/slips"
    columns={[{ key: 'month', label: 'r3.hr.month' }, { key: 'slip_no', label: 'r3.hr.slip_no' }, { key: 'gross', label: 'r3.hr.gross', kind: 'money' },
      { key: 'net', label: 'r3.hr.net', kind: 'money' }, { key: 'status', label: 'r3.status', kind: 'status' }]}
    pdfs={[{ key: 'slip', label: 'r3.hr.payslip', path: r => `/teacher/salary/slips/${r.id}.pdf` }]} />
}
