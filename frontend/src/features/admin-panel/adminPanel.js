import { MENU } from '../../nav/menu'

// D312 (5) DLG.5: a teacher / accountant / staff member's "Admin panel" - the admin menu pages the real admin granted them.
const ITEMS = MENU.admin.flatMap(i => i.children ?? [i]).filter(i => i.path)

/** true when this user works inside /admin as a granted (not real) admin */
export const inPanel = (role, pathname) => role !== 'admin' && Boolean(pathname?.startsWith('/admin/'))

/** the admin menu paths of the granted page keys, in menu order */
export const grantedPaths = (pages = []) => ITEMS.filter(i => joined(pages).includes(i.key)).map(i => i.path)

/** D323 EXM.1: an older "results" grant opens the merged exams page */
const joined = (pages) => (pages.includes('results') ? [...pages, 'exams'] : pages)

/** a granted page, or a page under one (an /admin/students/5 under /admin/students) */
export const allowedPath = (pages, pathname) => grantedPaths(pages).some(p => pathname === p || pathname.startsWith(p + '/'))

/** the admin nav cut down to the granted pages (a group stays when one of its pages is granted) */
export const panelNav = (nav, pages = []) => nav
  .map(i => (i.children ? { ...i, children: i.children.filter(c => joined(pages).includes(c.key)) } : i))
  .filter(i => (i.children ? i.children.length > 0 : joined(pages).includes(i.key)))

// D322 ACC.3: one menu for a teacher / accountant / staff member - their own-work pages, then the admin pages ticked for them
/** the granted page key this admin path belongs to (null when none) */
export const pageKeyOf = (pages = [], pathname = '') => {
  const hit = ITEMS.filter(i => joined(pages).includes(i.key)).find(i => pathname === i.path || pathname.startsWith(i.path + '/'))
  return hit?.key ?? null
}

/** 'view' or 'edit' for a ticked page (an old grant, or one without a level, is edit); null when not ticked */
export const accessOf = (pages = [], access = {}, key) => {
  if (!key) return null
  const k = key === 'exams' && !pages.includes('exams') ? 'results' : key
  return pages.includes(k) ? (access?.[k] ?? 'edit') : null
}

/** own-work menu then the ticked admin pages (their keys prefixed so they never clash with own items) */
export const unifiedNav = (own, adminNav, pages = []) => {
  const pre = (i) => ({ ...i, key: `admin:${i.key}`, ...(i.children ? { children: i.children.map(pre) } : {}) })
  return [...own, ...panelNav(adminNav, pages).map(pre)]
}

