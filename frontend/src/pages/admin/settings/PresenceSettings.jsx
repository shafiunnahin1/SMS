import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import api from '../../../api/axios'
import { useUiStore } from '../../../store/uiStore'
import { useLocale } from '../../../ui/I18nProvider'
import { fmtDate, fmtTime } from '../../../i18n/format'
import { askApp, inPresenceApp } from '../../../features/presence/appPresence'
import { problem } from '../../../features/r3/problem'
import PageHeader from '../../../components/PageHeader'
import { useModules } from '../../../hooks/useModules'
import WeekdayBoxes, { WEEK, dayName } from '../../calendar/WeekdayBoxes'
import { timeSpan } from '../../calendar/timeSpan'
import Card from '../../../components/Card'
import Button from '../../../components/Button'
import Loader from '../../../components/Loader'
import StatusBadge from '../../../components/StatusBadge'
import Ltr from '../../../components/bidi/Ltr'
import { EmptyState, ErrorState } from '../../../components/StateViews'
import { Input, Select } from '../../../components/FormField'
import Tabs from '../../../ui/variants/Tabs'

// D383 (2)-(4), (13) WIFI.2 /admin/settings/presence, the admin's own page: the routers and the rules of attendance by the school's
// Wi-Fi, the phones, each day (also in the trial) and the list of things a person should look at. Nothing here writes an attendance.
const TABS = ['settings', 'phones', 'days', 'review']
const get = (path, params) => api.get(path, { params }).then(r => r.data.data)
const toast = (text, kind) => useUiStore.getState().addToast(text, kind)
const fieldErrors = (e) => Object.fromEntries(Object.entries(e.response?.data?.errors ?? {}).map(([k, m]) => [k.split('.')[0], m.join(' ')]))
const today = () => new Date().toLocaleDateString('en-CA', { timeZone: 'Asia/Dhaka' })

const useMoment = () => {
  const { locale } = useLocale()
  return (iso) => (iso ? `${fmtDate(iso, locale)}, ${fmtTime(iso, locale)}` : '—')
}

export default function PresenceSettings() {
  const { t } = useTranslation()
  const [tab, setTab] = useState('settings')
  return (
    <div className="flex flex-col gap-4" data-testid="presence-page">
      <PageHeader title={t('presence.title')} subtitle={t('presence.hint')}
        tabs={<Tabs items={TABS.map(k => ({ key: k, label: t(`presence.tabs.${k}`) }))} value={tab} onChange={setTab} label={t('presence.title')} />} />
      {tab === 'settings' && <Settings />}
      {tab === 'phones' && <Phones />}
      {tab === 'days' && <Days />}
      {tab === 'review' && <Review />}
    </div>
  )
}

function Loaded({ q, children }) {
  if (q.isPending) return <Loader type="skeleton" rows={4} />
  if (q.isError) return <ErrorState onRetry={q.refetch} />
  return children(q.data)
}

function Settings() {
  const q = useQuery({ queryKey: ['presence', 'settings'], queryFn: () => get('/presence/settings') })
  return (
    <div className="grid items-start gap-4 lg:grid-cols-2">
      <Loaded q={q}>{d => <Rules d={d} />}</Loaded>
      <Routers />
    </div>
  )
}

