import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router-dom'
import { useQuery } from '@tanstack/react-query'
import api from '../../api/axios'
import { useAuthStore } from '../../store/authStore'
import { usePageEdit } from '../../features/admin-panel/usePageRole'
import { useTerms } from '../../hooks/useTerms'
import { useTeacherFeatures } from '../../hooks/useTeacherFeatures'
import { useLocale } from '../../ui/I18nProvider'
import { fmtDate, fmtMoney, fmtNumber } from '../../i18n/format'
import PageHeader from '../../components/PageHeader'
import Card from '../../components/Card'
import Button from '../../components/Button'
import { useUiStore } from '../../store/uiStore'
import Loader from '../../components/Loader'
import StatusBadge from '../../components/StatusBadge'
import { EmptyState, ErrorState } from '../../components/StateViews'
import Ltr from '../../components/bidi/Ltr'
import StatCard from '../../ui/variants/StatCard'
import { PhoneAttendanceNote } from '../../features/presence/PhoneAttendance'   // D383 WIFI.2
import HijriToday from '../../features/hijri/HijriToday'   // D214 MAD.2
import UpcomingSiblings from '../../features/students/UpcomingSiblings'   // D318 UPC.1
import { batchName } from '../../lib/batchLabel'

// Step 4.7: one dashboard per role (docs/modules/panels-and-features.md "6 Panels"), fed by GET /{role}/dashboard
// (Super Admin: GET /super/dashboard on the central host). Numbers only come from the server.
const SOURCE = { admin: '/admin/dashboard', accountant: '/accountant/dashboard', teacher: '/teacher/dashboard', parent: '/parent/dashboard', super_admin: '/super/dashboard' }
const VIEWS = { admin: AdminView, accountant: AccountantView, teacher: TeacherView, parent: ParentView, super_admin: SuperView }

export default function Dashboard() {
  const { t } = useTranslation()
  const user = useAuthStore(s => s.user)
  const role = useAuthStore(s => s.role)
  const View = VIEWS[role]
  const data = useQuery({ queryKey: ['dashboard', role], enabled: Boolean(SOURCE[role]), queryFn: () => api.get(SOURCE[role]).then(r => r.data.data) })
  return (
    <div className="flex flex-col gap-4" data-testid="dashboard">
      <PageHeader title={t('dashboard.title')} />
      <HijriToday />
      <p className="text-sm text-content-muted" dir="auto">{t('dashboard.hello', { name: user?.name })}</p>
      <PhoneAttendanceNote />
      {!View ? null : data.isPending ? <Loader type="cards" count={4} /> : data.isError ? <ErrorState onRetry={data.refetch} /> : <View d={data.data} />}
      <UpcomingSiblings />
    </div>
  )
}

const GROUPS = ['science', 'humanities', 'business']   // D253: programs.group_name

const Grid = ({ children }) => <div className="grid gap-3 grid-cols-2 lg:grid-cols-4">{children}</div>

function AdminView({ d }) {
  const { t } = useTranslation()
  const term = useTerms()
  const { locale } = useLocale()
  const n = (v) => fmtNumber(v, locale)
  const a = d.attendance_today
  return (
    <>
      <Grid>
        <StatCard label={t('dashboard.students')} value={n(d.students)} />
        <StatCard label={t('dashboard.teachers')} value={n(d.teachers)} />
        <StatCard label={term('programs')} value={n(d.programs)} />
        <StatCard label={term('batches')} value={n(d.batches)} hint={t('dashboard.sections_hint', { program: term('program') })} />
        {d.groups && GROUPS.map(g => <StatCard key={g} label={t('dashboard.group', { name: t(`dashboard.groups.${g}`) })} value={n(d.groups[g])} hint={t('dashboard.group_hint')} />)}
        {d.branches !== null && d.branches !== undefined && <StatCard label={t('dashboard.branches')} value={n(d.branches)} hint={t('dashboard.branches_hint')} />}
        <StatCard label={t('dashboard.sms_balance')} value={fmtMoney(d.sms_balance, locale)} />
      </Grid>
      <div className="grid gap-4 md:grid-cols-2">
        <Card>
          <h2 className="font-semibold mb-2">{t('dashboard.attendance_today')}</h2>
          <p className="text-sm">{t('attendance.status.present')}: <Ltr>{n(a.present)}</Ltr> · {t('attendance.status.absent')}: <Ltr>{n(a.absent)}</Ltr> · {t('attendance.status.leave')}: <Ltr>{n(a.leave)}</Ltr></p>
          <p className="text-sm text-content-muted mt-1">{t('dashboard.batches_taken', { unit: term('batches') })}: <Ltr>{n(a.batches_taken)}/{n(a.batches_total)}</Ltr></p>
          <Link to="/admin/attendance" className="text-sm text-primary-fg underline mt-2 inline-block">{t('attendance.title')}</Link>
        </Card>
        <Collection c={d.collection} link="/admin/fees/dues" />
      </div>
      <Card className="flex items-center justify-between gap-2">
        <span>{t('dashboard.exams_open')}: <Ltr>{n(d.exams_open)}</Ltr></span>
        <Link to="/admin/exams" className="text-sm text-primary-fg underline">{t('exams.title')}</Link>
      </Card>
      {d.leads && (   /* D204 GAP.2: the admission card - counts only */
        <Card className="flex flex-col gap-2" data-testid="dashboard-leads">
          <h2 className="font-semibold">{t('dashboard.leads_title')}</h2>
          <Link to={`/admin/leads?follow_up_date=${d.leads.today ?? ''}`} className="flex justify-between gap-2 text-sm underline"><span>{t('dashboard.leads_follow_up')}</span><Ltr>{n(d.leads.follow_up_today)}</Ltr></Link>
          <Link to={`/admin/leads?source=website&created_from=${d.leads.since}`} className="flex justify-between gap-2 text-sm underline"><span>{t('dashboard.leads_website')}</span><Ltr>{n(d.leads.website_7_days)}</Ltr></Link>
        </Card>
      )}
    </>
  )
}

