import fs from 'node:fs'
import path from 'node:path'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react'
import { MemoryRouter, Outlet, Route, Routes, useLocation } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import ProtectedRoute from '../router/ProtectedRoute'
import NotificationBell from '../components/NotificationBell'
import Notifications from '../pages/notifications/Notifications'
import Login from '../pages/auth/Login'
import OpenNotification from '../pages/notifications/OpenNotification'
import { CENTRAL_PAGES, PAGES, targetOf } from '../features/notifications/target'
import { MENU, buildNav } from '../nav/menu'
import { mergedNav } from '../features/admin-panel/adminPanel'

vi.mock('../api/axios', () => ({ default: { get: vi.fn(), patch: vi.fn() }, bindAuthStore: () => {} }))

const modules = [...new Set(Object.values(MENU).flat().flatMap(i => [i, ...(i.children ?? [])]).map(i => i.module).filter(Boolean))]
const opts = { modules, release: 'R7', roles: ['teacher', 'accountant', 'parent', 'student'], institutionType: 'school' }
const navOf = (role, pages = [], o = opts) => {
  const own = buildNav(role, o)
  if (role === 'admin' || role === 'student' || role === 'parent') return own
  return mergedNav(role === 'institution_staff' ? own.filter(i => i.key === 'profile') : own, buildNav('admin', o), pages, role)
}
const go = (type, role, pages, data = {}) => targetOf({ type, data }, role, navOf(role, pages))

