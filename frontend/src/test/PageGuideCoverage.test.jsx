import { describe, it, expect } from 'vitest'
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { menuPageKeys, guideKeyOf } from '../features/guide/PageGuide'

// D350 GDE.2: every institution menu page has a guide text (api/database/seeders/data/page-guides.json, which the seeder copies
// into empty pages). PENDING lists the pages not written yet; GDE.3-GDE.7 write them and remove them from this list, which ends
// empty in GDE.7. A page may not be in both, and the list may hold no page that left the menu.
const PENDING = [
  'accountant/accounting', 'accountant/admission', 'accountant/ai', 'accountant/analytics', 'accountant/cashbook', 'accountant/dashboard',
  'accountant/donations', 'accountant/expenses', 'accountant/fees/collect', 'accountant/fees/dues', 'accountant/fees/installments',
  'accountant/fees/waivers', 'accountant/hr/adjustments', 'accountant/hr/advances', 'accountant/hr/payroll', 'accountant/hr/revisions',
  'accountant/inventory', 'accountant/library', 'accountant/payments', 'accountant/refunds', 'accountant/reports', 'accountant/teacher-payouts',
  'admin/academic/calendar', 'admin/academic/programs', 'admin/academic/promotion', 'admin/academic/routine', 'admin/academic/subjects',
  'admin/academic/substitutions', 'admin/academic/syllabus', 'admin/academic/year-end', 'admin/access', 'admin/accounting/accounts',
  'admin/accounting/bank', 'admin/accounting/budgets', 'admin/accounting/reports', 'admin/accounting/vouchers', 'admin/achievers', 'admin/admission',
  'admin/ai', 'admin/ai-help', 'admin/alumni', 'admin/analytics', 'admin/attendance', 'admin/attendance/periods', 'admin/batches', 'admin/behavior',
  'admin/certificates', 'admin/devices', 'admin/donations', 'admin/donations/campaigns', 'admin/donations/donors', 'admin/donations/funds',
  'admin/events', 'admin/exams/admit-cards', 'admin/exams/merit-list', 'admin/exams/result-sheets', 'admin/expenses', 'admin/fees/cashbook',
  'admin/fees/categories', 'admin/fees/collect', 'admin/fees/dues', 'admin/fees/installments', 'admin/fees/receipts', 'admin/fees/refunds',
  'admin/fees/waivers', 'admin/handover', 'admin/health', 'admin/hifz', 'admin/homework', 'admin/hostel', 'admin/hr/adjustments',
  'admin/hr/advances', 'admin/hr/attendance', 'admin/hr/bonus', 'admin/hr/increments', 'admin/hr/leave', 'admin/hr/payroll', 'admin/hr/pf',
  'admin/hr/reports', 'admin/hr/revisions', 'admin/hr/salary-components', 'admin/hr/staff', 'admin/hr/training', 'admin/inventory', 'admin/leads',
  'admin/leave/students', 'admin/letters', 'admin/library', 'admin/meetings', 'admin/memo-register', 'admin/notices', 'admin/online-class',
  'admin/payments', 'admin/question-bank', 'admin/question-bank/papers', 'admin/question-bank/spending', 'admin/quiz', 'admin/reports', 'admin/risk',
  'admin/scholarships', 'admin/settings/appearance', 'admin/settings/branches', 'admin/settings/domain', 'admin/settings/exports',
  'admin/settings/general', 'admin/settings/imports', 'admin/settings/madrasa', 'admin/settings/memo', 'admin/settings/parent-portal',
  'admin/settings/payments', 'admin/settings/sms', 'admin/settings/student-portal', 'admin/settings/terminology', 'admin/settings/website',
  'admin/sms', 'admin/sms/campaigns', 'admin/sms/emergency', 'admin/sms/templates', 'admin/students/id-cards', 'admin/study-materials',
  'admin/subscription', 'admin/support', 'admin/teacher-payouts', 'admin/transport', 'admin/transport/live', 'admin/visitors', 'admin/wallet',
  'notices',
  'parent/ai', 'parent/analytics', 'parent/attendance', 'parent/calendar', 'parent/child/awards', 'parent/child/behavior', 'parent/child/health',
  'parent/child/scholarships', 'parent/dashboard', 'parent/fees', 'parent/hifz', 'parent/homework', 'parent/hostel', 'parent/leave',
  'parent/library', 'parent/meetings', 'parent/messages', 'parent/online-class', 'parent/quiz', 'parent/results', 'parent/syllabus',
  'parent/testimonial', 'parent/transport',
  'staff/ai', 'staff/alumni', 'staff/attendance', 'staff/behavior', 'staff/device-cards', 'staff/events', 'staff/fees/collect', 'staff/fees/waivers',
  'staff/health', 'staff/hostel', 'staff/leads', 'staff/lesson-plans', 'staff/library', 'staff/meetings', 'staff/online-class', 'staff/profile',
  'staff/quiz', 'staff/referrals', 'staff/scholarships', 'staff/students', 'staff/substitutions', 'staff/training', 'staff/transport',
  'staff/visitors',
  'student/ai', 'student/analytics', 'student/attendance', 'student/awards', 'student/calendar', 'student/dashboard', 'student/fees',
  'student/homework', 'student/hostel', 'student/library', 'student/materials', 'student/mistakes', 'student/my-class', 'student/online-class',
  'student/practice', 'student/question-bank', 'student/quiz', 'student/quizzes', 'student/results', 'student/routine', 'student/scholarships',
  'student/syllabus', 'student/transport', 'student/wallet',
  'teacher/ai', 'teacher/analytics', 'teacher/attendance', 'teacher/batches', 'teacher/behavior', 'teacher/calendar', 'teacher/dashboard',
  'teacher/device-cards', 'teacher/health', 'teacher/hifz', 'teacher/homework', 'teacher/leave', 'teacher/leave/students', 'teacher/materials',
  'teacher/meetings', 'teacher/messages', 'teacher/next-year', 'teacher/online-class', 'teacher/payouts', 'teacher/periods', 'teacher/profile',
  'teacher/question-bank', 'teacher/question-bank/papers', 'teacher/quiz', 'teacher/referrals', 'teacher/risk', 'teacher/routine', 'teacher/salary',
  'teacher/students', 'teacher/substitutions', 'teacher/syllabus', 'teacher/training', 'teacher/year-end',
]

