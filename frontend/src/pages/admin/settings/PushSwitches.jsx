import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useUiStore } from '../../../store/uiStore'
import Card from '../../../components/Card'
import Loader from '../../../components/Loader'
import { ErrorState } from '../../../components/StateViews'
import { usePageAccess } from '../../../features/admin-panel/usePageRole'

// D365 (4b), D372: push messages to phones - one switch for the institution (on at first) and one per event. Saved per change.
// Everything not named here is for the students and parents, so a new event always shows somewhere.
const STAFF = ['staff_leave', 'leave_substitution', 'student_leave', 'exam_marks', 'risk_high', 'cpd_enrolled', 'salary', 'teacher_payout_paid', 'ai_review', 'routine_changed', 'homework_submitted', 'duty_new', 'access_changed', 'presence_in', 'presence_out', 'presence_edited', 'presence_request', 'presence_off']
const OFFICE = ['admission_lead', 'device_silent', 'syllabus_digest', 'subscription', 'wallet_recharge', 'domain_purchase', 'support_reply', 'attendance_missing', 'fee_waiver', 'payroll_waiting', 'sms_low', 'request_waiting', 'payment_review', 'stock_low', 'admin_new', 'import_finished', 'cash_book', 'finance_daily', 'settings_changed']
const EVERYONE = ['account_security', 'message_new', 'emergency_alert']
const groupOf = (key) => (STAFF.includes(key) ? 'staff' : OFFICE.includes(key) ? 'office' : EVERYONE.includes(key) ? 'everyone' : 'parents')

export default function PushSwitches() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const viewOnly = usePageAccess() === 'view'   // D353 (3)
  const [saving, setSaving] = useState(false)
  const q = useQuery({ queryKey: ['push', 'settings'], queryFn: () => api.get('/admin/settings/push').then(r => r.data.data) })
  if (q.isPending) return <Loader type="skeleton" rows={4} />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const change = async (body) => {
    setSaving(true)
    try {
      const r = await api.put('/admin/settings/push', body)
      qc.setQueryData(['push', 'settings'], r.data.data)
      useUiStore.getState().addToast(t('common.saved'))
    } catch { /* the interceptor shows the error */ } finally { setSaving(false) }
  }
  const toggle = (name, label, on, body, off = false) => (
    <label className="flex items-center justify-between gap-3 py-2">
      <span className="font-medium">{label}</span>
      <input type="checkbox" role="switch" name={name} checked={on} onChange={e => change(body(e.target.checked))} disabled={viewOnly || saving || off} className="h-5 w-5 shrink-0 accent-[var(--color-primary)]" />
    </label>
  )
  const { enabled, ready, events } = q.data
  return (
    <Card className="flex flex-col gap-3" data-testid="push-switches">
      <h2 className="font-semibold">{t('sms.push.title')}</h2>
      <p className="text-sm text-content-muted">{t('sms.push.hint')}</p>
      {!ready && <p className="border-s-4 border-primary ps-3 text-sm" role="status">{t('sms.push.not_ready')}</p>}
      <div className="flex flex-col divide-y divide-line">
        {toggle('push_enabled', t('sms.push.enabled'), enabled, on => ({ enabled: on }))}
      </div>
      {['parents', 'staff', 'office', 'everyone'].map(group => {
        const rows = Object.entries(events).filter(([key]) => groupOf(key) === group)
        return rows.length > 0 && (
          <section key={group} className="ps-4">
            <h3 className="text-sm font-semibold text-content-muted">{t(`sms.push.groups.${group}`)}</h3>
            <div className="flex flex-col divide-y divide-line">
              {rows.map(([key, on]) => <div key={key}>{toggle(`push_${key}`, t(`sms.push.names.${key}`), on, v => ({ events: { [key]: v } }), !enabled)}</div>)}
            </div>
          </section>
        )
      })}
    </Card>
  )
}
