import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useUiStore } from '../../../store/uiStore'
import Card from '../../../components/Card'
import Loader from '../../../components/Loader'
import { ErrorState } from '../../../components/StateViews'
import { usePageAccess } from '../../../features/admin-panel/usePageRole'

// D365 (7) PUSH.1: push messages to phones - one switch for the institution (off at first) and one per event. Saved per change.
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
        {Object.entries(events).map(([key, on]) => (
          <div key={key} className="ps-4">{toggle(`push_${key}`, t(`sms.push.names.${key}`), on, v => ({ events: { [key]: v } }), !enabled)}</div>
        ))}
      </div>
    </Card>
  )
}
