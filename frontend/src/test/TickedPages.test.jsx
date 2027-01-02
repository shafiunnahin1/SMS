import { describe, it, expect, vi, beforeEach } from 'vitest'
import { render, fireEvent, act } from '@testing-library/react'
import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import i18n from '../i18n'
import api from '../api/axios'
import { useAuthStore } from '../store/authStore'
import { useInstitutionStore } from '../store/institutionStore'
import { useUiStore } from '../store/uiStore'
import Take from '../pages/attendance/Take'
import Leads from '../pages/leads/Leads'
import AdmissionCycles from '../pages/admission/AdmissionCycles'
import FeeWaivers from '../pages/admin/fees/FeeWaivers'
import FeeLedger from '../pages/admin/fees/FeeLedger'
import Library from '../pages/library/Library'
import Visitors from '../pages/visitor/Visitors'
import Alumni from '../pages/alumni/Alumni'
import OnlineExams from '../pages/online-quiz/OnlineExams'
import AiChat from '../pages/ai/AiChat'
import Risk from '../pages/risk/Risk'
import Reports from '../pages/reports/Reports'
import SmsCenter from '../pages/admin/sms/SmsCenter'
import SmsTemplates from '../pages/admin/sms/SmsTemplates'
import SmsCampaigns from '../pages/admin/sms/SmsCampaigns'
import FeeReminders from '../pages/admin/fees/FeeReminders'
import SmsEmergency from '../pages/admin/sms/SmsEmergency'
import Behavior from '../pages/behavior/Behavior'
import QbPapers from '../pages/qb/QbPapers'
import CoverDesk from '../pages/substitution/CoverDesk'
import TeacherList from '../pages/admin/teachers/TeacherList'
import MarksEntry from '../pages/exams/MarksEntry'
import SmsSettings from '../pages/admin/settings/SmsSettings'
import RollSetup from '../pages/academic/RollSetup'
import QbOmr from '../pages/qb/QbOmr'
import * as Money from '../pages/r3/Money'
import * as Hr from '../pages/r3/Hr'

vi.mock('../features/qb/omrSheet', () => ({ MAX_SHEETS: 5, MAX_BYTES: 1, pdfPages: vi.fn() }))
vi.mock('../api/axios', () => ({ default: { get: vi.fn(), post: vi.fn(), put: vi.fn(), patch: vi.fn(), delete: vi.fn(), request: vi.fn() }, bindAuthStore: () => {} }))

