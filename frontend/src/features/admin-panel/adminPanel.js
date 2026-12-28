import { MENU } from '../../nav/menu'

// D312 (5) DLG.5: a teacher / accountant / staff member's "Admin panel" - the admin menu pages the real admin granted them.
const ITEMS = MENU.admin.flatMap(i => i.children ?? [i]).filter(i => i.path)

/** true when this user works inside /admin as a granted (not real) admin */
export const inPanel = (role, pathname) => role !== 'admin' && Boolean(pathname?.startsWith('/admin/'))

/** the admin menu paths of the granted page keys, in menu order */
export const grantedPaths = (pages = []) => ITEMS.filter(i => joined(pages).includes(i.key)).map(i => i.path)

/** D323 EXM.1: an older "results" grant opens the merged exams page */
const joined = (pages) => {
  const p = pages.includes('results') ? [...pages, 'exams'] : pages
  // D348 YE.3: a grant of any year-end step page opens the year-end page too
  return ['next-year', 'roll-setup', 'year-sections'].some(k => p.includes(k)) ? [...p, 'year-end'] : p
}

/** the admin menu pages at this address - the most exact address only: /admin/exams/admit-cards is its own page, not the exams page */
const itemsAt = (pathname = '') => {
  const hits = ITEMS.filter(i => pathname === i.path || pathname?.startsWith(i.path + '/'))
  const exact = Math.max(0, ...hits.map(i => i.path.length))
  return hits.filter(i => i.path.length === exact)
}

/** a granted page, or a page under one (an /admin/students/5 under /admin/students); a page of its own under it needs its own tick */
export const allowedPath = (pages, pathname) => itemsAt(pathname).some(i => joined(pages).includes(i.key))

/** the admin nav cut down to the granted pages (a group stays when one of its pages is granted) */
export const panelNav = (nav, pages = []) => nav
  .map(i => (i.children ? { ...i, children: i.children.filter(c => joined(pages).includes(c.key)) } : i))
  .filter(i => (i.children ? i.children.length > 0 : joined(pages).includes(i.key)))

// D322 ACC.3: one menu for a teacher / accountant / staff member - their own-work pages, then the admin pages ticked for them
/** the granted page key this admin path belongs to (null when none) */
export const pageKeyOf = (pages = [], pathname = '') => itemsAt(pathname).find(i => joined(pages).includes(i.key))?.key ?? null

/** 'view' or 'edit' for a ticked page (an old grant, or one without a level, is edit); null when not ticked */
export const accessOf = (pages = [], access = {}, key) => {
  if (!key) return null
  const k = key === 'exams' && !pages.includes('exams') ? 'results' : key
  return pages.includes(k) ? (access?.[k] ?? 'edit') : null
}

/** the level at an address; where two menu pages share one address (teacher payments) the higher one counts, as on the server */
export const accessAt = (pages = [], access = {}, pathname = '') => {
  const levels = itemsAt(pathname).map(i => accessOf(pages, access, i.key))
  return levels.includes('edit') ? 'edit' : levels.includes('view') ? 'view' : null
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
    '/teacher/substitutions': 'substitution', '/teacher/roll-setup': 'roll-setup', '/teacher/year-sections': 'year-sections', '/teacher/next-year': 'next-year', '/teacher/year-end': 'year-end',   // D332 NYA.4; D348 YE.3
   
    '/teacher/exams': 'exams', '/teacher/marks': 'exams', '/teacher/question-bank': 'question-bank', '/teacher/question-bank/papers': 'qb-papers',
    '/teacher/quiz': 'quiz', '/teacher/ai': 'ai',
    // ACC.5: money (the own salary slips stay, see STAYS)
    '/teacher/my-attendance': 't-att',   // D383 (11) WIFI.6: the own attendance, always there (STAYS)
    '/teacher/salary': 'hr-payroll', '/teacher/payouts': 'teacher_payouts', '/accountant/library': 'library',
    // ACC.6: the rest
    '/teacher/referrals': 'leads', '/teacher/messages': 'notices', '/notices': 'notices', '/teacher/meetings': 'meetings', '/teacher/leave': 'leave',
    '/teacher/training': 'cpd', '/teacher/hifz': 'hifz', '/teacher/behavior': 'behavior', '/teacher/health': 'health', '/teacher/risk': 'risk',
    '/teacher/analytics': 'analytics',
  },
  // D322 ACC.5: money
  accountant: {
    '/accountant/my-attendance': 't-att', '/accountant/admission': 'admission', '/accountant/fees/collect': 'collect', '/accountant/fees/dues': 'dues', '/accountant/fees/waivers': 'waivers',
    '/accountant/fees/installments': 'installments', '/accountant/payments': 'online', '/accountant/refunds': 'refunds', '/accountant/expenses': 'expenses',
    '/accountant/cashbook': 'cashbook', '/accountant/teacher-payouts': 'teacher_payouts', '/accountant/accounting': 'acc-vouchers',
    '/accountant/donations': 'don-list', '/accountant/hr/payroll': 'hr-payroll', '/accountant/hr/advances': 'hr-advances',
    '/accountant/hr/adjustments': 'hr-adjustments', '/accountant/hr/revisions': 'hr-revisions', '/accountant/inventory': 'inventory',
    '/accountant/ai': 'ai', '/accountant/reports': 'reports', '/accountant/analytics': 'analytics',
  },
  // D322 ACC.9: a staff member's own pages needed a department; with departments gone their work is the ticked admin pages
  institution_staff: {},
}