describe('the page a message opens (D365 BELL.2)', () => {
  it('follows the menu of each role', () => {
    expect([go('attendance_absent', 'parent'), go('fee_paid', 'parent'), go('result_published', 'parent'), go('result_published', 'student'), go('homework_new', 'student'), go('holiday_new', 'student')])
      .toEqual(['/parent/attendance', '/parent/fees', '/parent/results', '/student/results', '/student/homework', '/student/calendar'])
    expect(['teacher', 'student', 'parent', 'accountant', 'admin'].map(r => go('notice_new', r))).toEqual(['/notices', '/notices', '/notices', '/notices', '/admin/notices'])
    expect(go('holiday_new', 'admin')).toBe('/admin/academic/calendar')
    expect([go('salary_revision', 'teacher'), go('teacher_payout_paid', 'teacher'), go('leave_substitution', 'teacher')]).toEqual(['/teacher/salary', '/teacher/payouts', '/teacher/substitutions'])
  })

  it('a leave request opens the approvers\' page, a decision one\'s own leave; ticks count', () => {
    const asked = { status: 'requested' }, decided = { status: 'approved' }
    expect(go('staff_leave', 'admin', [], asked)).toBe('/admin/hr/leave')
    expect(go('staff_leave', 'teacher', ['leave'], asked)).toBe('/admin/hr/leave')
    expect(go('staff_leave', 'teacher', ['leave'], decided)).toBe('/teacher/leave')
    expect(go('staff_leave', 'teacher', [], decided)).toBe('/teacher/leave')
    expect(go('staff_leave', 'institution_staff', ['leave'], asked)).toBe('/admin/hr/leave')
    expect(go('staff_leave', 'institution_staff', [], decided)).toBeNull()
    expect(go('notice_new', 'teacher', ['notices'])).toBe('/notices')
    expect([go('student_leave', 'parent'), go('student_leave', 'teacher'), go('student_leave', 'teacher', ['student-leave'])]).toEqual(['/parent/leave', null, '/admin/leave/students'])
    expect([go('salary_revision', 'teacher', ['hr-payroll']), go('exam_marks', 'teacher', ['exams']), go('exam_marks', 'teacher')]).toEqual(['/teacher/salary', '/admin/exams', null])
  })

  it('the messages of PUSH.3 part 2', () => {
    expect(['student', 'parent'].map(r => go('exam_routine', r))).toEqual(['/student/calendar', '/parent/calendar'])
    expect([go('routine_changed', 'teacher'), go('routine_changed', 'teacher', ['routine']), go('homework_submitted', 'teacher', ['homework'])]).toEqual([null, '/admin/academic/routine', '/admin/homework'])   // D353: one page, and only with a tick
    expect([go('fee_waiver', 'admin'), go('attendance_missing', 'admin'), go('sms_low', 'admin'), go('event_notice', 'admin')]).toEqual(['/admin/fees/waivers', '/admin/attendance', '/admin/wallet', '/admin/academic/calendar'])
    expect([go('payroll_waiting', 'admin', [], { of: 'payroll' }), go('payroll_waiting', 'admin', [], { of: 'payouts' })]).toEqual(['/admin/hr/payroll', '/admin/teacher-payouts'])
    expect([go('transport_seat', 'student'), go('hostel_seat', 'student'), go('receipt_cancelled', 'parent'), go('salary_advance', 'teacher', ['hr-payroll'])]).toEqual(['/student/transport', '/student/hostel', '/parent/fees', '/teacher/salary'])
    expect([go('birthday', 'student'), go('section_changed', 'parent'), go('duty_new', 'teacher')]).toEqual([null, null, null])
  })

  it('the messages of PUSH.3 part 3', () => {
    expect([go('result_corrected', 'student'), go('online_exam_retimed', 'parent'), go('online_exam_graded', 'student'), go('hostel_bill', 'parent')]).toEqual(['/student/results', '/parent/quiz', '/student/quiz', '/parent/fees'])
    expect([go('exam_tomorrow', 'student'), go('event_tomorrow', 'admin'), go('book_due', 'parent'), go('notice_reminder', 'accountant')]).toEqual(['/student/calendar', '/admin/academic/calendar', '/parent/library', '/notices'])
    expect(['refund', 'scholarship', 'testimonial', 'training'].map(of => go('request_waiting', 'admin', [], { of }))).toEqual(['/admin/fees/refunds', '/admin/scholarships', '/admin/settings/website', '/admin/hr/training'])
    expect(['payment_review', 'stock_low', 'admin_new', 'import_finished'].map(k => go(k, 'admin'))).toEqual(['/admin/payments', '/admin/inventory', '/admin/handover', '/admin/settings/imports'])
    expect(targetOf({ type: 'domain_state' }, 'admin', [{ key: 'domain', path: '/admin/settings/domain' }])).toBe('/admin/settings/domain')   // in the menu only with the own-domain feature
    expect([go('seat_plan', 'student'), go('certificate_issued', 'student'), go('promotion', 'parent'), go('access_changed', 'teacher'), go('account_security', 'teacher'), go('request_waiting', 'admin')]).toEqual([null, null, null, null, null, null])
  })

  it('the messages of PUSH.3 part 4', () => {
    expect([go('attendance_present', 'parent'), go('attendance_late', 'parent'), go('hifz_entry', 'parent')]).toEqual(['/parent/attendance', '/parent/attendance', '/parent/hifz'])
    expect([go('cashbook_closed', 'admin'), go('cashbook_reopened', 'accountant', ['cashbook']), go('voucher_reversed', 'admin'), go('voucher_reversed', 'accountant')]).toEqual(['/admin/fees/cashbook', '/admin/fees/cashbook', '/admin/accounting/vouchers', null])
    expect([go('finance_daily', 'admin', [], { expenses: 2, vouchers: 1 }), go('finance_daily', 'admin', [], { expenses: 0, vouchers: 1 }), go('finance_daily', 'accountant', ['expenses'], { expenses: 0, vouchers: 1 })]).toEqual(['/admin/expenses', '/admin/accounting/vouchers', '/admin/expenses'])
    // each page the server names (LedgerAnnouncer::SETTING_PAGES); two have no page of their own
    const pages = ['admission', 'ai', 'madrasa', 'hostel', 'general', 'library', 'memo', 'payments', 'parent-portal', 'student-portal', 'risk', 'sms-sender', 'subscription', 'syllabus', 'appearance', 'website', 'categories', 'leave', 'fee-reminders']
    expect(pages.filter(page => !go('settings_changed', 'admin', [], { page })?.startsWith('/admin/'))).toEqual([])
    expect([go('settings_changed', 'admin', [], { page: 'teacher-features' }), go('settings_changed', 'admin', [], { page: 'accounting' }), go('settings_changed', 'admin')]).toEqual([null, null, null])
  })

  it('BELL.3: the messages of the central host', () => {
    expect(['question', 'concept', 'resource'].map(of => go('qb_reviewed', 'content_writer', [], { of }))).toEqual(['/writer/questions', '/writer/concepts', '/writer/resources'])
    expect(['question', 'concept', 'resource'].map(of => go('qb_waiting', 'content_moderator', [], { of }))).toEqual(['/writer/questions', '/writer/concepts', '/writer/resources'])
    expect([go('qb_withdrawal', 'content_writer'), go('qb_rates', 'content_writer'), go('qb_account', 'content_writer')]).toEqual(['/writer/earnings', '/writer/earnings', null])
    expect(['qb_withdrawal_new', 'institution_new', 'admin_changed', 'wallet_request', 'support_new', 'support_urgent', 'payment_review'].map(k => go(k, 'super_admin')))
      .toEqual(['/super-admin/qb/withdrawals', '/super-admin/institutions', '/super-admin/institutions', '/super-admin/wallet-recharges', '/super-admin/support', '/super-admin/support', '/super-admin/online-payments'])
  })

  it('no page: an unknown type, a module that is off, a staff member\'s notice', () => {
    expect(go('something_new', 'admin')).toBeNull()
    expect(go('notice_new', 'institution_staff')).toBeNull()
    expect(targetOf({ type: 'homework_new' }, 'student', navOf('student', [], { ...opts, modules: modules.filter(m => m !== 'homework') }))).toBeNull()
    expect(targetOf(null, 'admin', navOf('admin'))).toBeNull()
  })

  it('every message type the server sends to an institution is known here', () => {
    const files = (d) => fs.readdirSync(d, { withFileTypes: true }).flatMap(e => (e.isDirectory() ? files(path.join(d, e.name)) : e.name.endsWith('.php') ? [path.join(d, e.name)] : []))
    const code = files(path.resolve(process.cwd(), '../api/app')).map(f => fs.readFileSync(f, 'utf8')).join('\n')
    const sent = new Set([...code.matchAll(/'([a-z]+(?:_[a-z]+)+)', ?\[(?:'[a-z_]+' => [^\]]*)?\]/g)].map(m => m[1]).filter(k => code.includes(`GeneralNotification`) && new RegExp(`(GeneralNotification|notify|notice|tell|later|announce)\\([^;]*'${k}'`, 's').test(code)))
    const elsewhere = ['roll_published', 'qb_account']   // the list of rolls and a writer's own account have no page of their own
    expect(sent.size).toBeGreaterThan(15)
    expect([...sent].filter(k => !(k in PAGES) && !(k in CENTRAL_PAGES) && !elsewhere.includes(k))).toEqual([])
  })
})

