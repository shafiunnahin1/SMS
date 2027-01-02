import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { Link } from 'react-router-dom'
import api from '../../../api/axios'
import { useUiStore } from '../../../store/uiStore'
import { useModules } from '../../../hooks/useModules'
import Card from '../../../components/Card'
import Loader from '../../../components/Loader'
import { ErrorState } from '../../../components/StateViews'
import { usePageAccess } from '../../../features/admin-panel/usePageRole'

// D386 (4) WAKE.1: the morning alarm for the whole institution (on at first)
export default function AlarmSwitch() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const viewOnly = usePageAccess() === 'view'   // D353 (3)
  const calendar = useModules().has('academic_calendar')
  const [saving, setSaving] = useState(false)
  const q = useQuery({ queryKey: ['alarm', 'settings'], queryFn: () => api.get('/admin/settings/alarm').then(r => r.data.data) })
  if (q.isPending) return <Loader type="skeleton" rows={2} />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  const change = async (enabled) => {
    setSaving(true)
    try {
      const r = await api.put('/admin/settings/alarm', { enabled })
      qc.setQueryData(['alarm', 'settings'], r.data.data)
      useUiStore.getState().addToast(t('common.saved'))
    } catch { /* the interceptor shows the error */ } finally { setSaving(false) }
  }
  return (
    <Card className="flex flex-col gap-3" data-testid="alarm-switch">
      <h2 className="font-semibold">{t('sms.alarm.title')}</h2>
      <label className="flex items-center justify-between gap-3">
        <span className="font-medium">{t('sms.alarm.enabled')}</span>
        <input type="checkbox" role="switch" name="alarm_enabled" checked={q.data.enabled} onChange={e => change(e.target.checked)} disabled={viewOnly || saving} className="h-5 w-5 shrink-0 accent-[var(--color-primary)]" />
      </label>
      {!q.data.weekly_set && <p className="border-s-4 border-primary ps-3 text-sm" role="status">{t('sms.alarm.weekly')}</p>}
      <p className="text-sm text-content-muted">{t('sms.alarm.hint')} {calendar && <Link className="text-primary-fg underline" to="/admin/academic/calendar">{t('sms.alarm.link')}</Link>}</p>
    </Card>
  )
}
