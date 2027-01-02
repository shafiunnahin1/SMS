import { describe, it, expect } from 'vitest'
import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import NavItem from '../layouts/parts/NavItem'
import MobileCompactLayout from '../layouts/MobileCompactLayout'
import { buildNav, foldTabs, MENU, tabsFor } from '../nav/menu'
import { mergedNav, panelNav } from '../features/admin-panel/adminPanel'

// D360 MENU.1: same-work pages fold into one menu line and show as tabs; each tab keeps its own page grant
const opts = { modules: ['fees', 'fee_installment', 'scholarships', 'accounting', 'teacher_payouts', 'cashbook', 'expenses'], release: 'R3' }
const fees = (nav) => nav.find(i => i.key === 'fees').children

describe('menu tab groups (D360)', () => {
  it('folds each group into one line and drops the second teacher payment line', () => {
    const lines = fees(foldTabs(buildNav('admin', opts)))
    const paths = lines.map(i => i.path)
    expect(lines.filter(i => i.path === '/admin/teacher-payouts')).toHaveLength(1)
    expect(paths).toContain('/admin/accounting/vouchers')
    expect(paths).not.toContain('/admin/accounting/budgets')
    expect(paths).not.toContain('/admin/fees/refunds')
    expect(lines.find(i => i.path === '/admin/accounting/vouchers').label).toBe('হিসাব')
  })

  it('shows all five accounting tabs to the admin, on any of those pages', () => {
    const nav = buildNav('admin', opts)
    expect(tabsFor(nav, '/admin/accounting/bank').map(i => i.path)).toEqual(['/admin/accounting/vouchers', '/admin/accounting/accounts',
      '/admin/accounting/budgets', '/admin/accounting/bank', '/admin/accounting/reports'])
    expect(tabsFor(nav, '/admin/fees/collect')).toEqual([])
  })

  it('gives a person ticked only for vouchers no other accounting tab, and one line under the voucher page', () => {
    const nav = panelNav(buildNav('admin', opts), ['acc-vouchers'])
    expect(tabsFor(nav, '/admin/accounting/vouchers')).toEqual([])
    expect(fees(foldTabs(nav)).map(i => i.path)).toEqual(['/admin/accounting/vouchers'])
    const two = panelNav(buildNav('admin', opts), ['acc-budgets', 'refunds'])
    expect(tabsFor(two, '/admin/accounting/budgets')).toEqual([])
    expect(fees(foldTabs(two)).map(i => i.path)).toEqual(['/admin/fees/refunds', '/admin/accounting/budgets'])
    const pair = panelNav(buildNav('admin', opts), ['acc-budgets', 'acc-reports'])
    expect(tabsFor(pair, '/admin/accounting/reports').map(i => i.path)).toEqual(['/admin/accounting/budgets', '/admin/accounting/reports'])
  })
})

describe('the hidden second teacher payment line (D360)', () => {
  it('still shows the teacher payment page to a person ticked for it', () => {
    const nav = panelNav(buildNav('admin', opts), ['payouts'])
    expect(fees(foldTabs(nav)).map(i => i.path)).toEqual(['/admin/teacher-payouts'])
  })
})

describe('registration menu tab groups (D360 MENU.4)', () => {
  const reg = { modules: ['students', 'hr_payroll', 'leads', 'admission_cycle', 'id_cards', 'certificates', 'alumni'], release: 'R3', roles: ['teacher'] }
  const lines = (nav) => nav.find(i => i.key === 'registration').children
  it('folds officers and staff, admission, and ID cards and certificates into one line each', () => {
    const l = lines(foldTabs(buildNav('admin', reg)))
    expect(l.map(i => i.label)).toEqual(['ছাত্রছাত্রী', 'শিক্ষক', 'কর্মকর্তা ও কর্মচারী', 'ভর্তি', 'আইডি কার্ড ও সনদ', 'প্রাক্তন শিক্ষার্থী'])
    expect(tabsFor(buildNav('admin', reg), '/admin/certificates').map(i => i.path)).toEqual(['/admin/students/id-cards', '/admin/certificates'])
  })
  it('gives a person ticked only for ID cards no certificates tab', () => {
    const nav = panelNav(buildNav('admin', reg), ['id-cards'])
    expect(tabsFor(nav, '/admin/students/id-cards')).toEqual([])
    expect(lines(foldTabs(nav)).map(i => i.path)).toEqual(['/admin/students/id-cards'])
  })
})