function Collection({ c, link }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  return (
    <Card data-testid="dashboard-collection">
      <h2 className="font-semibold mb-2">{t('dashboard.collection')}</h2>
      <p className="text-sm">{t('dashboard.today')}: <strong><Ltr>{fmtMoney(c.today, locale)}</Ltr></strong> · {t('dashboard.receipts_today', { count: c.receipts_today })}</p>
      <p className="text-sm text-content-muted mt-1">{t('dashboard.this_month')}: <Ltr>{fmtMoney(c.month, locale)}</Ltr></p>
      <Link to={link} className="text-sm text-primary-fg underline mt-2 inline-block">{t('fees.ledger_title')}</Link>
    </Card>
  )
}

function AccountantView({ d }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  return (
    <>
      <Collection c={d.collection} link="/accountant/fees/dues" />
      <Card>
        <div className="flex items-center justify-between gap-2 mb-2">
          <h2 className="font-semibold">{t('dashboard.recent_receipts')}</h2>
          <Link to="/accountant/fees/collect" className="text-sm text-primary-fg underline">{t('fees.collect_title')}</Link>
        </div>
        {!d.recent_receipts.length ? <EmptyState /> : (
          <ul className="flex flex-col divide-y divide-line">
            {d.recent_receipts.map(r => (
              <li key={r.receipt_no} className="flex items-center justify-between h-row gap-2 text-sm">
                <span><Ltr>{r.receipt_no}</Ltr> · <span dir="auto">{r.student}</span></span><Ltr>{fmtMoney(r.total, locale)}</Ltr>
              </li>
            ))}
          </ul>
        )}
      </Card>
    </>
  )
}

function TeacherView({ d }) {
  const { t } = useTranslation()
  const term = useTerms()
  const { on } = useTeacherFeatures()   // D205 PERM.2: no link into a switched-off feature
  // D353 (2)(3): attendance and marks are done on their admin pages - a link only for a teacher who has that page to edit (without it
  // the link led back here), and straight to the class list / the mark sheet
  const attendance = usePageEdit('attendance')
  const marks = usePageEdit('exams')
  return (
    <div className="grid gap-4 md:grid-cols-2">
      <Card>
        <h2 className="font-semibold mb-2">{t('dashboard.my_batches', { unit: term('batches') })}</h2>
        {!d.batches.length ? <EmptyState /> : (
          <ul className="flex flex-col divide-y divide-line" data-testid="teacher-batches">
            {d.batches.map(b => (
              <li key={b.id} className="flex items-center justify-between h-row gap-2 text-sm">
                <span dir="auto">{b.program ? `${b.program} — ` : ''}{batchName(b)}</span>
                {b.attendance_taken ? <StatusBadge status="completed" /> : !attendance || !on('attendance') ? null : <Link to="/admin/attendance" className="text-primary-fg underline">{t('attendance.take')}</Link>}
              </li>
            ))}
          </ul>
        )}
      </Card>
      <Card>
        <h2 className="font-semibold mb-2">{t('dashboard.marks_pending')}</h2>
        {!d.marks_pending.length ? <EmptyState /> : (
          <ul className="flex flex-col divide-y divide-line">
            {d.marks_pending.map(p => (
              <li key={`${p.exam_id}-${p.subject_id}`} className="h-row flex items-center text-sm">
                {marks && on('marks') ? <Link to={`/admin/exams/${p.exam_id}/entry/${p.subject_id}`} className="text-primary-fg underline" dir="auto">{p.exam} — {p.subject}</Link> : <span dir="auto">{p.exam} — {p.subject}</span>}
              </li>
            ))}
          </ul>
        )}
      </Card>
    </div>
  )
}

