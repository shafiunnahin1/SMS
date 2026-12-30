import { useQueries } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '../../api/axios'
import Modal from '../../ui/variants/Modal'
import { useLocale } from '../../ui/I18nProvider'
import { dhakaDay, fmtNumber } from '../../i18n/format'

// D393 (1) LVF.1: the days of leave a person has, has used and has left, per type, in one calendar year; days that wait for a decision apart
export function BalanceTable({ rows, title }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const n = (v) => fmtNumber(v, locale)
  if (!rows?.length) return null
  return (
    <div data-testid="leave-balance" className="overflow-x-auto">
      <table className="w-full text-sm">
        <caption className="pb-1 text-start font-medium">{title ?? t('leave_balance.title')} · {String(rows[0].year)}</caption>
        <thead><tr className="border-b border-line text-content-muted">
          <th scope="col" className="py-1 pe-2 text-start font-normal">{t('r3.type')}</th>
          {['allowed', 'used', 'remaining', 'pending'].map(k => <th key={k} scope="col" className="px-1 py-1 text-end font-normal">{t(`leave_balance.${k}`)}</th>)}
        </tr></thead>
        <tbody>{rows.map(r => (
          <tr key={r.leave_type_id} className="border-b border-line">
            <th scope="row" className="py-1 pe-2 text-start font-normal"><span dir="auto">{r.name}</span></th>
            <td className="px-1 py-1 text-end">{n(r.allowed)}</td><td className="px-1 py-1 text-end">{n(r.used)}</td>
            <td className="px-1 py-1 text-end font-medium">{n(r.remaining)}</td><td className="px-1 py-1 text-end">{n(r.pending)}</td>
          </tr>))}</tbody>
        <tfoot><tr><th scope="row" colSpan={2} className="py-1 pe-2 text-start font-medium">{t('leave_balance.total_used')}</th>
          <td className="px-1 py-1 text-end font-medium">{n(rows.reduce((a, r) => a + r.used, 0))}</td><td colSpan={2} /></tr></tfoot>
      </table>
    </div>
  )
}

/** what an approver sees of the person whose leave it is: this year, and the year of the leave too when that is another one.
 *  `leave`: { user_id | staff_id, from_date, to_date } */
export default function LeaveBalance({ leave }) {
  const { t } = useTranslation()
  const person = leave.user_id ? { type: 'teacher', id: leave.user_id } : { type: 'staff', id: leave.staff_id }
  const years = [...new Set([dhakaDay(0), leave.from_date, leave.to_date].filter(Boolean).map(d => Number(String(d).slice(0, 4))).filter(y => y >= 1900 && y <= 2200))].sort()
  const q = useQueries({ queries: years.map(year => ({ queryKey: ['hr/leaves', 'balance', person.type, person.id, year], retry: false,
    queryFn: () => api.get('/hr/leaves/balance', { params: { ...person, year } }).then(r => r.data.data) })) })
  return <div className="flex flex-col gap-3">{q.map((x, i) => (x.isError ? <p key={years[i]} className="text-sm">{t('leave_balance.failed')}</p>
    : x.isPending ? <p key={years[i]} className="text-sm text-content-muted">…</p> : <BalanceTable key={years[i]} rows={x.data} />))}</div>
}

export function LeaveBalanceModal({ leave, onClose }) {
  const { t } = useTranslation()
  return <Modal open size="wide" onClose={onClose} title={`${leave.name} · ${t('leave_balance.title')}`}><LeaveBalance leave={leave} /></Modal>
}