describe('attendance menu tab group (D360 MENU.6)', () => {
  const att = { modules: ['attendance', 'period_attendance', 'student_leave', 'attendance_devices'], release: 'R3' }
  const lines = (nav) => nav.find(i => i.key === 'attendance-group').children
  it('folds daily and period attendance into one line with two tabs', () => {
    expect(lines(foldTabs(buildNav('admin', att))).map(i => i.path)).toEqual(['/admin/attendance', '/admin/leave/students', '/admin/devices'])
    expect(tabsFor(buildNav('admin', att), '/admin/attendance/periods').map(i => i.path)).toEqual(['/admin/attendance', '/admin/attendance/periods'])
    expect(tabsFor(buildNav('admin', att), '/admin/attendance').map(i => i.path)).toEqual(['/admin/attendance', '/admin/attendance/periods'])
  })
  it('gives a person ticked only for period attendance no daily attendance tab', () => {
    const nav = panelNav(buildNav('admin', att), ['period-att'])
    expect(tabsFor(nav, '/admin/attendance/periods')).toEqual([])
    expect(lines(foldTabs(nav)).map(i => i.path)).toEqual(['/admin/attendance/periods'])
  })
})

describe('the daily attendance tab name (D360 MENU.7)', () => {
  it('names the attendance tabs "দিনের হাজিরা" and "পিরিয়ড হাজিরা" while the menu line stays "উপস্থিতি"', () => {
    const att = { modules: ['attendance', 'period_attendance'], release: 'R3' }
    const tabs = tabsFor(buildNav('admin', att), '/admin/attendance')
    expect(tabs.map(i => i.tabLabel ?? i.label)).toEqual(['দিনের হাজিরা', 'পিরিয়ড হাজিরা'])
    expect(foldTabs(buildNav('admin', att)).find(i => i.key === 'attendance-group').children[0].label).toBe('উপস্থিতি')
  })
})

describe('class and teaching menu tab groups (D360 MENU.8)', () => {
  const ac = { modules: ['enrollments', 'routine', 'substitution', 'academic_calendar', 'syllabus', 'homework', 'online_class', 'promotion_tc'], release: 'R3', institutionType: 'school' }
  const lines = (nav) => nav.find(i => i.key === 'academic').children
  it('folds three pairs into one line each', () => {
    const nav = buildNav('admin', ac)
    const paths = lines(foldTabs(nav)).map(i => i.path)
    expect(paths).toContain('/admin/academic/routine')
    expect(paths).not.toContain('/admin/academic/substitutions')
    expect(paths).not.toContain('/admin/homework')
    expect(paths).not.toContain('/admin/academic/promotion')
    expect(tabsFor(nav, '/admin/homework').map(i => i.path)).toEqual(['/admin/academic/syllabus', '/admin/homework'])
    expect(tabsFor(nav, '/admin/academic/substitutions').map(i => i.path)).toEqual(['/admin/academic/routine', '/admin/academic/substitutions'])
  })
  it('gives a homework-only tick no syllabus tab', () => {
    const nav = panelNav(buildNav('admin', ac), ['homework'])
    expect(tabsFor(nav, '/admin/homework')).toEqual([])
  })
})

describe('year end tab for coaching (D360 MENU.8)', () => {
  it('a coaching centre, which has no year-end page, keeps promotion as its own line', () => {
    const nav = buildNav('admin', { modules: ['enrollments', 'promotion_tc'], release: 'R3', institutionType: 'coaching' })
    expect(foldTabs(nav).find(i => i.key === 'academic').children.map(i => i.path)).toContain('/admin/academic/promotion')
  })
})