// D353 (3) ONEP.1 (owner 2026-12-24, "fix the remaining pages"): "one page with all the institution's data. View = read only; edit =
// every add / edit / delete button of the admin page". Each page is drawn with the same data for the admin and for a ticked teacher,
// accountant and staff member: with "edit" the controls are the admin's, one by one; with "view" nothing that changes anything stays
// (index.css hides [data-write] on such a page) - READS names what may stay: filters, tabs, prints, opening something, and the
// fields of a settings form that has no save button left.
const d = (data, more = {}) => ({ data, ...more })
const program = { id: 1, name: 'Class 10' }
const COMMON = {
  '/programs': d([program]), '/batches': d([{ id: 3, name: 'A', program }]),
}
const waiver = (id, status, running = false) => ({ id, status, running, basis: 'amount', value: '100.00', period: 'once', student: { id: 7, name: 'Rafi', student_id: 'S-7' }, fee_category: { id: 1, name: 'Session' }, given_by: { id: 2, name: 'Head' } })
const fined = { id: 8, book: { id: 4, title: 'Gitanjali' }, student: { id: 2, name: 'Rafi', student_id: '2501010001' }, due_date: '2026-11-01', status: 'returned', fine_amount: '25.00', fine_paid: false }
const v = (o) => ({ id: 1, visitor_name: 'Karim Uddin', visitor_phone: '01711111111', purpose: 'Admission enquiry', whom_to_meet: 'Principal', department: null, id_type: 'nid', id_number: '1990', badge_no: 'V-07', check_in: '2026-11-21T03:00:00Z', check_out: null, has_photo: false, photo_url: null, ...o })
const rafi = { id: 1, student_id: 7, name: 'Rafi', graduation_year: 2025, last_class: 'Class 10', current_institution: 'BUET', current_profession: 'Student', email: 'r@example.test', phone: '01711111111', address: null, achievements: null, is_verified: false }
const quiz = { id: 7, title: 'Speed quiz', program: 'Class 8', batch: 'A', subject: 'Math', status: 'draft', state: 'draft', start_time: '2026-12-10T10:00:00+06:00', end_time: '2026-12-10T12:00:00+06:00', timed_scoring: true, auto_advance: false, proctor_mode: 'none', questions_count: 1, attempts_count: 0, total_marks: 0, charged_amount: null }
const flag = { id: 9, kind: 'combined', level: 'high', status: 'open', computed_on: '2026-11-14', note: null, batch: { id: 3, name: 'A' }, student: { id: 11, name: 'Rafi', student_id: 'S-1' }, reasons: [] }
const limits = { window_days: 30, attendance_watch: 75, attendance_high: 60, consecutive_absent_high: 3, marks_drop_watch: 15, marks_drop_high: 25, dues_watch: 2, dues_high: 3, notify_parents: false }
const pupil = { id: 7, name: 'Rafi', student_id: '2501010001' }
const entry = (o) => ({ id: 1, type: 'negative', category: 'discipline', title: 'Phone in class', description: null, action_taken: null, date: '2026-11-19', parent_notified: false, reported_by: { id: 50, name: 'Rahim' }, student: pupil, ...o })
const slot = { id: 9, leave_id: 4, version: '3', status: 'unassigned', occurrence_date: '2030-01-06', source_start_time: '09:00', source_end_time: '09:45', subject: 'Bangla', batch: 'A', applicant: 'Karim', original_teacher: 'Karim', substitute: null, source: 'a'.repeat(64), latest_event: 'leave_approved', reason_code: null }
const sms = (id, status) => ({ id, to_phone: `0171100000${id}`, message: `msg ${id}`, status, segments: 1, encoding: 'gsm', fallback_used: false, sent_at: null, event_key: 'fee_paid' })
const cycle = (over = {}) => ({ id: 7, name: 'Class 6 2031', program: { id: 3, name: 'Six' }, seats: 5, apply_from: '2030-01-01', apply_until: '2030-12-31', test_date: null, application_fee: '0.00', status: 'draft', rule: { mode: 'lottery', waiting: 3, min_marks: null, confirm_within_days: 7, publish_names: false }, applications: 0, ...over })
const applicant = (o) => ({ id: 31, name: 'Mitu', phone: '01711000001', application_no: 'A-1', test_roll: null, test_marks: null, list_status: null, paid: true, paid_amount: '0.00', ...o })
const teacher = { id: 4, name: 'Karim', phone: '01711000004', employee_id: 'E-4', designation: 'Teacher', status: 'active' }
const sheet = { exam: { name: 'Half yearly', status: 'draft' }, subject: { name: 'Bangla', full_marks: 100, pass_marks: 33, components: null }, submission: { status: 'draft' },
  rows: [{ student_id: 1, name: 'Rafi', code: 'S-1', result: { id: 11, marks_obtained: '50', grade: 'B' } }, { student_id: 2, name: 'Mitu', code: 'S-2', result: null }] }
const rolls = { weights: [{ exam_group_id: 1, percent: 100 }], applied_at: '2026-11-10T10:00:00Z', locked_at: null, result_sheet_id: null, absent_rule: 'zero', tie_rule: 'old_roll', exam_groups: [{ id: 1, name: 'Yearly', academic_year: 2026 }],
  rows: [{ id: 1, student: { id: 7, student_id: 'S-7', name: 'Rafi' }, score: '80.00', old_roll: 3, current_roll: 1, roll_no: 1 }] }
const omr = { id: 1, code: 'ABC', layout_version: 1, locked_at: null, set_codes: ['A'], fits: true, settings: { title: 'Test', subtitle: '', roll_digits: 6, option_count: 4, option_labels: ['A', 'B', 'C', 'D'], page_size: 'a4', page_orientation: 'portrait', answer_columns: 'auto', question_count: 2,
  info_boxes: { class: { visible: true, digits: 2 }, roll: { visible: true, digits: 6 }, subject: { visible: true, digits: 3 }, set: { visible: true, digits: 1 } }, marking: { question_mark: '1.00', negative_mark_enabled: false, negative_mark: '0.00', multiple_answer_policy: 'wrong' } } }
