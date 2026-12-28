import { useCallback, useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import { useInstitutionStore } from '../../store/institutionStore'
import { useUiStore } from '../../store/uiStore'
import { appPhone } from '../push/appPush'
import { problem } from '../r3/problem'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { askApp, inPresenceApp, tell, usePresenceInfo } from './appPresence'

const OWN = { teacher: '/teacher/my-attendance', accountant: '/accountant/my-attendance', institution_staff: '/staff/my-attendance' }
const CHECKS = ['router', 'notifications', 'unused_exempt', 'battery_exempt']
const MARK_ERRORS = ['not_school', 'permission', 'location_off', 'offline']
const works = (info) => info.permission === 'always' && info.location === true

export const useOwnDay = (enabled = true) => useQuery({ queryKey: ['presence/me'], enabled, queryFn: () => api.get('/presence/me').then(r => r.data.data) })

/** D383 (4) WIFI.2, the dashboard of a teacher, officer or staff member inside the app: "turn on location" while something is missing */
export function PhoneAttendanceNote() {
  const role = useAuthStore(s => s.role)
  const on = useInstitutionStore(s => s.modules?.includes('teacher_attendance'))
  return on && OWN[role] && inPresenceApp() ? <Note page={OWN[role]} /> : null
}

function Note({ page }) {
  const { t } = useTranslation()
  const info = usePresenceInfo()
  const me = useOwnDay()
  if (!me.data || me.data.mode === 'off' || me.data.by_hand || !info?.supported) return null
  return (
    <Card className="flex flex-wrap items-center justify-between gap-3" data-testid="phone-attendance-note">
      <span>{t(!info.enrolled ? 'presence.mine.not_started' : works(info) ? 'presence.mine.works' : 'presence.mine.off')}</span>
      {!info.enrolled ? <Link className="text-sm text-primary-fg underline" to={page}>{t('presence.mine.start')}</Link>
        : !works(info) && <Button onClick={() => tell({ type: 'ask' })}>{t('presence.mine.turn_on')}</Button>}
    </Card>
  )
}

/** the own attendance page: the first setup, the state of this phone, check in and check out, and "I give attendance by hand" */
export default function PhoneAttendance({ me }) {
  const { t } = useTranslation()
  const qc = useQueryClient()
  const inApp = inPresenceApp()
  const info = usePresenceInfo()
  const [phone, setPhone] = useState(null)      // approved | pending | refused | revoked | replaced | ask
  const [error, setError] = useState(null)
  const [busy, setBusy] = useState(null)
  const [checks, setChecks] = useState(null)
  const tried = useRef(false)
  const toast = useUiStore.getState().addToast

  const enroll = useCallback(async (agreed) => {
    const own = appPhone()
    if (!own) { setError(t('presence.mine.update_app')); return }
    setBusy('enroll'); setError(null)
    try {
      const d = (await api.post('/presence/phone', { device_uuid: own.device_uuid, app_version: own.app_version, agreed }, { background: !agreed })).data.data
      setPhone(d.status)
      if (d.key) await askApp({ type: 'enroll', key: d.key, url: window.location.origin + d.path, awayMinutes: d.away_minutes, salt: d.salt, routers: d.routers })
        .then(() => tell({ type: 'info' }))
      if (agreed) qc.invalidateQueries({ queryKey: ['presence/me'] })
    } catch (e) {
      if (e.response?.data?.error === 'presence_consent_needed') setPhone('ask')
      else setError(problem(e, t))
    } finally { setBusy(null) }
  }, [qc, t])

  // the person agreed earlier but this phone has no key: another person had signed in here, or the admin has just approved it
  const again = me.mode !== 'off' && info?.supported && !info.enrolled && me.phones.length > 0
  useEffect(() => {
    if (!again || tried.current) return
    tried.current = true
    enroll(false)
  }, [again, enroll])

  if (me.mode === 'off') return null
  const mark = async (event) => {
    setBusy(event)
    const r = await askApp({ type: 'mark', event }, 30000)
    setBusy(null)
    if (r.ok) toast(t('presence.mine.sent'))
    else toast(t(`presence.mark_errors.${MARK_ERRORS.includes(r.error) ? r.error : 'other'}`), 'error')
    qc.invalidateQueries({ queryKey: ['presence/me'] })
  }
  const test = async () => { setBusy('test'); setChecks(await askApp({ type: 'test' })); setBusy(null) }
  const byHand = async (on) => {
    setBusy('hand')
    try { await api.put('/presence/by-hand', { on }); toast(t('common.saved')); await qc.invalidateQueries({ queryKey: ['presence/me'] }) }
    catch { /* the interceptor shows the error */ } finally { setBusy(null) }
  }
  const shown = inApp && info?.supported
  if (!shown && !me.phones.length) return null
  const state = info?.enrolled ? null : phone ?? (me.phones.length ? null : 'ask')
  return (
    <Card className="flex flex-col gap-3" data-testid="phone-attendance">
      <h2 className="font-semibold">{t('presence.mine.title')}</h2>
      {me.mode === 'trial' && <p className="border-s-4 border-primary ps-3 text-sm">{t('presence.mine.trial')}</p>}
      {shown && <>
        {error && <p className="text-sm" role="alert">{error}</p>}
        {state === 'ask' && <>
          <p className="text-sm">{t('presence.mine.consent_1')}</p>
          <p className="text-sm">{t('presence.mine.consent_2')}</p>
          <div><Button write loading={busy === 'enroll'} onClick={() => enroll(true)}>{t('presence.mine.agree')}</Button></div>
        </>}
        {['pending', 'refused', 'revoked', 'replaced'].includes(state) && <p className="text-sm" role="status">{t(`presence.mine.phone_${state}`)}</p>}
        {info.enrolled && <>
          <div className="flex flex-wrap items-center gap-3">
            <span role="status">{t(works(info) ? 'presence.mine.works' : 'presence.mine.off')}</span>
            {!works(info) && <Button onClick={() => tell({ type: 'ask' })}>{t('presence.mine.turn_on')}</Button>}
          </div>
          {works(info) && info.wifi === false && <p className="text-sm text-content-muted">{t('presence.mine.wifi_off')}</p>}
          <div className="flex flex-wrap gap-2">
            <Button write loading={busy === 'in'} disabled={Boolean(busy)} onClick={() => mark('in')}>{t('presence.mine.in')}</Button>
            <Button write variant="secondary" loading={busy === 'out'} disabled={Boolean(busy)} onClick={() => mark('out')}>{t('presence.mine.out')}</Button>
            <Button variant="ghost" loading={busy === 'test'} disabled={Boolean(busy)} onClick={test}>{t('presence.mine.test')}</Button>
          </div>
          <p className="text-xs text-content-muted">{t('presence.mine.button_hint')}</p>
          {checks && (checks.error ? <p className="text-sm" role="alert">{t('presence.mark_errors.other')}</p>
            : <ul className="flex flex-col gap-1 text-sm" data-testid="phone-checks">{CHECKS.map(k => <li key={k} data-ok={Boolean(checks[k])}><span aria-hidden="true">{checks[k] ? '✓' : '✗'}</span> {t(`presence.checks.${k}.${checks[k] ? 'ok' : 'no'}`)}</li>)}</ul>)}
        </>}
      </>}
      <label className="flex items-start gap-2 text-sm" data-write="1">
        <input type="checkbox" name="by_hand" className="mt-1 h-4 w-4 accent-[var(--color-primary)]" checked={Boolean(me.by_hand)} disabled={busy === 'hand'} onChange={e => byHand(e.target.checked)} />
        <span>{t('presence.mine.by_hand')}<span className="block text-xs text-content-muted">{t('presence.mine.by_hand_hint')}</span></span>
      </label>
    </Card>
  )
}