function Rules({ d }) {
  const { t } = useTranslation()
  const when = useMoment()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [f, setF] = useState({ mode: d.mode, teacher_start: d.teacher_start ?? '', staff_start: d.staff_start ?? '', late_minutes: String(d.late_minutes), away_minutes: String(d.away_minutes), weekly_holidays: d.weekly_holidays, browser: d.browser })
  const [errors, setErrors] = useState({})
  const [saving, setSaving] = useState(false)
  const put = (k) => (e) => setF(v => ({ ...v, [k]: e.target.value }))
  const calendar = useModules().has('academic_calendar')   // D386 (1): entered there; here only without that module
  const save = async (e) => {
    e.preventDefault(); setErrors({}); setSaving(true)
    try {
      const { weekly_holidays, teacher_start, staff_start, browser, ...rest } = f
      const r = await api.put('/presence/settings', { ...rest, ...(browser === d.browser ? {} : { browser }), ...(calendar ? {} : { weekly_holidays, teacher_start: teacher_start || null, staff_start: staff_start || null }), late_minutes: Number(f.late_minutes), away_minutes: Number(f.away_minutes) })
      qc.setQueryData(['presence', 'settings'], r.data.data); toast(t('common.saved'))
    } catch (err) { setErrors(fieldErrors(err)) } finally { setSaving(false) }
  }
  const start = (k) => <Input name={k} type="time" ltr label={t(`presence.${k}`)} value={f[k]} onChange={put(k)} error={errors[k]} hint={!f[k] ? (d.fallback_start ? t('presence.start_fallback', { time: d.fallback_start }) : t('presence.start_none')) : null} />
  return (
    <Card data-write="1">
      <form className="flex flex-col gap-3" onSubmit={save} data-testid="presence-form">
        <h2 className="font-semibold">{t('presence.rules')}</h2>
        <Select name="mode" label={t('presence.mode')} value={f.mode} onChange={put('mode')} error={errors.mode} options={['off', 'trial', 'on'].map(k => ({ value: k, label: t(`presence.modes.${k}`) }))} />
        <p className="text-sm text-content-muted">{t(`presence.mode_hints.${f.mode}`)}</p>
        {d.missing.length > 0 && <div className="border-s-4 border-primary ps-3 text-sm" data-testid="presence-missing"><p className="font-medium">{t('presence.missing_title')}</p>
          <ul className="list-disc ps-5">{d.missing.map(k => <li key={k}>{t(`presence.missing.${k}`)}</li>)}</ul></div>}
        {calendar ? <div className="text-sm" data-testid="presence-weekly"><p className="font-medium">{t('presence.weekly')}</p>
          <p>{d.weekly_holidays.length ? WEEK.filter(n => d.weekly_holidays.includes(n)).map(n => dayName(n, locale)).join(', ') : t('presence.weekly_none')}</p>
          {['teacher_start', 'staff_start'].map(k => <p key={k}><span className="font-medium">{t(`presence.${k}`)}:</span> {d.today?.[k] ? timeSpan(d.today[k], null, locale) : t('presence.start_none')}</p>)}
          {d.today?.name && <p>{t('presence.hours_now', { name: d.today.name })}</p>}
          <p><Link className="text-primary-fg underline" to="/admin/academic/calendar">{t('presence.weekly_link')}</Link></p></div>
          : <WeekdayBoxes legend={t('presence.weekly')} hint={t('presence.weekly_hint')} days={f.weekly_holidays} onChange={weekly_holidays => setF(v => ({ ...v, weekly_holidays }))} locale={locale} error={errors.weekly_holidays} />}
        <div className="grid gap-3 sm:grid-cols-2">
          {!calendar && <>{start('teacher_start')}{start('staff_start')}</>}
          <Input name="late_minutes" type="number" min={0} max={240} ltr required label={t('presence.late_minutes')} value={f.late_minutes} onChange={put('late_minutes')} error={errors.late_minutes} />
          <Input name="away_minutes" type="number" min={5} max={120} ltr required label={t('presence.away_minutes')} value={f.away_minutes} onChange={put('away_minutes')} error={errors.away_minutes} />
        </div>
        <div className="flex flex-col gap-1" data-testid="presence-browser">
          <label className="flex items-start gap-2 text-sm">
            <input type="checkbox" role="switch" name="browser" className="mt-1 h-4 w-4 accent-[var(--color-primary)]" checked={f.browser} onChange={e => setF(v => ({ ...v, browser: e.target.checked }))} />
            <span>{t('presence.browser')}<span className="block text-xs text-content-muted">{t('presence.browser_hint')}</span></span>
          </label>
          {d.browser && d.browser_check && <p className="text-xs" role="status">{t(d.browser_check.here ? 'presence.browser_here' : 'presence.browser_not_here')} {t('presence.browser_known')}: {when(d.browser_check.known_at)}</p>}
        </div>
        {(d.staff === 0 || d.staff_without_login > 0) && <p className="text-sm text-content-muted" data-testid="presence-staff">{d.staff === 0 ? t('presence.no_staff') : t('presence.no_login', { n: d.staff_without_login })} <Link className="text-primary-fg underline" to="/admin/hr/staff">{t('presence.staff_link')}</Link></p>}
        <div><Button type="submit" loading={saving}>{t('common.save')}</Button></div>
      </form>
    </Card>
  )
}