const scan = { id: 6, status: 'needs_review', roll: '12', set_code: 'A', matched_student_id: null, image_available: false, reasons: [], review_reasons: [], answers: [{ status: 'marked', selected: [0] }, { status: 'marked', selected: [1] }] }
const PAGES = [
  { key: 'attendance', path: '/admin/attendance', el: Take, data: { '/attendance': d({ batch: { id: 3, name: 'A', program: 'Class 10' }, holiday: null, rows: [{ student_id: 7, name: 'Rafi', roll_no: 1, status: null }], saved: { count: 0 } }),
    '/attendance/report': d({ rows: [], grid: { days: [], holidays: [], sections: [] } }) } },   // D403 ATS.2
  { key: 'leads', path: '/admin/leads', el: Leads, data: { '/leads': d([{ id: 5, name: 'Mitu', phone: '01711000001', status: 'new', source: 'walk_in' }], { meta: { follow_up_today: 1 } }), '/leads/referral-summary': d([], { meta: { applications: 0, admitted: 0 } }) } },
  { key: 'admission', path: '/admin/admission', el: AdmissionCycles, data: { '/admission/cycles': d([cycle(), cycle({ id: 8, name: 'Open one', status: 'open', applications: 2 })]), '/admission/fee-cycles': d([cycle({ status: 'open' })]), '/admission/fee-methods': d({ methods: ['cash'], online_available: false }) } },
  { key: 'admission', name: 'admission: the applications of an open cycle', path: '/admin/admission', el: AdmissionCycles, open: ['applications'], data: { '/admission/cycles': d([cycle({ id: 8, status: 'open', applications: 2 })]), '/admission/cycles/8/applications': d([applicant({ paid: false, paid_amount: '0.00' }), applicant({ id: 32, application_no: 'A-2', paid: true, paid_amount: '200.00' })], { meta: { status: 'open', application_fee: '200.00', methods: ['cash'] } }) } },
  { key: 'admission', name: 'admission: the marks of a test', path: '/admin/admission', el: AdmissionCycles, open: ['applications'], data: { '/admission/cycles': d([cycle({ id: 8, status: 'testing', rule: { ...cycle().rule, mode: 'merit' } })]), '/admission/cycles/8/applications': d([applicant({ test_roll: '101' })], { meta: { status: 'testing', application_fee: '0.00', methods: [] } }) } },
  { key: 'admission', name: 'admission: the list of the chosen', path: '/admin/admission', el: AdmissionCycles, open: ['applications'], data: { '/admission/cycles': d([cycle({ id: 8, status: 'listing' })]), '/admission/cycles/8/applications': d([applicant({ list_status: 'selected' }), applicant({ id: 32, application_no: 'A-2', list_status: 'waiting' })], { meta: { status: 'listing', application_fee: '0.00', methods: [] } }) } },
  { key: 'waivers', path: '/admin/fees/waivers', el: FeeWaivers, data: { '/fees/waivers': d([waiver(1, 'pending'), waiver(2, 'approved', true)], { meta: { current_page: 1, last_page: 1 } }) } },
  { key: 'dues', path: '/admin/fees/dues', el: FeeLedger, data: { '/fees/report': d({ month: '2026-12', collected: '100.00', receipts: 1, waived: '0.00', outstanding: '0.00', by_method: [], by_category: [], defaulters: [] }), '/fees/payments': d([], { meta: { current_page: 1, last_page: 1 } }) } },
  { key: 'fee-reminders', path: '/admin/fees/reminders', el: FeeReminders, open: ['open-1'], adminOnly: ['button auto-edit', 'button unchoose-3'],   // D377 (8): the automatic settings are the admin's own
     data: { '/fees/reminders': d({ options: { days: 2, max_days: 7, sms: true },
    reminders: [{ id: 1, students: 2, sms: 'unseen', status: 'scheduled', rest_open: true, sent: 0, failed: 0, recipients: 0, scheduled_at: '2026-12-28T04:00:00Z', created_at: '2026-12-26T04:00:00Z' }] }, { meta: { page: 1, last_page: 1 } }),
    '/fees/reminders/settings': d({ settings: { on: true, days: [5], hour: 9, who: 'all', sms: true, sms_days: 2 }, next_at: '2027-01-05T03:00:00Z', chosen: [{ id: 3, name: 'Rafi', choice: 'exclude' }] }),
    '/fees/reminders/1/report': d({ told: 1, seen: 0, cost: '0.00', rows: [] }), '/fees/reminders/1/people': d([], { meta: { page: 1, last_page: 1 } }), '/programs': d([]), '/batches': d([]) } },
  { key: 'library', path: '/admin/library', el: Library, data: { '/library/books': d([{ id: 4, title: 'Gitanjali', author: 'Tagore', isbn: null, category: 'Poetry', shelf_location: 'A1', total_copies: 2, available_copies: 1, published_year: null }], { meta: { categories: ['Poetry'] } }), '/library/overdue': d([fined]), '/library/settings': d({ loan_days: 14, fine_per_day: '5.00', max_books: 2 }) } },
  { key: 'visitors', path: '/admin/visitors', el: Visitors, data: { '/visitors': d({ date: '2026-11-21', inside: [v({})], left: [v({ id: 2, visitor_name: 'Rahima', check_out: '2026-11-21T04:00:00Z' })] }), '/visitors/today': d({ date: '2026-11-21', inside: [v({})], left: [v({ id: 2, visitor_name: 'Rahima', check_out: '2026-11-21T04:00:00Z' })] }), '/visitors/report': d({ from: '2026-11-21', to: '2026-11-21', total: 2, per_day: {}, per_purpose: {}, entries: [v({})] }) } },
  { key: 'alumni', path: '/admin/alumni', el: Alumni, data: { '/alumni': d([rafi]), '/alumni/candidates': d([{ id: 8, name: 'Nila', student_id: '2501010002', last_class: 'Class 10', status: 'completed', graduation_year: 2026 }]), '/alumni/stats': d({ total: 1, years: [{ year: 2025, total: 1, verified: 0 }] }), '/alumni/settings': d({ directory: false }) } },
  { key: 'quiz', path: '/admin/quiz', el: OnlineExams, data: { '/online-exams': d([quiz, { ...quiz, id: 8, status: 'published', state: 'ended', attempts_count: 2 }, { ...quiz, id: 9, title: 'Gone', deleted_at: '2026-12-01T00:00:00Z', status: 'deleted', state: 'deleted' }]), '/online-exams/options': d({ programs: [{ id: 1, name: 'Class 8' }], batches: [{ id: 2, name: 'A', program_id: 1 }], subjects: [{ id: 3, name: 'Math', program_id: 1 }] }) } },
  { key: 'quiz', name: 'quiz: the questions of an exam', path: '/admin/quiz', el: OnlineExams, open: ['questions'], data: { '/online-exams': d([quiz]), '/online-exams/7/questions': d([{ id: 1, type: 'mcq', question: '2 + 2 = ?', options: ['3', '4'], correct_answer: 'B', marks: '1.00', min_marks: null, time_limit_seconds: null }]) } },
  { key: 'quiz', name: 'quiz: the results of an exam', path: '/admin/quiz', el: OnlineExams, open: ['results', 'attempt'], data: { '/online-exams': d([{ ...quiz, status: 'published', state: 'ended', attempts_count: 1 }]), '/online-exams/7/results': d({ sat: 1, total_marks: '1.00', students: [{ student_id: 7, attempt_id: 3, name: 'Rafi', rank: 1, score: '1.00', percentage: 100, status: 'submitted', to_mark: 0, exits: 0 }] }), '/exam-attempts/3': d({ name: 'Rafi', score: '1.00', status: 'submitted', proctor_mode: 'photo', recordings_count: 1, proctor_events: [], answers: [{ id: 5, type: 'short_answer', question: 'Why?', answer: 'Because', correct_answer: 'Because', got: null, marks: '1.00', marked: false }] }) } },
  { key: 'quiz', name: 'quiz: a cancelled attempt', path: '/admin/quiz', el: OnlineExams, open: ['results', 'attempt'], data: { '/online-exams': d([{ ...quiz, status: 'published', state: 'ended', attempts_count: 1 }]), '/online-exams/7/results': d({ sat: 1, total_marks: '1.00', students: [{ student_id: 7, attempt_id: 3, name: 'Rafi', rank: null, score: null, percentage: null, status: 'cancelled', to_mark: 0, exits: 4 }] }), '/exam-attempts/3': d({ name: 'Rafi', score: null, status: 'cancelled', cancel_reason: 'Left', proctor_mode: 'none', recordings_count: 0, proctor_events: [], answers: [] }) } },
  { key: 'ai', path: '/admin/ai', el: AiChat, data: { '/ai/settings': d({ send_to_review: true }), '/ai/conversations': d([{ id: 1, title: 'Photosynthesis' }]) } },
  { key: 'risk', path: '/admin/risk', el: Risk, data: { '/risk/flags': d([flag]), '/risk/settings': d(limits) } },
  { key: 'reports', path: '/admin/reports', el: Reports },
  { key: 'sms', path: '/admin/sms', el: SmsCenter, data: { '/sms-logs': d([sms(1, 'pending'), sms(2, 'sent')], { meta: { next_cursor: null } }), '/subscription/sms-credits': d({ balance: '10.00', spent_this_month: '0.00', sent_this_month: 0, rate: '0.25', transactions: [] }) } },
  { key: 'sms-templates', path: '/admin/sms/templates', el: SmsTemplates, open: ['text-absent_alert', 'text-own_a'], data: { '/sms/templates': d({ locales: ['bn', 'en'], modes: { attendance_absent: 'auto' }, own_words: [{ word: 'due_amount', label: 'Due amount' }], own_categories: ['promotional', 'emergency'],
    own: [{ code: 'own_a', name: 'Camp', category: 'promotional', is_active: true, body: { bn: 'x' } }],
    system: [{ code: 'absent_alert', name: 'Absence', event: 'attendance_absent', words: [{ word: 'date', label: 'Date' }], required: ['date'], body: { bn: { text: 'a {date}', original: 'b {date}', changed: true }, en: { text: 'c {date}', original: 'c {date}', changed: false } } }] }) } },
  { key: 'sms-campaigns', path: '/admin/sms/campaigns', el: SmsCampaigns, open: ['open-1', 'open-2'], data: { '/sms/campaigns': d({ options: { locale: 'bn', audiences: [], templates: [] },
    campaigns: [{ id: 1, title: 'Draft', body: 'x', audience: { type: 'staff' }, audience_label: 'Staff', status: 'draft' }, { id: 2, title: 'Running', body: 'x', audience: { type: 'staff' }, audience_label: 'Staff', status: 'sending', sent: 1, failed: 0, recipients: 2, scheduled_at: '2026-12-01T05:00:00Z' }] }), '/sms/campaigns/2/report': d({ rows: [], cost: '0.00' }) } },
  { key: 'emergency', path: '/admin/sms/emergency', el: SmsEmergency, open: ['open-1'], data: { '/sms/emergency': d({ options: { locale: 'bn', words: [], audiences: [], templates: [] },
    campaigns: [{ id: 1, title: 'Closed', body: 'x', audience: { type: 'staff' }, audience_label: 'Staff', status: 'done', sent: 1, failed: 0, recipients: 1, scheduled_at: '2026-12-01T05:00:00Z' }] }), '/sms/emergency/1/report': d({ rows: [], cost: '0.00', all_clear: { sent_at: null, recipients: 1, cost: '0.40' } }) } },
  { key: 'behavior', name: 'behavior: one student', open: ['find'], path: '/admin/behavior', el: Behavior, data: { '/behavior': d([entry({})]), '/behavior/find': d(pupil), '/students/7/behavior': d({ student: pupil, summary: { positive: 1, negative: 1, neutral: 0 }, entries: [entry({})] }) } },
  { key: 'qb-papers', path: '/admin/question-bank/papers', el: QbPapers, data: { '/question-bank/paper-folders': d([{ id: 1, parent_id: null, name: 'Exam', papers: 1 }]), '/question-bank/papers': d([{ id: 9, title: 'Draft paper', status: 'draft', total_marks: '10.00', qb_paper_folder_id: null }, { id: 10, title: 'Final paper', status: 'final', total_marks: '20.00', qb_paper_folder_id: null }]) } },
  { key: 'substitution', path: '/admin/academic/substitutions', el: CoverDesk, data: { '/hr/substitution-slots': d({ total: 1, slots: [slot] }), '/hr/leaves/4/substitution-slots/9/candidates': d([{ id: 7, name: 'Free teacher' }]) } },
  { key: 'cashbook', path: '/admin/fees/cashbook', el: Money.CashBook, data: { '/cashbook/ledger': d({ from: '2026-12-24', to: '2026-12-24', heads: { income: [], expense: [] }, income: { previous: '0.00', total: '0.00', closing: '0.00', days: [] }, expense: { previous: '0.00', total: '0.00', closing: '0.00', days: [] } }), '/cashbook/periods': d({ periods: [{ id: 4, period_start: null, closed_on: '2025-12-31', direction: 'deposit', settlement: '700.00', account_name: 'Bank', voucher_id: 9, reopened: false }], open_from: '2026-01-01', accounting: true, accounts: { bank: [{ code: '1200', name: 'Bank' }], other: [] }, preview: { income_total: '1000.00', expense_total: '300.00', cash: '700.00', settlement: '700.00', direction: 'deposit' } }), '/cashbook': d({ status: 'closed', opening_cash: '0.00', cash_in: '0.00', cash_out: '0.00', expected_closing: '0.00', counted_cash: '0.00', difference: '0.00', methods: [], history: [] }) } },
  { key: 'cashbook', name: 'cashbook: an open day', path: '/admin/fees/cashbook', el: Money.CashBook, data: { '/cashbook/ledger': d({ from: '2026-12-24', to: '2026-12-24', heads: { income: [], expense: [] }, income: { previous: '0.00', total: '0.00', closing: '0.00', days: [] }, expense: { previous: '0.00', total: '0.00', closing: '0.00', days: [] } }), '/cashbook': d({ status: 'open', methods: [], history: [] }) } },
  { key: 'teachers', path: '/admin/teachers', el: TeacherList, data: { '/teachers': d([teacher], { meta: { current_page: 1, last_page: 1, total: 1 } }) } },
  { key: 'exams', name: 'exams: the marks of a subject', path: '/admin/exams/3/entry/7', route: '/admin/exams/:examId/entry/:subjectId', el: MarksEntry, data: { '/exams/3/subjects/7/entry': d(sheet) } },
  { key: 'sms-sender', path: '/admin/settings/sms', el: SmsSettings, data: { '/admin/settings/alarm': d({ enabled: true, weekly_set: true }), '/admin/settings/sms-sender': d({ universal_enabled: true, own_enabled: false, sender_id: 'SCHOOL', api_key_set: true, api_key_hint: '1234', effective: 'universal', universal_sender: 'X', rate: '0.25' }), '/admin/settings/sms-events': d({ events: { fee_paid: 'auto' }, defaults: {}, transactional: [] }), '/admin/settings/push': d({ enabled: true, ready: true, events: { fee_paid: true } }) } },
  { key: 'roll-setup', path: '/admin/academic/roll-setup', el: RollSetup, open: ['class'], data: { '/academic/years': d([{ id: 9, name: '2027', start_date: '2099-01-01', end_date: '2099-12-31', is_current: false }]), '/academic/years/9/roll-setup': d(rolls), '/academic/years/9/result-sheets': d([{ id: 31, name: 'Final', version: 1, program: 'Class 10' }]) } },
  { key: 'qb-papers', name: 'qb-papers: an answer sheet form being made', path: '/admin/question-bank/papers/9/omr', route: '/admin/question-bank/papers/:id/omr', el: QbOmr, data: { '/question-bank/papers/9': d({ id: 9, title: 'Test', sections: [] }), '/question-bank/papers/9/omr-form': d(omr), '/question-bank/papers/9/omr-form/scans': d([scan], { meta: { last_page: 1 } }) } },
  { key: 'qb-papers', name: 'qb-papers: the scanned answer sheets', path: '/admin/question-bank/papers/9/omr', route: '/admin/question-bank/papers/:id/omr', el: QbOmr, data: { '/question-bank/papers/9': d({ id: 9, title: 'Test', sections: [] }), '/question-bank/papers/9/omr-form': d({ ...omr, locked_at: '2026-12-01' }), '/question-bank/papers/9/omr-form/scans': d([scan], { meta: { last_page: 1 } }) } },
  { key: 'hr-salaries', path: '/admin/hr/salary-setup', el: Hr.SalarySetup, data: { '/hr/salary-setup': d({ approver: true, components: [{ id: 1, code: 'house_rent', name: { en: 'House rent' }, type: 'earning', calc: 'percent_basic' }],
    rows: [{ payee_type: 'staff', payee_id: 7, name: 'Karim', own: false, state: 'none', lines: [] }, { payee_type: 'staff', payee_id: 8, name: 'Salam', own: false, state: 'proposed', revision_id: 21, basic: '1.00', gross: '1.00', effective_from: '2027-01-01', lines: [] }] }) } },
  { key: 'late-days', path: '/admin/hr/late-days', el: Hr.LateDays, data: { '/teacher-attendance/late': d([{ id: 1, type: 'staff', name: 'Karim', date: '2099-01-03', check_in: '09:40', excused: false, own: false, closed: false }, { id: 2, type: 'staff', name: 'Salam', date: '2099-01-03', check_in: '09:40', excused: true, reason: 'Rain', own: false, closed: false }]) } },
  { key: 'hr-components', path: '/admin/hr/components', el: Hr.Components, data: { '/hr/salary-components': d([{ id: 1, code: 'BASIC', name: { en: 'Basic' }, type: 'earning', calc: 'fixed', is_active: true }]) } },
  { key: 'hr-increments', path: '/admin/hr/increments', el: Hr.Increments, data: { '/hr/revisions': d([{ id: 1, kind: 'increment', status: 'proposed', payee_type: 'staff', payee_id: 2, payee_name: 'S', basic_old: '1.00', basic_new: '2.00', effective_from: '2027-01-01' }]) } },
  { key: 'leave', path: '/admin/hr/leave', el: Hr.Leave, data: { '/hr/leaves': d([{ id: 1, name: 'S', leave_type: 'Casual', from_date: '2099-01-01', to_date: '2099-01-01', status: 'pending' }]), '/hr/leave-types': d([{ id: 1, name: 'Casual', max_days_per_year: 10, is_paid: true }]) } },
  { key: 'hr-payroll', path: '/admin/hr/payroll', el: Hr.Payroll, data: { '/hr/payroll-runs': d([{ id: 1, month: '2026-12', status: 'draft', gross_total: '0.00', net_total: '0.00' }, { id: 2, month: '2026-11', status: 'approved' }]) } },
]

