import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useUiStore } from '../../store/uiStore'
import { problem } from '../r3/problem'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { inPresenceApp } from './appPresence'

// D383 (5) WIFI.3, own attendance in a browser (an iPhone): only by these buttons, on the school's Wi-Fi. The server knows the browser by
// a cookie that no script can read, and compares the internet address; nothing is measured here.
export default function BrowserAttendance({ me }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const [busy, setBusy] = useState(null)
  const [error, setError] = useState(null)
  if (!me.browser || inPresenceApp() || window.IPSLivePush) return null   // the app has its own way
  const send = async (key, path, body, done) => {
    setBusy(key); setError(null)
    try {
      await api.post(path, body)
      if (done) useUiStore.getState().addToast(t(done))
    } catch (e) { setError(problem(e, t)) } finally { await qc.invalidateQueries({ queryKey: ['presence/me'] }); setBusy(null) }
  }
  const { status } = me.browser
  return (
    <Card className="flex flex-col gap-3" data-testid="browser-attendance">
      <h2 className="font-semibold">{t('presence.web.title')}</h2>
      {me.mode === 'trial' && <p className="border-s-4 border-primary ps-3 text-sm">{t('presence.mine.trial')}</p>}
      {!status && <>
        <p className="text-sm">{t('presence.web.consent')}</p>
        <p className="text-sm text-content-muted">{t('presence.web.one')}</p>
        <div><Button write loading={busy === 'enroll'} onClick={() => send('enroll', '/presence/browser', { agreed: true })}>{t('presence.mine.agree')}</Button></div>
      </>}
      {status && status !== 'approved' && <p className="text-sm" role="status">{t(`presence.web.${status}`)}</p>}
      {status === 'approved' && <>
        <div className="flex flex-wrap gap-2">
          <Button write loading={busy === 'in'} disabled={Boolean(busy)} onClick={() => send('in', '/presence/browser/mark', { event: 'in' }, 'presence.mine.sent')}>{t('presence.mine.in')}</Button>
          <Button write variant="secondary" loading={busy === 'out'} disabled={Boolean(busy)} onClick={() => send('out', '/presence/browser/mark', { event: 'out' }, 'presence.mine.sent')}>{t('presence.mine.out')}</Button>
        </div>
        <p className="text-xs text-content-muted">{t('presence.web.hint')}</p>
      </>}
      {error && <p className="text-sm" role="alert">{error}</p>}
    </Card>
  )
}