function Routers() {
  const { t } = useTranslation()
  const when = useMoment()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['presence', 'networks'], queryFn: () => get('/presence/networks') })
  const blank = { bssid: '', ssid: '', label: '' }
  const [f, setF] = useState(blank)
  const [errors, setErrors] = useState({})
  const [busy, setBusy] = useState(null)
  const put = (k) => (e) => setF(v => ({ ...v, [k]: e.target.value }))
  const refresh = () => qc.invalidateQueries({ queryKey: ['presence'] })
  const read = async () => {
    setBusy('read'); setErrors({})
    const r = await askApp({ type: 'router' })
    setBusy(null)
    if (r.bssid) setF(v => ({ ...v, bssid: r.bssid, ssid: r.ssid ?? '' }))
    else setErrors({ bssid: t('presence.router_not_read') })
  }
  const save = async (e) => {
    e.preventDefault(); setBusy('save'); setErrors({})
    try { await api.post('/presence/networks', { bssid: f.bssid.trim(), ssid: f.ssid || null, label: f.label || null }); setF(blank); refresh(); toast(t('common.saved')) }
    catch (err) { setErrors(fieldErrors(err)) } finally { setBusy(null) }
  }
  const revoke = (n) => useUiStore.getState().openConfirm({ title: t('presence.router_remove'), description: t('presence.router_remove_hint', { name: n.label || n.ssid || n.bssid }), confirmLabel: t('presence.router_remove'),
    onConfirm: async () => { try { await api.post(`/presence/networks/${n.id}/revoke`); refresh() } catch { /* the interceptor shows the error */ } } })
  return (
    <Card className="flex flex-col gap-3">
      <h2 className="font-semibold">{t('presence.routers')}</h2>
      <Loaded q={q}>{all => {
        const list = all.filter(n => !n.revoked_at)
        return !list.length ? <EmptyState title={t('presence.no_routers')} /> : (
          <ul className="flex flex-col divide-y divide-line" data-testid="router-list">{list.map(n => (
            <li key={n.id} className="flex flex-wrap items-center justify-between gap-2 py-2">
              <div className="min-w-0"><div className="font-medium" dir="auto">{n.label || n.ssid || t('presence.router')}</div>
                <div className="text-xs text-content-muted"><Ltr>{n.bssid}</Ltr>{n.label && n.ssid && <> · <span dir="auto">{n.ssid}</span></>} · {when(n.registered_at)}</div></div>
              <Button write variant="ghost" onClick={() => revoke(n)}>{t('presence.router_remove')}</Button>
            </li>))}</ul>)
      }}</Loaded>
      <form className="flex flex-col gap-3 border-t border-line pt-3" onSubmit={save} data-write="1" data-testid="router-form">
        <h3 className="text-sm font-semibold">{t('presence.router_new')}</h3>
        <p className="text-sm text-content-muted">{t(inPresenceApp() ? 'presence.router_app_hint' : 'presence.router_web_hint')}</p>
        {inPresenceApp() && <div><Button variant="secondary" loading={busy === 'read'} onClick={read}>{t('presence.router_read')}</Button></div>}
        <Input name="bssid" ltr required autoComplete="off" placeholder="aa:bb:cc:dd:ee:ff" label={t('presence.bssid')} value={f.bssid} onChange={put('bssid')} error={errors.bssid} />
        <div className="grid gap-3 sm:grid-cols-2">
          <Input name="label" maxLength={100} label={t('presence.label')} value={f.label} onChange={put('label')} error={errors.label} />
          <Input name="ssid" maxLength={64} label={t('presence.ssid')} value={f.ssid} onChange={put('ssid')} error={errors.ssid} />
        </div>
        <div><Button type="submit" loading={busy === 'save'}>{t('presence.router_save')}</Button></div>
      </form>
    </Card>
  )
}

