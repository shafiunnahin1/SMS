import { useEffect, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { APP_EVENT, appPhone, askPermission } from './appPush'

// D365 (8) PUSH.2: the person's own push choice, on the profile and on the notifications page (students, parents and accountants have no
// profile page). Shown only where the institution uses push; inside the app it also says when the phone itself does not allow messages.
export default function PushChoice() {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [saving, setSaving] = useState(false)
  const [permission, setPermission] = useState(() => appPhone()?.permission)
  useEffect(() => {
    const read = () => setPermission(appPhone()?.permission)
    window.addEventListener(APP_EVENT, read)
    return () => window.removeEventListener(APP_EVENT, read)
  }, [])
  const q = useQuery({ queryKey: ['push', 'preference'], queryFn: () => api.get('/push-preference', { background: true }).then(r => r.data.data) })
  if (!q.data?.offered) return null
  const change = async (on) => {
    setSaving(true)
    try {
      const r = await api.put('/push-preference', { on })
      qc.setQueryData(['push', 'preference'], r.data.data)
      useUiStore.getState().addToast(t('common.saved'))
    } catch { /* the interceptor shows the error */ } finally { setSaving(false) }
  }
  return (
    <Card className="mb-4 flex flex-col gap-2" data-testid="push-choice">
      <h2 className="font-semibold">{t('notifications.push.title')}</h2>
      <label className="flex items-center justify-between gap-3">
        <span>{t('notifications.push.on')}</span>
        <input type="checkbox" role="switch" name="push_on" checked={q.data.on} disabled={saving} onChange={e => change(e.target.checked)} className="h-5 w-5 shrink-0 accent-[var(--color-primary)]" />
      </label>
      <p className="text-sm text-content-muted">{t('notifications.push.hint')}</p>
      {q.data.on && permission === 'default' && (
        <div className="flex flex-wrap items-center justify-between gap-2 border-s-4 border-primary ps-3 text-sm">
          <span>{t('notifications.push.ask')}</span><Button variant="secondary" onClick={askPermission}>{t('notifications.push.allow')}</Button>
        </div>
      )}
      {q.data.on && permission === 'denied' && <p className="border-s-4 border-primary ps-3 text-sm">{t('notifications.push.denied')}</p>}
    </Card>
  )
}