describe('exams menu tab groups (D360 MENU.10)', () => {
  const ex = { modules: ['exams', 'question_bank', 'ai_assistant', 'admit_card', 'merit_list', 'result_sheets', 'online_quiz'], release: 'R3' }
  const lines = (nav) => nav.find(i => i.path === '/admin/exams' || i.children?.some(c => c.path === '/admin/exams')).children
  it('folds the question bank pages and the result pages', () => {
    const nav = buildNav('admin', ex)
    const paths = lines(foldTabs(nav)).map(i => i.path)
    expect(paths).not.toContain('/admin/question-bank/papers')
    expect(paths).not.toContain('/admin/question-bank/spending')
    expect(paths).not.toContain('/admin/exams/result-sheets')
    expect(tabsFor(nav, '/admin/question-bank/spending').map(i => i.path)).toEqual(['/admin/question-bank', '/admin/question-bank/papers', '/admin/question-bank/spending', '/admin/question-bank/comments'])
    expect(tabsFor(nav, '/admin/exams/merit-list').map(i => i.path)).toEqual(['/admin/exams/merit-list', '/admin/exams/result-sheets'])
  })
  it('gives a merit-list-only tick no tabulation tab', () => {
    expect(tabsFor(panelNav(buildNav('admin', ex), ['merit-list']), '/admin/exams/merit-list')).toEqual([])
  })
})

describe('communication menu tab groups (D360 MENU.12)', () => {
  const co = { modules: ['notices', 'sms', 'parent_meeting', 'events'], release: 'R3' }
  const lines = (nav) => nav.find(i => i.key === 'communication').children
  it('folds notices with letters, and the SMS pages', () => {
    const nav = buildNav('admin', co)
    const paths = lines(foldTabs(nav)).map(i => i.path)
    expect(paths).toEqual(['/admin/notices', '/admin/sms', '/admin/meetings', '/admin/events'])
    expect(tabsFor(nav, '/admin/letters').map(i => i.path)).toEqual(['/admin/notices', '/admin/letters'])
    // D374: the templates stand next to the SMS list, the campaigns and the emergency message
    expect(tabsFor(nav, '/admin/sms').map(i => i.path)).toEqual(['/admin/sms', '/admin/sms/templates', '/admin/sms/campaigns', '/admin/sms/emergency'])
  })
  it('gives a letters-only tick no notices tab', () => {
    expect(tabsFor(panelNav(buildNav('admin', co), ['letters']), '/admin/letters')).toEqual([])
  })
})

describe('staff and salary menu tab groups (D360 MENU.14)', () => {
  const hr = { modules: ['hr_payroll', 'teacher_attendance', 'cpd'], release: 'R3' }
  const lines = (nav) => nav.find(i => i.key === 'hr').children
  it('folds the sixteen pages into six lines and loses none', () => {
    const nav = buildNav('admin', hr)
    expect(lines(foldTabs(nav)).map(i => i.path)).toEqual(['/admin/access', '/admin/hr/salary-setup', '/admin/hr/payroll', '/admin/hr/pf', '/admin/hr/leave', '/admin/hr/training'])
    expect(tabsFor(nav, '/admin/handover').map(i => i.path)).toEqual(['/admin/access', '/admin/handover'])
    expect(tabsFor(nav, '/admin/hr/increments').map(i => i.path)).toEqual(['/admin/hr/salary-setup', '/admin/hr/salary-components', '/admin/hr/revisions', '/admin/hr/increments'])   // D400 PRL.1
    expect(tabsFor(nav, '/admin/hr/reports').map(i => i.path)).toEqual(['/admin/hr/payroll', '/admin/hr/bonus', '/admin/hr/adjustments', '/admin/hr/advances', '/admin/hr/reports'])
    expect(tabsFor(nav, '/admin/hr/attendance').map(i => i.path)).toEqual(['/admin/hr/leave', '/admin/hr/attendance', '/admin/hr/late-days'])   // D400 PRL.4
    expect(tabsFor(nav, '/admin/hr/pf')).toEqual([])
    expect(lines(nav)).toHaveLength(16)
  })
  it('gives a person ticked for one page only that page', () => {
    for (const [key, path] of [['hr-advances', '/admin/hr/advances'], ['leave', '/admin/hr/leave'], ['people-access', '/admin/access'], ['hr-revisions', '/admin/hr/revisions']]) {
      const nav = panelNav(buildNav('admin', hr), [key])
      expect(tabsFor(nav, path)).toEqual([])
      expect(lines(foldTabs(nav)).map(i => i.path)).toEqual([path])
    }
  })
})