function Phones() {
  const { t } = useTranslation()
  const when = useMoment()
  const qc = useQueryClient()
  const q = useQuery({ queryKey: ['presence', 'phones'], queryFn: () => get('/presence/phones') })
  const [busy, setBusy] = useState(null)
  const send = async (p, decision) => {
    setBusy(p.id)
    try { await api.post(`/presence/phones/${p.id}/decision`, { decision }); toast(t('common.saved')) }
    catch (e) { if (e.response?.status === 409) toast(problem(e, t), 'error') }
    finally { setBusy(null); qc.invalidateQueries({ queryKey: ['presence'] }) }
  }
  const decide = (p, decision) => (decision === 'refuse' ? send(p, decision) : useUiStore.getState().openConfirm({ title: t(`presence.phone.${decision}`), description: t(`presence.phone.${decision}_hint`, { name: p.name }), confirmLabel: t(`presence.phone.${decision}`), onConfirm: () => send(p, decision) }))
  return <Loaded q={q}>{list => !list.length ? <EmptyState title={t('presence.phone.none')} /> : (
    <Card><ul className="flex flex-col divide-y divide-line" data-testid="phone-list">{list.map(p => (
      <li key={p.id} className="flex flex-wrap items-center justify-between gap-3 py-3" data-status={p.status}>
        <div className="min-w-0"><div className="flex flex-wrap items-center gap-2"><span className="font-medium" dir="auto">{p.name}</span><span className="rounded-full bg-surface-muted px-2 py-0.5 text-xs">{t(`presence.phone.status.${p.status}`)}</span></div>
          <p className="text-xs text-content-muted">{t('presence.phone.seen')}: {when(p.last_seen_at)} · {p.browser ? t('presence.source_browser') : <>{t('presence.phone.app')} <Ltr>{p.app_version}</Ltr></>}</p>
          {p.status === 'approved' && !p.browser && <p className="text-xs text-content-muted">{t(`presence.phone_state.${p.location_on === false || (p.permission && p.permission !== 'always') ? 'off' : p.permission ? 'on' : 'unknown'}`)}</p>}</div>
        <div className="flex flex-wrap gap-2">
          {['pending', 'refused', 'replaced', 'revoked'].includes(p.status) && <Button write variant={p.status === 'pending' ? 'primary' : 'ghost'} loading={busy === p.id} onClick={() => decide(p, 'approve')}>{t('presence.phone.approve')}</Button>}
          {p.status === 'pending' && <Button write variant="secondary" disabled={busy === p.id} onClick={() => decide(p, 'refuse')}>{t('presence.phone.refuse')}</Button>}
          {p.status === 'approved' && <Button write variant="secondary" loading={busy === p.id} onClick={() => decide(p, 'revoke')}>{t('presence.phone.revoke')}</Button>}
        </div>
      </li>))}</ul></Card>)}</Loaded>
}

function Days() {
  const { t } = useTranslation()
  const [date, setDate] = useState(today())
  const q = useQuery({ queryKey: ['presence', 'days', date], enabled: Boolean(date), queryFn: () => get('/presence/days', { date }) })
  const span = (a, b) => <Ltr>{a ?? '—'} – {b ?? '—'}</Ltr>
  return (
    <div className="flex flex-col gap-4">
      <Input name="date" type="date" ltr required className="max-w-xs" label={t('presence.day.date')} value={date} max={today()} onChange={e => setDate(e.target.value)} />
      <Loaded q={q}>{d => <>
        {d.mode === 'trial' && <p className="border-s-4 border-primary ps-3 text-sm">{t('presence.day.trial')}</p>}
        {!d.working_day && <p className="border-s-4 border-primary ps-3 text-sm">{t('presence.day.holiday')}</p>}
        {!d.people.length ? <EmptyState title={t('presence.day.none')} /> : (
          <Card><ul className="flex flex-col divide-y divide-line" data-testid="day-list">{d.people.map(p => (
            <li key={p.user_id} className="grid gap-1 py-3 text-sm sm:grid-cols-3 sm:gap-3">
              <div><div className="font-medium" dir="auto">{p.name}</div>
                <div className="text-xs text-content-muted">{t(`presence.types.${p.type}`)} · {p.by_hand ? t('presence.day.by_hand_person') : t(`presence.phone_state.${p.phone}`)}</div></div>
              <div><span className="text-content-muted">{t('presence.day.router')}: </span>{span(p.check_in, p.check_out)}
                {p.source === 'browser' && <span className="text-xs text-content-muted"> · {t('presence.source_browser')}</span>}{p.late && <> <StatusBadge status="late" /></>}{p.undecided && <div className="text-xs text-content-muted">{t('presence.day.undecided')}</div>}</div>
              <div><span className="text-content-muted">{t('presence.day.saved')}: </span>{p.row ? <><StatusBadge status={p.row.status} /> {span(p.row.check_in, p.row.check_out)}{p.row.by_hand && <span className="text-xs text-content-muted"> · {t('presence.day.by_hand')}</span>}</> : t('presence.day.no_row')}</div>
            </li>))}</ul></Card>)}
      </>}</Loaded>
      {date && <Gaps date={date} />}
    </div>
  )
}