const READS = {
  attendance: ['button Download PDF', 'button Print', 'field Date', 'field Month', 'field batch', 'field report-whole', 'field setStatus (off)', 'field st-7 (off)'],
  leads: ['field From', 'field Referrer', 'field Status', 'field To'],
  admission: ['button applications', 'link Public record /admission?transparency=8'],
  'admission: the applications of an open cycle': ['button Close', 'button JPG', 'button PDF', 'button Print', 'button Share', 'button applications', 'link Public record /admission?transparency=8'],
  'admission: the marks of a test': ['button Close', 'button JPG', 'button PDF', 'button Print', 'button Share', 'button applications', 'link Public record /admission?transparency=8'],
  'admission: the list of the chosen': ['button Close', 'button JPG', 'button PDF', 'button Print', 'button Share', 'button applications', 'link Public record /admission?transparency=8'],
  waivers: ['button Rafi S-7Fee category:SessionValue:৳100', 'field Given by', 'field Status'],
  dues: ['field Month'],
  library: ['field category', 'field fine_per_day (off)', 'field loan_days (off)', 'field q'],
  visitors: ['button print', 'field from', 'field q', 'field to'],
  alumni: ['field directory (off)', 'field q', 'field year'],
  quiz: ['button questions', 'button results'],
  'quiz: the questions of an exam': ['button Back to the list', 'button questions'],
  'quiz: the results of an exam': ['button Back to the list', 'button Close', 'button Rafi', 'button print', 'button questions', 'button recordings', 'button results'],
  'quiz: a cancelled attempt': ['button Back to the list', 'button Close', 'button Rafi', 'button print', 'button questions', 'button results'],
  ai: ['button Photosynthesis', 'button back'],
  risk: ['field attendance_high (off)', 'field attendance_watch (off)', 'field consecutive_absent_high (off)', 'field dues_high (off)', 'field dues_watch (off)', 'field level', 'field marks_drop_high (off)', 'field marks_drop_watch (off)', 'field notify_parents (off)', 'field window_days (off)'],
  reports: ['button pdf', 'button pdf (off)', 'button xlsx', 'button xlsx (off)', 'field Month', 'field batch', 'field program'],
  sms: ['field Status'],
  'sms-templates': ['button English', 'button text-absent_alert', 'button text-own_a', 'button বাংলা', 'field body_bn (read only)', 'field category (off)', 'field is_active (off)', 'field name (read only)'],
  'sms-campaigns': ['button open-1', 'button open-2', 'field report_status'],
  'fee-reminders': ['button auto-cost', 'button open-1', 'button show-dues', 'field min', 'field program', 'field seen'],
  emergency: ['button open-1', 'field report_status'],
  'behavior: one student': ['button find', 'field student_code', 'field type_filter'],
  'qb-papers': ['button Question papers', 'button open-folder', 'button open-paper'],
  substitution: ['button All periods of this leave', 'field From', 'field Show', 'field To'],
  teachers: ['button KarimEmployee ID:E-4Mobile:01711000004'],
  'exams: the marks of a subject': ['field Absent (off)', 'field Mitu Marks (read only)', 'field Rafi Marks (read only)'],
  'sms-sender': ['button balance-refresh', 'field alarm_enabled (off)', 'field api_key', 'field fee_paid (off)', 'field own_enabled', 'field push_enabled (off)', 'field push_fee_paid (off)', 'field sender_id', 'field universal_enabled'],
  'roll-setup': ['button 1Name:Rafi S-7Merit score:80.00', 'button PDF', 'field Academic year', 'field Exam', 'field If an exam was missed', 'field If scores are equal', 'field Percent', 'field Roll by hand Rafi', 'field Rolls from the result sheet (off)', 'field program'],
  'qb-papers: an answer sheet form being made': [],
  'qb-papers: the scanned answer sheets': ['button #6Roll: 12—Needs review', 'button Print', 'button csv'],
  cashbook: ['button JPG', 'button PDF', 'button Print', 'button Share', 'field Close date', 'field From', 'field To'],
  'cashbook: an open day': ['button JPG', 'button PDF', 'button Print', 'button Share', 'field Close date', 'field From', 'field To'],
  'hr-salaries': [],
  'late-days': ['field Month'],
  'hr-components': ['button BASICName:BasicType:Earning'],
  'hr-increments': ['button SPerson type:StaffEffective from:2027-01-01'],
  'hr-payroll': ['button 2026-11Type:—Title:—', 'button 2026-12Type:—Title:—', 'button Register', 'button items'],
  leave: ['button Application (PDF)', 'button CasualMost days a year:10Paid leave:Yes', 'button SType:CasualFrom:2099-01-01', 'button balance'],
}