const texts = JSON.parse(readFileSync(resolve(__dirname, '../../../api/database/seeders/data/page-guides.json'), 'utf8'))
const KEY = /^[a-z0-9][a-z0-9/_-]{0,59}$/

describe('every menu page has a guide (D350)', () => {
  it('each menu page is written or still pending, never both', () => {
    const pages = menuPageKeys()
    const missing = pages.filter(k => !texts[k] && !PENDING.includes(k))
    expect(missing).toEqual([])
    expect(PENDING.filter(k => texts[k])).toEqual([])
    expect(PENDING.filter(k => !pages.includes(k))).toEqual([])
    expect(new Set(PENDING).size).toBe(PENDING.length)
  })

  it('every written text is complete in bn and en and has a valid page key', () => {
    for (const [key, g] of Object.entries(texts)) {
      if (key.startsWith('_')) continue
      expect(key).toMatch(KEY)
      for (const f of ['title_bn', 'title_en']) expect(g[f], `${key} ${f}`).toBeTruthy()
      for (const f of ['steps_bn', 'steps_en', 'mistakes_bn', 'mistakes_en']) expect(g[f].length, `${key} ${f}`).toBeGreaterThan(0)
      expect(g.steps_bn.length, `${key} steps`).toBe(g.steps_en.length)
      expect(g.mistakes_bn.length, `${key} mistakes`).toBe(g.mistakes_en.length)
    }
  })

  it('a menu page path finds its guide key; other paths do not', () => {
    expect(guideKeyOf('/admin/students')).toBe('admin/students')
    expect(guideKeyOf('/admin/students/')).toBe('admin/students')
    expect(guideKeyOf('/admin/students/12')).toBeNull()
    expect(guideKeyOf('/super-admin/dashboard')).toBeNull()
  })
})