const row = (id, over = {}) => ({ id, read_at: null, created_at: '2026-12-25T10:00:00Z', data: { title: `T-${id}`, body: `B-${id}`, type: 'notice_new', data: {} }, ...over })
const Where = () => <p data-testid="at">{useLocation().pathname}</p>
const show = (at, nav = navOf('parent')) => render(
  <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}><MemoryRouter initialEntries={['/start', at]} initialIndex={1}>
    <NotificationBell /><Where />
    <Routes>
      <Route path="/notifications" element={<ProtectedRoute role={['parent']}><Outlet context={{ nav }} /></ProtectedRoute>}>
        <Route index element={<Notifications />} /><Route path="open/:id" element={<OpenNotification />} />
      </Route>
      <Route path="/login" element={<Login />} /><Route path="*" element={null} />
    </Routes>
  </MemoryRouter></QueryClientProvider>)
const at = (p) => waitFor(() => expect(screen.getByTestId('at')).toHaveTextContent(new RegExp(`^${p}$`)))

describe('the bell and its pages', () => {
  beforeEach(() => {
    i18n.changeLanguage('en'); api.get.mockReset(); api.patch.mockReset()
    useInstitutionStore.setState({ isCentral: false })
    useAuthStore.setState({ user: { id: 1, name: 'P', role: 'parent' }, role: 'parent', isAuthenticated: true, checked: true })
    api.get.mockImplementation((url, { params }) => Promise.resolve({ data: params.per_page === 8 ? { data: [row('a')], meta: { unread: 1 } }
      : { data: params.page === 1 ? [row('a'), row('b', { read_at: 'x' })] : [row('b', { read_at: 'x' }), row('c')], meta: { current_page: params.page, last_page: 2, unread: 2 } } }))
    api.patch.mockImplementation((url) => Promise.resolve({ data: { data: row(url.split('/')[2]) } }))
  })

  it('a row of the bell is marked read and opens its page', async () => {
    show('/start')
    fireEvent.click(screen.getByTestId('bell'))
    fireEvent.click(await screen.findByText('T-a'))
    await at('/notices')
    expect(api.patch).toHaveBeenCalledWith('/notifications/a/read')
    expect(screen.queryByTestId('bell-panel')).toBeNull()
  })

  it('"see all" lists every message, older ones on request, none twice', async () => {
    show('/start')
    fireEvent.click(screen.getByTestId('bell'))
    fireEvent.click(await screen.findByText('See all'))
    await at('/notifications')
    await screen.findByText('B-b')
    fireEvent.click(screen.getByText('Older'))
    await screen.findByText('B-c')
    expect(screen.getAllByText('B-b')).toHaveLength(1)
    expect(screen.queryByText('Older')).toBeNull()
    fireEvent.click(screen.getByText('Mark all read'))
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/notifications/read-all'))
  })

  it('somebody else\'s message or one without a page ends on the list', async () => {
    api.patch.mockRejectedValueOnce({ response: { status: 404 } })
    show('/notifications/open/zz')
    await at('/notifications')
    expect(await screen.findByText('B-b')).toBeInTheDocument()
  })

  it('a failed request can be tried again', async () => {
    api.patch.mockRejectedValueOnce({ response: { status: 500 } })
    show('/notifications/open/a')
    fireEvent.click(await screen.findByText(i18n.t('common.retry')))
    await at('/notices')
  })

  it('BELL.3: on the central host the bell, the page and the push choice (D378 WPUSH.3) read their own address', async () => {
    useInstitutionStore.setState({ isCentral: true })
    useAuthStore.setState({ user: { id: 1, name: 'W', role: 'content_writer' } })
    show('/start')
    fireEvent.click(screen.getByTestId('bell'))
    fireEvent.click(await screen.findByText('See all'))
    await screen.findByText('B-b')
    fireEvent.click(screen.getByText('Mark all read'))
    await waitFor(() => expect(api.patch).toHaveBeenCalledWith('/writer/notifications/read-all'))
    expect([...new Set(api.get.mock.calls.map(c => c[0]))].sort()).toEqual(['/writer/notifications', '/writer/push-preference'])
  })

  it('signed out: the login first, with the message to come back to', async () => {
    useAuthStore.setState({ user: null, role: null, isAuthenticated: false })
    show('/notifications/open/a')
    await at('/login')
    expect(api.patch).not.toHaveBeenCalled()
    act(() => useAuthStore.getState().setAuth(null, { id: 1, name: 'P', role: 'parent' }))
    await at('/notices')
    expect(api.patch).toHaveBeenCalledWith('/notifications/a/read')
  })
})