const CONTROLS = 'button, a[href], input, select, textarea'
/** one control in words: its kind, its action (or name, or text), its address for a link, and whether it is switched off, read only or in a locked form */
const words = (e) => {
  const kind = e.tagName === 'A' ? 'link' : e.getAttribute('role') === 'tab' ? 'tab' : e.tagName === 'BUTTON' ? 'button' : 'field'
  const name = e.getAttribute('data-action') ?? e.getAttribute('name') ?? e.getAttribute('data-field') ?? (e.getAttribute('aria-label') || e.labels?.[0]?.textContent || e.textContent.trim() || e.type)
  return `${kind} ${name}${kind === 'link' ? ` ${e.getAttribute('href')}` : ''}${e.closest('fieldset[disabled]') ? ' (locked)' : e.disabled ? ' (off)' : e.readOnly ? ' (read only)' : ''}`
}
const ADMIN = { id: 1, role: 'admin' }
const ticked = (role, key, level) => ({ id: 5, role, admin_pages: [key], admin_page_access: { [key]: level } })
const PEOPLE = ['teacher', 'accountant', 'institution_staff']

/** the page as this person sees it: every control on it, then on each of its tabs (or after the clicks of `open`) */
async function controls(page, user, kept = () => true) {
  api.get.mockImplementation((u) => Promise.resolve({ data: page.data?.[u] ?? COMMON[u] ?? { data: [] } }))
  useAuthStore.setState({ role: user.role, user })
  const client = new QueryClient({ defaultOptions: { queries: { retry: false } } })
  const { container, unmount } = render(<QueryClientProvider client={client}><MemoryRouter initialEntries={[page.path]}><Routes><Route path={page.route ?? '*'} element={<page.el />} /></Routes></MemoryRouter></QueryClientProvider>)
  // each `act` draws what has arrived; a part drawn then may ask for its own data, so it ends when it has been quiet twice. A skeleton
  // still on the page is not quiet either: on a slow machine the answer is in before the page has drawn it (at most a second of that)
  const busy = (round) => client.isFetching() || (round < 100 && container.querySelector('[aria-busy="true"]'))
  const settle = async () => { for (let calm = 0, round = 0; calm < 2; calm = busy(++round) ? 0 : calm + 1) await act(() => new Promise(r => setTimeout(r, 10))) }
  await settle()
  const seen = () => [...container.querySelectorAll(CONTROLS)].filter(kept).map(words)
  const all = seen()
  for (const step of page.open ?? []) {
    if (step === 'find') fireEvent.change(container.querySelector('[name=student_code]'), { target: { value: '2501010001' } })
    if (step === 'class') fireEvent.change(container.querySelectorAll('select')[1], { target: { value: '1' } })
    else fireEvent.click(container.querySelector(step === 'attempt' ? '[data-attempt]' : `[data-action="${step}"]`))
    await settle()
    all.push(...seen())
  }
  if (!page.open) for (let i = 1; i < container.querySelectorAll('[role=tab]').length; i++) {
    fireEvent.click(container.querySelectorAll('[role=tab]')[i])
    await settle()
    all.push(...seen())
  }
  unmount()
  return all
}