const ADMIN_PATH = Object.fromEntries(ITEMS.map(i => [i.key, i.path]))
const longest = (paths, pathname) => paths.filter(p => pathname === p || pathname.startsWith(p + '/')).sort((a, b) => b.length - a.length)[0]

// D353 (4) ONEP.1: own pages that stay whatever is ticked - the person's own matters (own salary slips and payouts, own leave
// request, the covers asked of me and the substitutes for my own leave, notices and messages), as on the server (AdminPanel
// OWN_KEEPS). D359 PGR.1: payroll and salary revisions are on the access page now, so the accountant has them with a tick only,
// like every other page (the server refuses them without one).
const STAYS = ['/teacher/my-attendance', '/accountant/my-attendance', '/teacher/salary', '/teacher/payouts', '/teacher/leave', '/teacher/substitutions', '/teacher/messages', '/notices']
const stays = (path) => STAYS.includes(path)

/** D353 ONEP.1: an own-work page that is now one admin page - where its address leads: the admin page when ticked (view or
 *  edit), else the home page; null when the address is not such a page */
export const ownRedirect = (role, pages = [], pathname = '') => {
  const mine = MINE[role] ?? {}
  const own = longest(Object.keys(mine), pathname)
  if (!own || stays(own)) return null
  return joined(pages).includes(mine[own]) ? (ADMIN_PATH[mine[own]] ?? null) : null
}

/** true when the address is an own-work page that is now an admin page this person has "none" on */
export const ownHidden = (role, pages = [], pathname = '') => {
  const mine = MINE[role] ?? {}
  const own = longest(Object.keys(mine), pathname)
  return Boolean(own) && !stays(own) && !joined(pages).includes(mine[own])
}

/** D353 ONEP.1 (replaces D322 ACC.4's "mine | all"): the menu of a teacher / accountant / staff member - own pages without an
 *  admin twin first, then the admin groups with the ticked pages at their admin address (one page, all the institution's data).
 *  An own page whose admin page is "none" is gone; own pages that stay sit under their admin group as before. */
export const mergedNav = (own, adminNav, pages = [], role) => {
  const mine = MINE[role] ?? {}
  const flat = own.flatMap(i => i.children ?? [i])
  const byKey = {}
  for (const i of flat) if (mine[i.path] && stays(i.path)) (byKey[mine[i.path]] ??= []).push(i)
  const keep = (items) => items.map(i => (i.children ? { ...i, children: keep(i.children) } : i)).filter(i => (i.children ? i.children.length : !mine[i.path]))
  const mapChild = (c) => {
    const kept = byKey[c.key] ?? []
    const mineItems = kept.map(o => ({ ...o, key: `mine:${o.key}` }))
    if (joined(pages).includes(c.key)) return [{ ...c, key: `admin:${c.key}` }, ...mineItems]
    if (!kept.length) return []
    return [{ ...kept[0], key: `admin:${c.key}` }, ...mineItems.slice(1)]   // an own page keeps its own name ("আমার বেতন", not the payroll page's)
  }
  const admin = adminNav.map(g => (g.children ? { ...g, key: `admin:${g.key}`, children: g.children.flatMap(mapChild) } : mapChild(g)[0]))
    .filter(g => g && (g.children ? g.children.length : true))
  return [...keep(own), ...admin]
}