describe('campus menu tab groups (D360 MENU.16)', () => {
  const co = { modules: ['library', 'transport', 'gps', 'hostel', 'inventory', 'visitors'], release: 'R3' }
  const lines = (nav) => nav.find(i => i.key === 'campus').children
  it('puts the bus tracking with the transport: five lines, no page lost', () => {
    const nav = buildNav('admin', co)
    expect(lines(foldTabs(nav)).map(i => i.path)).toEqual(['/admin/library', '/admin/transport', '/admin/hostel', '/admin/inventory', '/admin/visitors'])
    for (const p of ['/admin/transport', '/admin/transport/live']) expect(tabsFor(nav, p).map(i => i.path)).toEqual(['/admin/transport', '/admin/transport/live'])
    expect(lines(nav)).toHaveLength(6)
  })
  it('shows no tab bar when only one of the two is there', () => {
    expect(tabsFor(buildNav('admin', { ...co, modules: ['transport'] }), '/admin/transport')).toEqual([])
    const nav = panelNav(buildNav('admin', co), ['gps'])
    expect(tabsFor(nav, '/admin/transport/live')).toEqual([])
    expect(lines(foldTabs(nav)).map(i => i.path)).toEqual(['/admin/transport/live'])
  })
})

describe('specialised menu tab groups (D360 MENU.18)', () => {
  const co = { modules: ['hifz', 'behavior', 'health', 'risk_alerts', 'donations', 'analytics', 'ai_assistant'], release: 'R3' }
  const lines = (nav) => nav.find(i => i.key === 'specialised').children
  const don = ['/admin/donations/donors', '/admin/donations/funds', '/admin/donations/campaigns', '/admin/donations']
  it('puts the four donation pages on one line: seven lines, no page lost', () => {
    const nav = buildNav('admin', co)
    expect(lines(foldTabs(nav)).map(i => i.path)).toEqual(['/admin/hifz', '/admin/behavior', '/admin/health', '/admin/risk', don[0], '/admin/analytics', '/admin/ai-help'])
    for (const p of don) expect(tabsFor(nav, p).map(i => i.path)).toEqual(don)
    expect(lines(nav)).toHaveLength(10)
  })
  it('shows a person only the tabs they were given', () => {
    const nav = panelNav(buildNav('admin', co), ['don-funds', 'don-list'])
    expect(tabsFor(nav, '/admin/donations').map(i => i.path)).toEqual([don[1], don[3]])
    expect(lines(foldTabs(nav)).map(i => i.path)).toEqual([don[1]])
  })
})

describe('settings menu tab groups (D360 MENU.20)', () => {
  const co = { modules: ['multi_branch', 'public_site', 'online_payment', 'data_migration', 'support'], features: { custom_domain: true }, release: 'R3' }
  const lines = (nav) => nav.find(i => i.key === 'settings').children
  const at = (p) => `/admin/settings/${p}`
  const GROUPS = [['general', 'madrasa', 'terminology'].map(at), ['appearance', 'website', 'domain'].map(at), [at('memo'), '/admin/memo-register'],
    ['student-portal', 'parent-portal'].map(at), ['imports', 'exports'].map(at), ['/admin/subscription', '/admin/wallet']]
  it('makes ten lines of eighteen, no page lost', () => {
    const nav = buildNav('admin', co)
    expect(lines(nav)).toHaveLength(18)
    expect(lines(foldTabs(nav)).map(i => i.path)).toEqual([at('general'), at('branches'), at('appearance'), at('payments'), at('sms'), at('memo'), at('student-portal'), at('imports'), '/admin/support', '/admin/subscription'])
    for (const g of GROUPS) for (const p of g) expect(tabsFor(nav, p).map(i => i.path)).toEqual(g)
  })
  it('shows a person only the tabs they were given', () => {
    const nav = panelNav(buildNav('admin', co), ['website', 'wallet'])
    expect(lines(foldTabs(nav)).map(i => i.path)).toEqual([at('website'), '/admin/wallet'])
    expect(tabsFor(nav, at('website'))).toEqual([])
  })
})