// D322 ACC.4: own work that now sits in an admin page's "mine" view (owner-approved mapping, owner/acc-mine-mapping.md).
// own path -> admin page key. More own pages may share one admin page (exams: create + marks).
export const MINE = {
  teacher: {
    '/teacher/students': 'students', '/teacher/attendance': 'attendance', '/teacher/periods': 'period-att', '/teacher/leave/students': 'student-leave',
    '/teacher/device-cards': 'devices', '/teacher/batches': 'batches', '/teacher/routine': 'routine', '/teacher/calendar': 'calendar',
    '/teacher/homework': 'homework', '/teacher/syllabus': 'syllabus', '/teacher/online-class': 'online-class', '/teacher/materials': 'study-materials',
    '/teacher/substitutions': 'substitution', '/teacher/roll-setup': 'roll-setup', '/teacher/year-sections': 'year-sections',
    '/teacher/exams': 'exams', '/teacher/marks': 'exams', '/teacher/question-bank': 'question-bank', '/teacher/question-bank/papers': 'qb-papers',
    '/teacher/quiz': 'quiz', '/teacher/ai': 'ai',
    // ACC.5: money (salary is in a never-grantable page, so it has only "mine")
    '/teacher/salary': 'hr-payroll', '/teacher/payouts': 'teacher_payouts', '/accountant/library': 'library',
    // ACC.6: the rest
    '/teacher/referrals': 'leads', '/teacher/messages': 'notices', '/notices': 'notices', '/teacher/meetings': 'meetings', '/teacher/leave': 'leave',
    '/teacher/training': 'cpd', '/teacher/hifz': 'hifz', '/teacher/behavior': 'behavior', '/teacher/health': 'health', '/teacher/risk': 'risk',
    '/teacher/analytics': 'analytics',
  },
  // D322 ACC.5: money
  accountant: {
    '/accountant/admission': 'admission', '/accountant/fees/collect': 'collect', '/accountant/fees/dues': 'dues', '/accountant/fees/waivers': 'waivers',
    '/accountant/fees/installments': 'installments', '/accountant/payments': 'online', '/accountant/refunds': 'refunds', '/accountant/expenses': 'expenses',
    '/accountant/cashbook': 'cashbook', '/accountant/teacher-payouts': 'teacher_payouts', '/accountant/accounting': 'acc-vouchers',
    '/accountant/donations': 'don-list', '/accountant/hr/payroll': 'hr-payroll', '/accountant/hr/advances': 'hr-advances',
    '/accountant/hr/adjustments': 'hr-adjustments', '/accountant/hr/revisions': 'hr-revisions', '/accountant/inventory': 'inventory',
    '/accountant/ai': 'ai', '/accountant/reports': 'reports', '/accountant/analytics': 'analytics',
  },
  institution_staff: {
    '/staff/fees/collect': 'collect', '/staff/fees/waivers': 'waivers',
    // ACC.6
    '/staff/students': 'students', '/staff/leads': 'leads', '/staff/referrals': 'leads', '/staff/device-cards': 'devices', '/staff/alumni': 'alumni',
    '/staff/attendance': 'attendance', '/staff/substitutions': 'substitution', '/staff/lesson-plans': 'syllabus', '/staff/online-class': 'online-class',
    '/staff/quiz': 'quiz', '/staff/scholarships': 'scholarships', '/staff/events': 'events', '/staff/meetings': 'meetings', '/staff/training': 'cpd',
    '/staff/library': 'library', '/staff/transport': 'transport', '/staff/hostel': 'hostel', '/staff/visitors': 'visitors', '/staff/behavior': 'behavior',
    '/staff/health': 'health', '/staff/ai': 'ai',
  },
}

const ADMIN_PATH = Object.fromEntries(ITEMS.map(i => [i.key, i.path]))
const longest = (paths, pathname) => paths.filter(p => pathname === p || pathname.startsWith(p + '/')).sort((a, b) => b.length - a.length)[0]

/** where the "mine | all" switch points on this path: { key, mine, all } (null when the page has no both sides for this person) */
export const mineAllAt = (role, pages = [], pathname = '') => {
  const mine = MINE[role] ?? {}
  const own = longest(Object.keys(mine), pathname)
  const ticked = (k) => joined(pages).includes(k)
  if (own) { const key = mine[own]; return ticked(key) ? { key, mine: own, all: ADMIN_PATH[key], scope: 'mine' } : null }
  const key = pageKeyOf(pages, pathname)
  const back = key && Object.keys(mine).find(p => mine[p] === key)
  return back ? { key, mine: back, all: ADMIN_PATH[key], scope: 'all' } : null
}

/** D322 ACC.4: the admin menu for a teacher / accountant / staff member - own pages without an admin twin first, then the admin
 *  groups holding the mapped own pages ("mine", at their own address) and the ticked pages */
export const mergedNav = (own, adminNav, pages = [], role) => {
  const mine = MINE[role] ?? {}
  const flat = own.flatMap(i => i.children ?? [i])
  const byKey = {}
  for (const i of flat) if (mine[i.path]) (byKey[mine[i.path]] ??= []).push(i)
  const keep = (items) => items.map(i => (i.children ? { ...i, children: keep(i.children) } : i)).filter(i => (i.children ? i.children.length : !mine[i.path]))
  const mapChild = (c) => {
    const mineItems = byKey[c.key] ?? []
    if (!mineItems.length) return joined(pages).includes(c.key) ? [{ ...c, key: `admin:${c.key}` }] : []
    return [{ ...c, key: `admin:${c.key}`, path: mineItems[0].path }, ...mineItems.slice(1).map(o => ({ ...o, key: `mine:${o.key}` }))]
  }
  const admin = adminNav.map(g => (g.children ? { ...g, key: `admin:${g.key}`, children: g.children.flatMap(mapChild) } : mapChild(g)[0]))
    .filter(g => g && (g.children ? g.children.length : true))
  return [...keep(own), ...admin]
}