function Gaps({ date }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const qc = useQueryClient()
  const [page, setPage] = useState({ date, n: 1 })
  const n = page.date === date ? page.n : 1
  const q = useQuery({ queryKey: ['presence', 'gaps', date, n], queryFn: () => api.get('/presence/gaps', { params: { date, page: n } }).then(r => r.data) })
  const [busy, setBusy] = useState(null)
  const decide = async (g, decision) => {
    setBusy(g.id)
    try { await api.post(`/presence/gaps/${g.id}/decision`, { decision }); toast(t('common.saved')) }
    catch (e) { if (e.response?.status === 409) toast(problem(e, t), 'error') }
    finally { setBusy(null); qc.invalidateQueries({ queryKey: ['presence', 'gaps'] }) }
  }
  return (
    <Card className="flex flex-col gap-2">
      <h2 className="font-semibold">{t('presence.gap.title')}</h2>
      <p className="text-sm text-content-muted">{t('presence.gap.hint')}</p>
      <Loaded q={q}>{({ data, meta }) => !data.length ? <p className="text-sm">{t('presence.gap.none')}</p> : <>
        <ul className="flex flex-col divide-y divide-line" data-testid="gap-list">{data.map(g => (
          <li key={g.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
            <div><span className="font-medium" dir="auto">{g.name}</span> · <Ltr>{fmtTime(g.out_at, locale)} – {g.in_at ? fmtTime(g.in_at, locale) : '—'}</Ltr> · {t(`presence.gap.kinds.${g.kind}`)}
              <div className="text-xs text-content-muted">{t(`presence.gap.status.${g.status}`)}{g.reason && <> · <span dir="auto">{g.reason}</span></>}</div></div>
            <div className="flex gap-2">
              {g.status !== 'approved' && <Button write variant="secondary" disabled={busy === g.id} onClick={() => decide(g, 'approve')}>{t('presence.gap.approve')}</Button>}
              {g.status !== 'rejected' && <Button write variant="ghost" disabled={busy === g.id} onClick={() => decide(g, 'reject')}>{t('presence.gap.reject')}</Button>}
            </div>
          </li>))}</ul>
        {meta.last_page > 1 && <div className="flex items-center justify-center gap-3 text-sm"><Button variant="secondary" disabled={n <= 1} onClick={() => setPage({ date, n: n - 1 })}>{t('common.previous')}</Button><Ltr>{n}/{meta.last_page}</Ltr><Button variant="secondary" disabled={n >= meta.last_page} onClick={() => setPage({ date, n: n + 1 })}>{t('common.next')}</Button></div>}
      </>}</Loaded>
    </Card>
  )
}

function Review() {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const when = useMoment()
  const q = useQuery({ queryKey: ['presence', 'review'], queryFn: () => get('/presence/review') })
  const event = (e) => <><span className="font-medium" dir="auto">{e.name}</span> · {t(`presence.event.${e.event}`)}<div className="text-xs text-content-muted">{t('presence.review.phone_time')}: {when(e.phone_time)} · {t('presence.review.received')}: {when(e.received_at)}</div></>
  const line = {
    silent: { key: s => s.phone_id, show: s => <><span className="font-medium" dir="auto">{s.name}</span><div className="text-xs text-content-muted">{t('presence.review.silent_day', { date: fmtDate(s.date, locale) })} · {t('presence.phone.seen')}: {when(s.last_seen_at)}</div></> },
    clock: { key: e => e.event_id, show: event }, payroll: { key: e => e.event_id, show: event },
    together: { key: p => p.user_ids.join('-'), show: p => <><span className="font-medium" dir="auto">{p.names.join(', ')}</span><div className="text-xs text-content-muted">{t('presence.review.days', { n: p.days })}</div></> },
  }
  return <Loaded q={q}>{d => (
    <div className="grid items-start gap-4 lg:grid-cols-2">{Object.entries(line).map(([k, { key, show }]) => (
      <Card key={k} className="flex flex-col gap-2" data-testid={`review-${k}`}>
        <h2 className="font-semibold">{t(`presence.review.${k}`)}</h2>
        <p className="text-sm text-content-muted">{t(`presence.review.${k}_hint`)}</p>
        {!d[k].length ? <p className="text-sm">{t('presence.review.none')}</p> : <ul className="flex flex-col divide-y divide-line text-sm">{d[k].map(x => <li key={key(x)} className="py-2">{show(x)}</li>)}</ul>}
      </Card>))}
      <p className="text-sm text-content-muted lg:col-span-2">{t('presence.review.fix')} <Link className="text-primary-fg underline" to="/admin/hr/attendance">{t('presence.review.fix_link')}</Link></p>
    </div>)}</Loaded>
}