describe("the accountant's menu tab groups (D360 MENU.22)", () => {
  const co = { modules: ['fees', 'fee_installment', 'hr_payroll', 'cashbook', 'expenses', 'reports'], release: 'R3' }
  const a = (p) => `/accountant/${p}`
  it('dues, relief and salaries are one line each, no page lost', () => {
    const nav = buildNav('accountant', co)
    expect(foldTabs(nav).map(i => i.path)).toEqual(['dashboard', 'fees/collect', 'fees/dues', 'fees/waivers', 'expenses', 'cashbook', 'hr/payroll', 'reports'].map(a))
    for (const g of [['fees/dues', 'fees/installments'], ['fees/waivers', 'refunds'], ['hr/payroll', 'hr/advances', 'hr/adjustments', 'hr/revisions']].map(x => x.map(a))) {
      for (const p of g) expect(tabsFor(nav, p).map(i => i.path)).toEqual(g)
    }
    expect(foldTabs(nav).filter(i => i.primary).map(i => i.path)).toEqual(['dashboard', 'fees/collect', 'fees/dues', 'reports'].map(a))   // the phone's bottom bar keeps its four
  })
  it('without the installments module the dues page has no tabs', () => {
    expect(tabsFor(buildNav('accountant', { ...co, modules: ['fees'] }), a('fees/dues'))).toEqual([])
  })
})

// D392 MENU.24: a teacher's menu is the own pages under the admin's groups plus the ticked admin pages (D353); the own ones fold too
describe("the teacher's own pages (D392 MENU.24)", () => {
  const co = { modules: ['teacher_attendance', 'hr_payroll', 'teacher_payouts', 'notices', 'substitution'], release: 'R3' }
  const menu = (pages, o = co) => mergedNav(buildNav('teacher', o), buildNav('admin', o), pages, 'teacher')
  const lines = (nav) => nav.flatMap(i => i.children ?? [i])
  const PAY = ['/teacher/salary', '/teacher/leave', '/teacher/my-attendance', '/teacher/payouts']
  const NOTE = ['/teacher/messages', '/notices']

  it('salary, leave, own attendance and payouts are one line; notices and messages another; no page lost', () => {
    const nav = menu([])
    const folded = foldTabs(nav)
    expect(lines(folded).map(i => i.path)).toEqual(['/teacher/dashboard', '/teacher/profile', '/teacher/substitutions', '/teacher/messages', '/teacher/salary'])
    expect(folded.every(i => !i.children || i.children.length)).toBe(true)   // the group payouts left is gone, not empty
    expect(lines(folded).find(i => i.path === '/teacher/salary').label).toBe('আমার বেতন ও ছুটি')
    for (const g of [PAY, NOTE]) for (const p of g) expect(tabsFor(nav, p).map(i => i.path)).toEqual(g)
    const shown = lines(folded).flatMap(i => (tabsFor(nav, i.path).length ? tabsFor(nav, i.path).map(x => x.path) : [i.path]))
    expect(shown.sort()).toEqual(lines(nav).map(i => i.path).sort())
  })

  it('ticked admin pages stay their own lines and never mix with the own tabs', () => {
    const nav = menu(['hr-payroll', 'leave', 'notices', 'teacher_payouts'])
    const paths = lines(foldTabs(nav)).map(i => i.path)
    for (const p of ['/admin/hr/payroll', '/admin/hr/leave', '/admin/notices', '/admin/teacher-payouts', '/teacher/salary', '/teacher/messages']) expect(paths).toContain(p)
    expect(tabsFor(nav, '/teacher/salary').map(i => i.path)).toEqual(PAY)
    expect(tabsFor(nav, '/admin/hr/leave').map(i => i.path)).not.toContain('/teacher/leave')
  })

  it('a single page left keeps its own name and has no tabs', () => {
    const nav = menu([], { ...co, modules: ['teacher_payouts'] })
    expect(lines(foldTabs(nav)).find(i => i.path === '/teacher/payouts').label).toBe('আমার পারিশ্রমিক')
    expect(tabsFor(nav, '/teacher/payouts')).toEqual([])
  })

  it('the line is marked and its group open on every one of its tabs', () => {
    const hr = foldTabs(menu([])).find(i => i.children?.some(c => c.path === '/teacher/salary'))
    for (const [at, on] of [['/teacher/leave', true], ['/teacher/payouts', true], ['/teacher/dashboard', false]]) {
      const { unmount } = render(<MemoryRouter initialEntries={[at]}><NavItem item={hr} /></MemoryRouter>)
      expect(screen.getByRole('button').getAttribute('aria-expanded')).toBe(String(on))
      expect(screen.getByRole('link', { hidden: true }).className.includes('font-semibold')).toBe(on)
      unmount()
    }
  })
})

