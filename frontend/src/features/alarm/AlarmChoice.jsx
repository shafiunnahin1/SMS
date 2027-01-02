import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { useAuthStore } from '../../store/authStore'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtTime } from '../../i18n/format'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { Select } from '../../components/FormField'
import { tellAlarm, useAlarmInfo } from './appAlarm'

const MINUTES = [10, 15, 20, 30, 45, 60, 90, 120]

// D386 (4) WAKE.1: the person's own choice about the morning alarm, beside the push choice on the profile and the notifications page
export default function AlarmChoice() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const here = useAuthStore(s => ['admin', 'teacher', 'accountant', 'institution_staff', 'student', 'parent'].includes(s.user?.role))   // not on the central host
  const [saving, setSaving] = useState(false)
  const info = useAlarmInfo()
  const q = useQuery({ queryKey: ['alarm'], enabled: here, queryFn: () => api.get('/alarm', { background: true }).then(r => r.data.data) })
  if (!q.data?.institution_on || !q.data.applies) return null
  const { on, minutes, missing, times } = q.data
  const change = async (body) => {
    setSaving(true)
    try {
      const r = await api.put('/alarm', body)
      qc.setQueryData(['alarm'], r.data.data)
      tellAlarm({ type: 'set', at: r.data.data.times })
      useUiStore.getState().addToast(t('common.saved'))
    } catch { /* the interceptor shows the error */ } finally { setSaving(false) }
  }
  return (
    <Card className="mb-4 flex flex-col gap-2" data-testid="alarm-choice">
      <h2 className="font-semibold">{t('notifications.alarm.title')}</h2>
      <label className="flex items-center justify-between gap-3">
        <span>{t('notifications.alarm.on')}</span>
        <input type="checkbox" role="switch" name="alarm_on" checked={on} disabled={saving} onChange={e => change({ on: e.target.checked })} className="h-5 w-5 shrink-0 accent-[var(--color-primary)]" />
      </label>
      {on && <Select className="max-w-xs" name="alarm_minutes" label={t('notifications.alarm.minutes')} value={String(minutes)} disabled={saving} onChange={e => change({ minutes: Number(e.target.value) })}
        options={[...new Set([...MINUTES, minutes])].sort((a, b) => a - b).map(n => ({ value: String(n), label: t('notifications.alarm.before', { n }) }))} />}
      {on && missing && <p className="border-s-4 border-primary ps-3 text-sm">{t(`notifications.alarm.missing_${missing}`)}</p>}
      {on && times[0] && <p className="text-sm" data-testid="alarm-next">{t('notifications.alarm.next')}: {fmtDate(times[0], locale)}, {fmtTime(times[0], locale)}</p>}
      {on && info && (!info.exact || !info.notifications) && (
        <div className="flex flex-wrap items-center justify-between gap-2 border-s-4 border-primary ps-3 text-sm">
          <span>{t('notifications.alarm.ask')}</span><Button variant="secondary" onClick={() => tellAlarm({ type: 'ask' })}>{t('notifications.alarm.allow')}</Button>
        </div>
      )}
      <p className="text-sm text-content-muted">{t('notifications.alarm.hint')}</p>
    </Card>
  )
}