describe('a page ticked for a teacher, an accountant or a staff member (D353)', () => {
  beforeEach(() => {
    i18n.changeLanguage('en')
    useUiStore.setState({ addToast: () => {}, openConfirm: () => {} })
  })

  it.each(PAGES.map(p => [p.name ?? p.key, p]))('%s', async (name, page) => {
    useInstitutionStore.setState({ modules: [page.key, 'fees', 'students', 'sms'], roles: ['admin', 'teacher', 'accountant'], settings: {}, institution: { institution_type: 'school' } })
    await controls(page, ADMIN)   // the first drawing loads the parts that a page fetches on demand
    const admin = await controls(page, ADMIN)
    expect(admin.length).toBeGreaterThan(0)
    expect(admin).toEqual(expect.arrayContaining(page.adminOnly ?? []))
    for (const role of PEOPLE) {
      expect(await controls(page, ticked(role, page.key, 'edit')), `${role}, edit`).toEqual(admin.filter(c => !page.adminOnly?.includes(c)))
      const left = await controls(page, ticked(role, page.key, 'view'), e => !e.closest('[data-write]'))
      expect([...new Set(left)].filter(c => !c.startsWith('tab ') && !c.endsWith('(locked)')).sort(), `${role}, view`).toEqual(READS[name])
    }
  }, 30000)
})