// D392 MENU.25: the student, the guardian and the staff
describe('the student, guardian and staff menus (D392 MENU.25)', () => {
  const modules = (role) => [...new Set(MENU[role].map(i => i.module).filter(Boolean))]
  const nav = (role, m = modules(role)) => buildNav(role, { modules: m, release: 'R3', settings: { syllabus: { show_parents: true } } })
  const paths = (list) => list.map(i => i.path)

  it.each([
    ['student', 25, ['dashboard', 'my-class', 'attendance', 'routine', 'homework', 'results', 'question-bank', 'quiz', 'ai', 'fees', '/notices', 'library'], ['dashboard', 'routine', 'results', 'fees']],
    ['parent', 24, ['dashboard', 'attendance', 'homework', 'calendar', 'results', 'quiz', 'ai', 'fees', 'messages', 'testimonial', 'library', 'child/behavior'], ['dashboard', 'attendance', 'results', 'fees']],
  ])('%s: %i lines fold into twelve, no page lost, the phone bar keeps its four', (role, before, after, bar) => {
    const full = nav(role)
    const at = (p) => (p.startsWith('/') ? p : `/${role}/${p}`)
    expect(full).toHaveLength(before)
    const folded = foldTabs(full)
    expect(paths(folded)).toEqual(after.map(at))
    expect(paths(folded.filter(i => i.primary))).toEqual(bar.map(at))
    expect(folded.flatMap(i => i.tabPaths ?? [i.path]).sort()).toEqual(paths(full).sort())
    for (const i of folded.filter(x => x.tabPaths)) for (const p of i.tabPaths) expect(paths(tabsFor(full, p))).toEqual(i.tabPaths)
  })

  it('a page alone keeps its own name: a self-registered student has a wallet and no fees', () => {
    const line = foldTabs(nav('student', ['question_bank', 'quiz'])).find(i => i.path === '/student/wallet')
    expect(line.label).toBe('ওয়ালেট')
    expect(line.tabPaths).toBeUndefined()
  })

  it('a staff member has one line for profile and own attendance', () => {
    const own = nav('institution_staff', ['teacher_attendance']).filter(i => ['profile', 'my-attendance'].includes(i.key))
    expect(paths(foldTabs(mergedNav(own, [], [], 'institution_staff')))).toEqual(['/staff/profile'])
    expect(paths(tabsFor(own, '/staff/my-attendance'))).toEqual(['/staff/profile', '/staff/my-attendance'])
  })

  it("the phone's bottom bar marks the line on each of its tabs", () => {
    render(<QueryClientProvider client={new QueryClient()}><MemoryRouter initialEntries={['/parent/leave']}><MobileCompactLayout nav={foldTabs(nav('parent'))} user={{ id: 1, role: 'parent', name: 'P' }} institution={{ name: 'S' }} theme={{}} /></MemoryRouter></QueryClientProvider>)
    const bar = screen.getByTestId('app-nav')
    expect(bar.querySelector('a[href="/parent/attendance"]').className).toContain('font-semibold')
    expect(bar.querySelector('a[href="/parent/attendance"]').textContent).toBe('উপস্থিতি')   // the short name fits
    expect(bar.querySelector('a[href="/parent/results"]').className).not.toContain('font-semibold')
  })
})