function ParentView({ d }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  if (!d.length) return <EmptyState />
  return d.map(c => (
    <Card key={c.id} className="flex flex-col gap-2" data-testid="parent-child">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h2 className="font-semibold" dir="auto">{c.name}{c.batch ? ` · ${c.batch}` : ''}</h2>
        <ExportChild child={c} />
      </div>
      <div className="grid gap-3 grid-cols-1 sm:grid-cols-3">
        <Link to="/parent/attendance" className="rounded-token [border:1px_solid_var(--line)] p-density hover:bg-primary-soft">
          <p className="text-sm text-content-muted">{t('attendance.parent.rate')}</p>
          <p className="text-lg font-semibold"><Ltr>{c.attendance.percentage == null ? '—' : `${fmtNumber(c.attendance.percentage, locale)}%`}</Ltr></p>
          <p className="text-xs text-content-muted">{t('attendance.status.absent')}: <Ltr>{fmtNumber(c.attendance.absent, locale)}</Ltr></p>
        </Link>
        <Link to="/parent/fees" className="rounded-token [border:1px_solid_var(--line)] p-density hover:bg-primary-soft">
          <p className="text-sm text-content-muted">{t('fees.dues')}</p>
          <p className="text-lg font-semibold"><Ltr>{fmtMoney(c.dues.total, locale)}</Ltr></p>
        </Link>
        <Link to="/parent/results" className="rounded-token [border:1px_solid_var(--line)] p-density hover:bg-primary-soft">
          <p className="text-sm text-content-muted">{t('dashboard.latest_result')}</p>
          <p className="text-lg font-semibold" dir="auto">{c.latest_result
            ? <>{c.latest_result.gpa != null ? <>GPA <Ltr>{Number(c.latest_result.gpa).toFixed(2)}</Ltr></> : <Ltr>{fmtNumber(c.latest_result.percentage, locale)}%</Ltr>}</>
            : '—'}</p>
          {c.latest_result && <p className="text-xs text-content-muted" dir="auto">{c.latest_result.exam}</p>}
        </Link>
      </div>
    </Card>
  ))
}

function SuperView({ d }) {
  const { t } = useTranslation()
  const { locale } = useLocale()
  const n = (v) => fmtNumber(v, locale)
  const s = d.institutions.by_status
  return (
    <>
      <Grid>
        <StatCard label={t('dashboard.institutions')} value={n(d.institutions.total)} />
        <StatCard label={t('status.active')} value={n(s.active)} />
        <StatCard label={t('dashboard.trial')} value={n(s.trial)} />
        <StatCard label={t('dashboard.signups_30')} value={n(d.signups_30_days)} />
      </Grid>
      <div className="grid gap-4 md:grid-cols-2">
        <Card>
          <h2 className="font-semibold mb-2">{t('dashboard.by_type')}</h2>
          <ul className="flex flex-col divide-y divide-line">
            {Object.entries(d.by_type).map(([type, count]) => (
              <li key={type} className="flex justify-between h-row text-sm"><span>{t(`dashboard.types.${type}`)}</span><Ltr>{n(count)}</Ltr></li>
            ))}
          </ul>
        </Card>
        <Card>
          <h2 className="font-semibold mb-2">{t('dashboard.expiring')}</h2>
          {!d.expiring_7_days.length ? <EmptyState /> : (
            <ul className="flex flex-col divide-y divide-line">
              {d.expiring_7_days.map(i => (
                <li key={i.id} className="flex justify-between h-row text-sm"><span dir="auto">{i.name}</span><span>{fmtDate(i.expires_at, locale)}</span></li>
              ))}
            </ul>
          )}
        </Card>
      </div>
    </>
  )
}

// Step 8.1 (privacy-and-consent.md 5.2): a parent downloads everything kept about their own child, as JSON
function ExportChild({ child }) {
  const { t } = useTranslation()
  const [busy, setBusy] = useState(false)
  const go = async () => {
    setBusy(true)
    try {
      const { data } = await api.get(`/parent/children/${child.id}/export`)
      const url = URL.createObjectURL(new Blob([JSON.stringify(data.data, null, 2)], { type: 'application/json' }))
      const a = document.createElement('a')
      a.href = url; a.download = `${data.data.student.student_id || child.id}.json`; a.click()
      URL.revokeObjectURL(url)
    } catch { useUiStore.getState().addToast(t('privacy.failed'), 'error') } finally { setBusy(false) }
  }
  return <Button variant="ghost" onClick={go} loading={busy} data-action="export-child">{t('privacy.export')}</Button>
}
