// src/nav/menu.js  (data only - no JSX, no colours)
// The MENU below is copied VERBATIM from docs/AUTHORIZATION.md "Role-Based Navigation — Authoritative Menu Data" (Revision 7). Do not edit it here.
const it = (key, path, label, extra = {}) => ({ key, path, label, ...extra })

// (R16) hide what this build has not shipped. `since` = the first release that contains the screen; the build's release comes from GET /bootstrap -> release.id.
// Items that name a `module` are already hidden by ModuleGate (config/release.php); `since` is for screens that sit inside a shipped module or have no module key.
const ORDER = ['R1', 'R1.1', 'R2', 'R3', 'R4', 'R5', 'R6', 'R7']
export const shipped = (since, current) => !since || ORDER.indexOf(since) <= ORDER.indexOf(current)

export const MENU = {
  admin: [
    it('dashboard', '/admin/dashboard', 'ড্যাশবোর্ড', { icon: 'LayoutDashboard', primary: true }),
    it('profile', '/admin/profile', 'আমার প্রোফাইল', { since: 'R3', icon: 'UserRound' }),   // D292 PRF.1
    // D285 (5) MNU.1: every menu in one order - Registration, Attendance, Class and teaching, Exams and results, Fees and accounts,
    // Communication, Staff and salary, Campus, Specialised; then reports and settings
    { key: 'registration', label: 'নিবন্ধন', icon: 'Users', children: [
      it('students',  '/admin/students',  'ছাত্রছাত্রী', { icon: 'Users', module: 'students', primary: true }),
      it('teachers',  '/admin/teachers',  'শিক্ষক', { icon: 'GraduationCap', roleNeeds: 'teacher' }),
      // D311 MNU.3: officer accounts and staff are registered here too
      it('staff-accounts', '/admin/staff', 'কর্মকর্তা অ্যাকাউন্ট', { since: 'R3', department_admin: true, tab: 'people' }),
      it('hr-staff',      '/admin/hr/staff',             'কর্মচারী', { module: 'hr_payroll', tab: 'people' }),
      it('leads',      '/admin/leads',      'ভর্তি-আবেদন', { icon: 'UserPlus', module: 'leads', tab: 'admission' }),
      it('admission',  '/admin/admission',  'ভর্তি-চক্র (পরীক্ষা/তালিকা/লটারি)', { icon: 'ClipboardList', module: 'admission_cycle', tab: 'admission' }),
      it('id-cards',   '/admin/students/id-cards', 'আইডি কার্ড', { icon: 'IdCard', module: 'id_cards', tab: 'cards' }),
      it('certificates', '/admin/certificates', 'সনদ', { module: 'certificates', tab: 'cards' }),
      it('alumni', '/admin/alumni', 'প্রাক্তন শিক্ষার্থী', { module: 'alumni' }),
    ]},
    { key: 'attendance-group', label: 'উপস্থিতি', icon: 'CalendarCheck', children: [
      it('attendance', '/admin/attendance', 'উপস্থিতি', { icon: 'CalendarCheck', module: 'attendance', tab: 'attendance', tabLabel: 'দিনের হাজিরা' }),
      it('period-att', '/admin/attendance/periods', 'Period হাজিরা', { icon: 'ListChecks', module: 'period_attendance', tab: 'attendance', tabLabel: 'পিরিয়ড হাজিরা' }),
      it('student-leave','/admin/leave/students','ছাত্রের ছুটি', { icon: 'CalendarOff', module: 'student_leave' }),
      it('devices','/admin/devices','উপস্থিতি-ডিভাইস (RFID/QR)', { module: 'attendance_devices' }),
    ]},
    { key: 'academic', label: 'ক্লাস ও পাঠদান', icon: 'Layers', children: [
      it('programs', '/admin/academic/programs', { term: 'programs' }, { hideWhen: s => s.use_programs === false }),
      it('batches',  '/admin/batches',           { term: 'batches' }, { module: 'enrollments', primary: true }),
      it('year-end', '/admin/academic/year-end', 'বছর শেষ ও নতুন শিক্ষাবর্ষ', { icon: 'CalendarPlus', onlyTypes: ['school', 'college'], tab: 'year-end' }),   // D348 YE.3: one item for the year-end steps
      it('next-year', '/admin/academic/next-year', 'পরের শিক্ষাবর্ষ', { onlyTypes: ['school', 'college'], navHidden: true }),   // D300 AY.2: school / college only (sections need years)
      it('roll-setup', '/admin/academic/roll-setup', 'নতুন রোল তৈরি', { onlyTypes: ['school', 'college'], navHidden: true }),   // D300 AY.3
      it('year-sections', '/admin/academic/year-sections', 'পুরো শ্রেণি ও শাখা', { onlyTypes: ['school', 'college'] }),   // D306 AY.4; D399 YR.2: always in the menu
      it('subjects', '/admin/academic/subjects', 'বিষয়'),
      it('routine',  '/admin/academic/routine',  'রুটিন', { module: 'routine', tab: 'routine' }),
      it('substitution','/admin/academic/substitutions','বদলি শিক্ষক', { module: 'substitution', tab: 'routine' }),
      it('calendar', '/admin/academic/calendar', 'একাডেমিক ক্যালেন্ডার', { module: 'academic_calendar' }),
      it('syllabus', '/admin/academic/syllabus', 'সিলেবাস ও পাঠ-পরিকল্পনা', { module: 'syllabus', tab: 'syllabus' }),
      it('homework', '/admin/homework', 'হোমওয়ার্ক', { module: 'homework', tab: 'syllabus' }),
      it('online-class', '/admin/online-class', 'অনলাইন ক্লাস', { module: 'online_class' }),
      it('promotion','/admin/academic/promotion','প্রমোশন ও TC', { module: 'promotion_tc', tab: 'year-end' }),
    ]},
    // D158 (1): one "পরীক্ষা" group (like the fee group) - every exam/result item and every question-bank item
    { key: 'exam-group', label: 'পরীক্ষা ও ফলাফল', icon: 'FileText', children: [
      it('exams',      '/admin/exams',      'পরীক্ষা ও ফলাফল', { icon: 'FileText', module: 'exams' }),
      it('question-bank','/admin/question-bank','প্রশ্নব্যাংক', { icon: 'Library', module: 'question_bank', tab: 'qb' }),
      it('ai','/admin/ai','AI সহকারী', { icon: 'MessageCircle', module: 'ai_assistant' }),   // D164 AI-P1.3
      it('qb-papers','/admin/question-bank/papers','প্রশ্নপত্র', { icon: 'FileText', module: 'question_bank', tab: 'qb' }),
      it('study-materials','/admin/study-materials','শিক্ষা-উপকরণ', { icon: 'Folder', module: 'question_bank' }),
      it('qb-spending','/admin/question-bank/spending','প্রশ্নব্যাংকের খরচ', { icon: 'Wallet', module: 'question_bank', tab: 'qb' }),
      it('qb-comments','/admin/question-bank/comments','প্রশ্নের মন্তব্য', { icon: 'MessageCircle', module: 'question_bank', tab: 'qb' }),   // D387 QBL.3
      it('admit-cards','/admin/exams/admit-cards','প্রবেশপত্র', { icon: 'IdCard', module: 'admit_card' }),
      it('merit-list','/admin/exams/merit-list','মেধা তালিকা', { icon: 'Medal', module: 'merit_list', tab: 'results' }),
      it('result-sheets','/admin/exams/result-sheets','ফাইনাল ফলাফল ও Tabulation', { icon: 'Trophy', module: 'result_sheets', tab: 'results' }),
      it('quiz', '/admin/quiz', 'অনলাইন পরীক্ষা', { module: 'online_quiz' }),
    ]},
    { key: 'fees', label: 'ফি ও হিসাব', icon: 'Wallet', children: [
      it('collect',     '/admin/fees/collect',     'ফি আদায়', { module: 'fees', primary: true }),
      it('dues',        '/admin/fees/dues',        'বকেয়া', { module: 'fees', tab: 'fee-records' }),
      it('fee-reminders','/admin/fees/reminders', 'বকেয়ার রিমাইন্ডার', { module: 'fees', tab: 'fee-records' }),   // D377 DUE.1
      it('receipts',    '/admin/fees/receipts',    'রসিদ', { icon: 'Receipt', module: 'fees', tab: 'fee-records' }),   // D325 RCT.2
      it('installments','/admin/fees/installments', 'কিস্তি', { module: 'fee_installment', tab: 'fee-records' }),   // D211 INST.2
      it('categories',  '/admin/fees/categories',  'ফি-র খাত', { module: 'fees' }),
      it('waivers',     '/admin/fees/waivers',     'ছাড় ও মওকুফ', { module: 'fees', since: 'R2', tab: 'relief' }),   // D275 ADF.4: the page
      it('online',      '/admin/payments',         'অনলাইন পেমেন্ট', { module: 'online_payment' }),
      it('refunds',    '/admin/fees/refunds',    'রিফান্ড', { module: 'fees', since: 'R3', tab: 'relief' }),
      it('scholarships', '/admin/scholarships', 'বৃত্তি', { module: 'scholarships', tab: 'relief' }),
      it('expenses',   '/admin/expenses',   'আয়-ব্যয়', { icon: 'Receipt', module: 'expenses' }),
      it('cashbook',   '/admin/fees/cashbook',   'ক্যাশবুক',  { module: 'cashbook' }),
      it('teacher_payouts', '/admin/teacher-payouts', 'শিক্ষকের পারিশ্রমিক', { icon: 'Banknote', module: 'teacher_payouts' }),   // D223 TPO.2
      it('payouts',    '/admin/teacher-payouts', 'শিক্ষক পেমেন্ট', { icon: 'Banknote', module: 'teacher_payouts' }),   // D360 MENU.1: the same page as the line above, so foldTabs shows it once
      it('acc-vouchers', '/admin/accounting/vouchers', 'ভাউচার', { module: 'accounting', tab: 'accounting' }),
      it('acc-accounts', '/admin/accounting/accounts', 'অ্যাকাউন্ট-চার্ট', { module: 'accounting', tab: 'accounting' }),
      it('acc-budgets',  '/admin/accounting/budgets',  'বাজেট', { module: 'accounting', tab: 'accounting' }),
      it('acc-bank',     '/admin/accounting/bank',     'ব্যাংক মিলান', { module: 'accounting', tab: 'accounting' }),
      it('acc-reports',  '/admin/accounting/reports',  'হিসাব-রিপোর্ট', { module: 'accounting', tab: 'accounting' }),
    ]},
    { key: 'communication', label: 'যোগাযোগ', icon: 'Megaphone', children: [
      it('notices', '/admin/notices', 'নোটিশ', { icon: 'Megaphone', module: 'notices', tab: 'notice-letter' }),
      it('letters', '/admin/letters', 'অফিসিয়াল চিঠি', { icon: 'FileText', module: 'notices', tab: 'notice-letter' }),   // D210 LTR.1
      it('sms',     '/admin/sms',     'SMS', { icon: 'MessageSquare', module: 'sms', tab: 'sms-all' }),
      it('sms-templates', '/admin/sms/templates', 'SMS টেমপ্লেট', { module: 'sms', tab: 'sms-all' }),
      it('sms-campaigns', '/admin/sms/campaigns', 'SMS ক্যাম্পেইন', { module: 'sms', tab: 'sms-all' }),
      it('emergency', '/admin/sms/emergency', 'জরুরি বার্তা', { icon: 'Siren', module: 'sms', tab: 'sms-all' }),
      it('meetings', '/admin/meetings', 'অভিভাবক সভা', { module: 'parent_meeting' }),
      it('events', '/admin/events', 'ইভেন্ট', { module: 'events' }),
    ]},
    { key: 'hr', label: 'কর্মচারী ও বেতন', icon: 'Briefcase', children: [
      it('people-access', '/admin/access', 'ব্যক্তির দায়িত্ব', { since: 'R3', tab: 'duty' }),   // D205 PERM.3
      it('handover', '/admin/handover', 'অ্যাডমিন হস্তান্তর', { since: 'R3', tab: 'duty' }),   // D287 ADH.1
      it('hr-salaries',   '/admin/hr/salary-setup',      'বেতন বসানো', { module: 'hr_payroll', tab: 'salary-setup' }),   // D400 PRL.1
      it('hr-components', '/admin/hr/salary-components', 'বেতন-উপাদান', { module: 'hr_payroll', tab: 'salary-setup' }),
      it('hr-revisions',  '/admin/hr/revisions',         'ইনক্রিমেন্ট ও পরিবর্তন', { module: 'hr_payroll', tab: 'salary-setup' }),
      it('hr-increments', '/admin/hr/increments',        'বাৎসরিক ইনক্রিমেন্ট', { module: 'hr_payroll', tab: 'salary-setup' }),
      it('hr-payroll',    '/admin/hr/payroll',           'বেতন প্রদান (Payroll)', { module: 'hr_payroll', tab: 'payroll' }),
      it('hr-bonus',      '/admin/hr/bonus',             'বোনাস', { module: 'hr_payroll', tab: 'payroll' }),
      it('hr-adjustments','/admin/hr/adjustments',       'সমন্বয় (জরিমানা/ওভারটাইম)', { module: 'hr_payroll', tab: 'payroll' }),
      it('hr-advances',   '/admin/hr/advances',          'অগ্রিম ও ঋণ', { module: 'hr_payroll', tab: 'payroll' }),
      it('hr-reports',    '/admin/hr/reports',           'বেতন-রিপোর্ট', { module: 'hr_payroll', tab: 'payroll' }),
      it('hr-pf',         '/admin/hr/pf',                'ভবিষ্যৎ তহবিল', { module: 'hr_payroll' }),
      it('leave',         '/admin/hr/leave',             'ছুটি', { module: 'hr_payroll', tab: 'staff-days' }),
      it('t-att',         '/admin/hr/attendance',        'শিক্ষক-কর্মচারী উপস্থিতি', { module: 'teacher_attendance', tab: 'staff-days' }),
      it('late-days',     '/admin/hr/late-days',         'লেট মঞ্জুর', { module: 'teacher_attendance', tab: 'staff-days' }),   // D400 PRL.4
      it('cpd',           '/admin/hr/training',          'শিক্ষক-প্রশিক্ষণ (CPD)', { module: 'cpd' }),
    ]},
    { key: 'campus', label: 'ক্যাম্পাস', icon: 'Building2', children: [
      it('library', '/admin/library', 'লাইব্রেরি', { module: 'library' }),
      it('transport','/admin/transport','পরিবহন', { module: 'transport', tab: 'transport' }),
      it('gps','/admin/transport/live','বাস ট্র্যাকিং (লাইভ)', { module: 'gps', tab: 'transport' }),
      it('hostel',  '/admin/hostel',   'হোস্টেল', { module: 'hostel' }),
      it('inventory',  '/admin/inventory',  'স্টোর / ইনভেন্টরি', { icon: 'Package', module: 'inventory' }),
      it('visitors', '/admin/visitors', 'ভিজিটর', { module: 'visitors' }),
    ]},
    { key: 'specialised', label: 'বিশেষ', icon: 'Sparkles', children: [
      it('hifz', '/admin/hifz', 'হিফজ', { module: 'hifz' }),
      it('behavior', '/admin/behavior', 'আচরণ', { module: 'behavior' }), it('health', '/admin/health', 'স্বাস্থ্য', { module: 'health' }),
      it('risk','/admin/risk','সহায়তা প্রয়োজন (ছাত্র-সতর্কতা)', { icon: 'LifeBuoy', module: 'risk_alerts' }),
      it('don-donors',    '/admin/donations/donors',    'দাতা', { module: 'donations', tab: 'donation' }),
      it('don-funds',     '/admin/donations/funds',     'তহবিল', { module: 'donations', tab: 'donation' }),
      it('don-campaigns', '/admin/donations/campaigns', 'প্রচারণা', { module: 'donations', tab: 'donation' }),
      it('don-list',      '/admin/donations',           'দান ও রসিদ', { module: 'donations', tab: 'donation' }),
      it('analytics','/admin/analytics','বিশ্লেষণ', { icon: 'LineChart', module: 'analytics' }),
      it('ai-help','/admin/ai-help','AI নির্দেশনা', { icon: 'LifeBuoy', module: 'ai_assistant' }),   // D166 AI-Q4 part 2
    ]},
    it('reports', '/admin/reports', 'রিপোর্ট', { icon: 'BarChart3', module: 'reports' }),
    it('achievers', '/admin/achievers', 'কৃতী শিক্ষার্থী', { icon: 'Trophy', module: 'public_site', since: 'R3' }),   // D318 ACH.2
    { key: 'settings', label: 'সেটিংস', icon: 'Settings', children: [
      it('general',   '/admin/settings/general',   'সাধারণ', { tab: 'basics' }),
      it('branches',  '/admin/settings/branches',  'শাখা/ক্যাম্পাস', { module: 'multi_branch' }),
      it('appearance','/admin/settings/appearance','থিম ও চেহারা', { since: 'R2', tab: 'site' }),
      it('website',   '/admin/settings/website',   'ওয়েবসাইট', { module: 'public_site', tab: 'site' }),
      it('domain',    '/admin/settings/domain',    'ডোমেইন', { feature: 'custom_domain', since: 'R2', tab: 'site' }),   // D270 CDM.2: bootstrap `features.custom_domain` (the gate's view)
      it('payments',  '/admin/settings/payments',  'পেমেন্ট সেটআপ', { module: 'online_payment' }),
      it('sms-sender','/admin/settings/sms',       'SMS Sender ID', { since: 'R2' }),
      it('presence',  '/admin/settings/presence',  'হাজিরার রাউটার', { module: 'teacher_attendance' }),   // D383 (4) WIFI.2, the admin's own
      it('memo',      '/admin/settings/memo',      'স্মারক নম্বর', { since: 'R3', tab: 'memo' }),   // D210 MEMO.1
      it('madrasa',   '/admin/settings/madrasa',   'মাদ্রাসা সেটিংস', { since: 'R3', tab: 'basics' }),   // D214 MAD.1
      it('memo-register','/admin/memo-register',   'স্মারক রেজিস্টার', { since: 'R3', tab: 'memo' }),
      it('terms',     '/admin/settings/terminology','শব্দ-কোষ', { tab: 'basics' }),
      it('student-portal','/admin/settings/student-portal','শিক্ষার্থী পোর্টাল', { icon: 'GraduationCap', tab: 'portals' }),   // D322 ACC.7
      it('parent-portal', '/admin/settings/parent-portal', 'অভিভাবক পোর্টাল', { icon: 'Users', tab: 'portals' }),
      it('imports',  '/admin/settings/imports',  'ডেটা আমদানি (পুরনো সিস্টেম থেকে)', { module: 'data_migration', tab: 'data' }),
      it('exports',  '/admin/settings/exports',  'এক্সপোর্ট / ব্যাকআপ', { since: 'R1.1', tab: 'data' }),
      it('support',  '/admin/support',           'সাপোর্ট', { icon: 'LifeBuoy', module: 'support' }),
      it('subscription','/admin/subscription',     'সাবস্ক্রিপশন', { tab: 'billing' }),
      it('wallet',      '/admin/wallet',           'ওয়ালেট', { since: 'R3', tab: 'billing' }),   // D218 WAL.1
    ]},
  ],
  institution_staff: [
    it('profile','/staff/profile','আমার তথ্য',{tab:'my-self',since: 'R3',icon:'UserRound',staff_access:true}),
    it('my-attendance','/staff/my-attendance','নিজের হাজিরা',{tab:'my-self',icon:'CalendarCheck',module:'teacher_attendance',staff_access:true}),   // D383 (11) WIFI.6
    it('students','/staff/students','ছাত্রছাত্রী',{icon:'Users',module:'students',staffKey:'staff.student.index',staff_access:true}),   // D169 STW.2
    it('leads','/staff/leads','ভর্তি-আবেদন',{icon:'UserPlus',module:'leads',staffKey:'staff.lead.read',staff_access:true}),   // D204 GAP.3
    it('referrals','/staff/referrals','ভর্তির রেফারেল',{icon:'UserPlus',module:'leads',staff_access:true}),   // D203 REF.1: own identity, no duty key
    it('device-cards','/staff/device-cards','কার্ড ও যন্ত্রের ID',{icon:'CreditCard',module:'attendance_devices',staffKey:'staff.student.store',staff_access:true}),   // D249 ADV.3
    it('alumni','/staff/alumni','প্রাক্তন শিক্ষার্থী',{icon:'GraduationCap',module:'alumni',staffKey:'staff.alumni.read',staff_access:true}),   // D243 ALM.2
    it('attendance','/staff/attendance','উপস্থিতি',{icon:'CalendarCheck',module:'attendance',staffKey:'staff.attendance.store',staff_access:true}),   // D169 STW.5
    it('substitutions','/staff/substitutions','বদলি শিক্ষক',{icon:'Users',module:'substitution',staffKey:'staff.leave_substitution.read',staff_access:true}),   // D201 SUBM.3
    it('lesson-plans','/staff/lesson-plans','পাঠ-পরিকল্পনা',{icon:'ListTree',module:'syllabus',staffKey:'staff.lesson_plan.read',staff_access:true}),   // D225
    it('online-class','/staff/online-class','অনলাইন ক্লাস',{icon:'Video',module:'online_class',staffKey:'staff.online_class.read',staff_access:true}),   // D231 OCL.2
    it('quiz','/staff/quiz','অনলাইন পরীক্ষা',{icon:'ClipboardCheck',module:'online_quiz',staffKey:'staff.online_quiz.read',staff_access:true}),   // D247 OQZ.2
    it('fees','/staff/fees/collect','ফি আদায়',{icon:'Wallet',module:'fees',staffKey:'staff.fee.collect',staff_access:true}),   // D169 STW.4
    it('waivers','/staff/fees/waivers','ছাড় ও মওকুফ',{icon:'Tags',module:'fees',staffKey:'staff.fee_waiver.index',staff_access:true}),   // D275 ADF.4
    it('scholarships','/staff/scholarships','বৃত্তি',{icon:'Medal',module:'scholarships',staffKey:'staff.scholarship.read',staff_access:true}),   // D236 SCH.3
    it('events','/staff/events','ইভেন্ট',{icon:'Trophy',module:'events',staffKey:'staff.event.read',staff_access:true}),   // D242 EVT.2
    it('meetings','/staff/meetings','অভিভাবক সভা',{icon:'Users',module:'parent_meeting',staffKey:'staff.meeting.read',staff_access:true}),   // D235 MTG.2
    it('cpd','/staff/training','শিক্ষক-প্রশিক্ষণ (CPD)',{icon:'GraduationCap',module:'cpd',staffKey:'staff.cpd.read',staff_access:true}),   // D244 CPD.2
    it('library','/staff/library','লাইব্রেরি',{icon:'Library',module:'library',staffKey:'staff.library.read',staff_access:true}),   // D227 LIB.2
    it('transport','/staff/transport','পরিবহন',{icon:'Bus',module:'transport',staffKey:'staff.transport.read',staff_access:true}),   // D229 TRN.2
    it('hostel','/staff/hostel','হোস্টেল',{icon:'Building2',module:'hostel',staffKey:'staff.hostel.read',staff_access:true}),   // D233 HST.2
    it('visitors','/staff/visitors','দর্শনার্থী-খাতা',{icon:'UserRound',module:'visitors',staffKey:'staff.visitor.read',staff_access:true}),   // D240 VIS.2
    it('behavior','/staff/behavior','আচরণ-লগ',{icon:'Smile',module:'behavior',staffKey:'staff.behavior.read',staff_access:true}),   // D235 BHV.2
    it('health','/staff/health','স্বাস্থ্য-রেকর্ড',{icon:'HeartPulse',module:'health',staffKey:'staff.health.read',staff_access:true}),   // D235 HLT.2
    it('ai','/staff/ai','AI সহকারী',{icon:'MessageCircle',module:'ai_assistant',staff_access:true}),   // D168 AI-Q4S: the help guide
  ],
  teacher: [
    it('dashboard','/teacher/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true}),
    it('profile','/teacher/profile','আমার প্রোফাইল',{since: 'R3',icon:'UserRound'}),   // D292 PRF.1
    it('my-attendance','/teacher/my-attendance','নিজের হাজিরা',{tab:'my-pay',icon:'CalendarCheck',module:'teacher_attendance'}),   // D383 (11) WIFI.6
    it('students','/teacher/students','ছাত্রছাত্রী',{icon:'Users',module:'students'}),   // D287 TSA.1
    it('referrals','/teacher/referrals','ভর্তির রেফারেল',{icon:'UserPlus',module:'leads',teacherFeature:'referrals'}),   // D203 REF.1
    it('attendance','/teacher/attendance','উপস্থিতি',{icon:'CalendarCheck',module:'attendance',primary:true,teacherFeature:'attendance'}),
    it('periods','/teacher/periods','আমার period',{icon:'ListChecks',module:'period_attendance',teacherFeature:'period_attendance'}),
    it('student-leave','/teacher/leave/students','ছাত্রের ছুটি',{icon:'CalendarOff',module:'student_leave',teacherFeature:'student_leave'}),
    it('device-cards','/teacher/device-cards','কার্ড ও যন্ত্রের ID',{icon:'CreditCard',module:'attendance_devices'}),   // D249 ADV.3
    it('batches','/teacher/batches',{term:'batches'},{icon:'Layers',primary:true}),
    it('routine','/teacher/routine','রুটিন',{icon:'Clock',module:'routine'}),
    it('calendar','/teacher/calendar','একাডেমিক ক্যালেন্ডার',{icon:'CalendarCheck',module:'academic_calendar'}),   // D213 CAL.2
    it('homework','/teacher/homework','হোমওয়ার্ক',{icon:'BookOpen',module:'homework'}),
    it('syllabus','/teacher/syllabus','সিলেবাস-অগ্রগতি',{icon:'ListTree',module:'syllabus'}),
    it('online-class','/teacher/online-class','অনলাইন ক্লাস',{icon:'Video',module:'online_class'}),   // D231 OCL.2
    it('materials','/teacher/materials','শিক্ষা-উপকরণ', {icon:'Folder', since: 'R2' }),
    it('substitutions','/teacher/substitutions','বদলি ক্লাস',{icon:'Users',module:'substitution',teacherFeature:'substitution'}),   // D200 SUBL.5
    { key: 'exam-group', label: 'পরীক্ষা', icon: 'FileText', children: [   // D158 (1)
      it('year-end','/teacher/year-end','বছর শেষ ও নতুন শিক্ষাবর্ষ',{icon:'CalendarPlus',onlyTypes:['school','college']}),   // D348 YE.3
      it('next-year','/teacher/next-year','পরের শিক্ষাবর্ষ',{icon:'UserPlus',onlyTypes:['school','college'],navHidden:true}),   // D332 NYA.4: teachers admit new students too
      it('roll-setup','/teacher/roll-setup','নতুন রোল তৈরি',{icon:'ListChecks',onlyTypes:['school','college'],navHidden:true}),   // D300 AY.3: teachers set rolls too
      it('year-sections','/teacher/year-sections','পুরো শ্রেণি ও শাখা',{icon:'Layers',onlyTypes:['school','college']}),   // D306 AY.4: every teacher
      it('exams','/teacher/exams','পরীক্ষা তৈরি',{icon:'ClipboardList',module:'exams',teacherFeature:'marks'}),   // D297 EXG.3, D298: every class
      it('marks','/teacher/marks','নম্বর এন্ট্রি',{icon:'FileText',module:'exams',primary:true,teacherFeature:'marks'}),
      it('question-bank','/teacher/question-bank','প্রশ্নব্যাংক',{icon:'Library',module:'question_bank',teacherFeature:'question_bank'}),
      it('ai','/teacher/ai','AI সহকারী',{icon:'MessageCircle',module:'ai_assistant',teacherFeature:'ai_assistant'}),   // D164 AI-P1.3
      it('qb-papers','/teacher/question-bank/papers','প্রশ্নপত্র',{icon:'FileText',module:'question_bank',teacherFeature:'question_bank'}),
    ]},
    it('quiz','/teacher/quiz','অনলাইন পরীক্ষা',{icon:'ClipboardCheck',module:'online_quiz'}),   // D247 OQZ.2
    it('messages','/teacher/messages','বার্তা', {tab:'my-notice',icon:'MessageCircle', since: 'R2' }),
    it('notices','/notices','নোটিশ',{tab:'my-notice',icon:'Megaphone',module:'notices',teacherFeature:'notices'}),
    it('meetings','/teacher/meetings','অভিভাবক সভা',{icon:'Users',module:'parent_meeting'}),   // D235 MTG.2
    it('salary','/teacher/salary','আমার বেতন',{tab:'my-pay',icon:'Banknote',module:'hr_payroll',teacherFeature:'salary'}),
    it('leave','/teacher/leave','ছুটি',{tab:'my-pay',icon:'Plane',module:'hr_payroll',teacherFeature:'own_leave'}),
    it('payouts','/teacher/payouts','আমার পারিশ্রমিক',{tab:'my-pay',icon:'Banknote',module:'teacher_payouts'}),   // D223 TPO.2
    it('training','/teacher/training','আমার প্রশিক্ষণ',{icon:'GraduationCap',module:'cpd'}),   // D244 CPD.2
    it('library','/accountant/library','লাইব্রেরি জরিমানা',{icon:'Library',module:'library'}),   // D227 LIB.2
    it('hifz','/teacher/hifz','হিফজ',{icon:'BookOpen',module:'hifz'}),
    it('behavior','/teacher/behavior','আচরণ-লগ',{icon:'Smile',module:'behavior'}),   // D235 BHV.2
    it('health','/teacher/health','শিক্ষার্থীর জরুরি স্বাস্থ্য-তথ্য',{icon:'HeartPulse',module:'health'}),   // D235 HLT.2
    it('risk','/teacher/risk','সহায়তা প্রয়োজন',{icon:'LifeBuoy',module:'risk_alerts'}),
    it('analytics','/teacher/analytics','বিশ্লেষণ',{icon:'LineChart',module:'analytics'}),   // D248 ANL.2
  ],
  self_teacher: [   // D390 TCH.1: a self-registered teacher (institution type `teachers`); the server opens nothing else for them
    it('wallet','/teacher/wallet','ওয়ালেট',{icon:'Wallet',primary:true}),
    it('question-bank','/teacher/question-bank','প্রশ্নব্যাংক',{icon:'Library',module:'question_bank',tab:'qb',primary:true}),   // TCH.2
    it('qb-papers','/teacher/question-bank/papers','প্রশ্নপত্র',{icon:'FileText',module:'question_bank',tab:'qb',primary:true}),
    it('profile','/teacher/profile','আমার প্রোফাইল',{since: 'R3',icon:'UserRound',primary:true}),
  ],
  student: [
    it('dashboard','/student/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true, since: 'R1.1' }),
    it('my-class','/student/my-class','আমার শ্রেণি',{icon:'GraduationCap',module:'question_bank'}),   // D165 ST.1/ST.5: class (learners) or batch only (an institution's student)
    it('attendance','/student/attendance','উপস্থিতি',{icon:'CalendarCheck',module:'attendance', since: 'R1.1' }),
    it('routine','/student/routine','রুটিন',{tab:'my-plan',icon:'Clock',module:'routine',primary:true, since: 'R1.1' }),
    it('calendar','/student/calendar','একাডেমিক ক্যালেন্ডার',{tab:'my-plan',icon:'CalendarCheck',module:'academic_calendar'}),   // D213 CAL.2
    it('homework','/student/homework','হোমওয়ার্ক',{tab:'my-study',icon:'BookOpen',module:'homework', since: 'R1.1' }),
    it('syllabus','/student/syllabus','সিলেবাস',{tab:'my-study',icon:'ListTree',module:'syllabus',hideWhen:s=>!s.syllabus?.show_parents}),   // D224 SYL.3; D246: only while the institution shows it
    it('online-class','/student/online-class','অনলাইন ক্লাস',{tab:'my-study',icon:'Video',module:'online_class'}),   // D231 OCL.2
    it('results','/student/results','ফলাফল',{tab:'my-result',icon:'FileText',module:'exams',primary:true, since: 'R1.1' }),
    it('question-bank','/student/question-bank','প্রশ্নব্যাংক',{tab:'my-practice',icon:'Library',module:'question_bank'}),
    it('materials','/student/materials','শিক্ষা-উপকরণ',{tab:'my-practice',icon:'Folder', since: 'R1.1' }),
    it('qb-quizzes','/student/quizzes','কুইজ',{tab:'my-practice',icon:'ClipboardCheck',module:'quiz'}),
    it('practice','/student/practice','প্র্যাক্টিস',{tab:'my-practice',icon:'ListChecks',module:'question_bank'}),   // D165 ST.4
    it('mistakes','/student/mistakes','আমার ভুলগুলো',{tab:'my-practice',icon:'ListChecks',module:'question_bank'}),   // D238 MST.2
    it('quiz','/student/quiz','অনলাইন পরীক্ষা',{icon:'ClipboardCheck',module:'online_quiz', since: 'R1.1' }),   // D247 OQZ.3
    it('ai','/student/ai','AI সহকারী',{icon:'Sparkles',module:'ai_assistant'}),   // D165 ST.6
    it('fees','/student/fees','ফি',{tab:'my-money',icon:'Wallet',module:'fees',primary:true, since: 'R1.1' }),
    it('wallet','/student/wallet','ওয়ালেট',{tab:'my-money',icon:'Wallet'}),   // D218 WAL.3
    it('scholarships','/student/scholarships','বৃত্তি',{tab:'my-money',icon:'Medal',module:'scholarships'}),   // D236 SCH.3
    it('awards','/student/awards','পুরস্কার',{tab:'my-result',icon:'Trophy',module:'events'}),   // D242 EVT.2
    it('notices','/notices','নোটিশ',{icon:'Megaphone',module:'notices', since: 'R1.1' }),
    it('library','/student/library','লাইব্রেরি',{tab:'my-campus',icon:'Library',module:'library', since: 'R1.1' }),
    it('transport','/student/transport','পরিবহন',{tab:'my-campus',icon:'Bus',module:'transport'}),   // D229 TRN.2
    it('hostel','/student/hostel','হোস্টেল',{tab:'my-campus',icon:'Building2',module:'hostel'}),   // D233 HST.2
    it('analytics','/student/analytics','বিশ্লেষণ',{tab:'my-result',icon:'LineChart',module:'analytics'}),   // D248 ANL.2
  ],
  parent: [
    it('dashboard','/parent/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true}),
    it('attendance','/parent/attendance','উপস্থিতি',{tab:'my-days',icon:'CalendarCheck',module:'attendance',primary:true}),
    it('leave','/parent/leave','ছুটির আবেদন',{tab:'my-days',icon:'CalendarOff',module:'student_leave'}),
    it('homework','/parent/homework','হোমওয়ার্ক',{tab:'my-study',icon:'BookOpen',module:'homework'}),
    it('calendar','/parent/calendar','একাডেমিক ক্যালেন্ডার',{icon:'CalendarCheck',module:'academic_calendar'}),   // D213 CAL.2
    it('syllabus','/parent/syllabus','সিলেবাস',{tab:'my-study',icon:'ListTree',module:'syllabus',hideWhen:s=>!s.syllabus?.show_parents}),   // D224 SYL.3; D246: only while the institution shows it
    it('online-class','/parent/online-class','অনলাইন ক্লাস',{tab:'my-study',icon:'Video',module:'online_class'}),   // D231 OCL.2
    it('results','/parent/results','ফলাফল',{tab:'my-result',icon:'FileText',module:'exams',primary:true}),
    it('quiz','/parent/quiz','অনলাইন পরীক্ষা',{icon:'ClipboardCheck',module:'online_quiz'}),   // D247 OQZ.3
    it('ai','/parent/ai','AI সহকারী',{icon:'MessageCircle',module:'ai_assistant'}),   // D166 AI-Q4: the help guide
    it('fees','/parent/fees','ফি ও পেমেন্ট',{tab:'my-fees',icon:'Wallet',module:'fees',primary:true}),
    it('scholarships','/parent/child/scholarships','বৃত্তি',{tab:'my-fees',icon:'Medal',module:'scholarships'}),   // D236 SCH.3
    it('awards','/parent/child/awards','পুরস্কার',{tab:'my-result',icon:'Trophy',module:'events'}),   // D242 EVT.2
    it('messages','/parent/messages','বার্তা', {tab:'my-contact',icon:'MessageCircle', since: 'R2' }),
    it('testimonial','/parent/testimonial','মতামত দিন',{icon:'MessageSquare',module:'public_site'}),   // D286 WEB.3
    it('notices','/notices','নোটিশ',{tab:'my-contact',icon:'Megaphone',module:'notices'}),
    it('meetings','/parent/meetings','সভা',{tab:'my-contact',icon:'Users',module:'parent_meeting'}),
    it('library','/parent/library','লাইব্রেরি',{tab:'my-campus',icon:'Library',module:'library'}),   // D227 LIB.2
    it('transport','/parent/transport','পরিবহন',{tab:'my-campus',icon:'Bus',module:'transport'}),
    it('hostel','/parent/hostel','হোস্টেল',{tab:'my-campus',icon:'Building2',module:'hostel'}),   // D233 HST.2
    it('hifz','/parent/hifz','হিফজ',{tab:'my-study',icon:'BookOpen',module:'hifz'}),   // D214 MAD.1
    it('behavior','/parent/child/behavior','আচরণ',{tab:'my-care',icon:'Smile',module:'behavior'}),
    it('health','/parent/child/health','স্বাস্থ্য',{tab:'my-care',icon:'HeartPulse',module:'health'}),
    it('analytics','/parent/analytics','বিশ্লেষণ',{tab:'my-result',icon:'LineChart',module:'analytics'}),   // D248 ANL.2
  ],
  accountant: [
    it('dashboard','/accountant/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true}),
    it('my-attendance','/accountant/my-attendance','নিজের হাজিরা',{icon:'CalendarCheck',module:'teacher_attendance'}),   // D383 (11) WIFI.6
    it('admission','/accountant/admission','ভর্তির আবেদন-ফি',{icon:'ClipboardList',module:'admission_cycle'}),   // D209 ACY.2
    it('collect','/accountant/fees/collect','ফি আদায়',{icon:'Wallet',module:'fees',primary:true}),
    it('dues','/accountant/fees/dues','বকেয়া',{icon:'AlertCircle',module:'fees',primary:true,tab:'acc-dues'}),
    it('waivers','/accountant/fees/waivers','ছাড় ও মওকুফ',{icon:'Tags',module:'fees',tab:'acc-relief'}),   // D275 ADF.4
    it('installments','/accountant/fees/installments','কিস্তি',{icon:'CalendarCheck',module:'fee_installment',tab:'acc-dues'}),   // D211 INST.2
    it('online','/accountant/payments','অনলাইন পেমেন্ট',{icon:'CreditCard',module:'online_payment'}),   // D217 OPAY.3: the accountant's own area
    it('refunds','/accountant/refunds','রিফান্ড',{icon:'Receipt',module:'fees',tab:'acc-relief'}),
    it('expenses','/accountant/expenses','আয়-ব্যয়',{icon:'Receipt',module:'expenses'}),
    it('cashbook','/accountant/cashbook','ক্যাশবুক',{icon:'BookOpenCheck',module:'cashbook'}),
    it('teacher_payouts','/accountant/teacher-payouts','শিক্ষকের পারিশ্রমিক',{icon:'Banknote',module:'teacher_payouts'}),   // D223 TPO.2
    it('accounting','/accountant/accounting','হিসাব-খাতা',{icon:'Landmark',module:'accounting'}),
    it('donations','/accountant/donations','দান ও অনুদান',{icon:'HandHeart',module:'donations'}),
    it('payroll','/accountant/hr/payroll','বেতন প্রদান',{icon:'Banknote',module:'hr_payroll',tab:'acc-pay'}),
    it('hr-advances','/accountant/hr/advances','অগ্রিম',{icon:'Banknote',module:'hr_payroll',tab:'acc-pay'}),
    it('hr-adjustments','/accountant/hr/adjustments','সমন্বয়',{icon:'SlidersHorizontal',module:'hr_payroll',tab:'acc-pay'}),
    it('hr-revisions','/accountant/hr/revisions','ইনক্রিমেন্ট প্রস্তাব',{icon:'TrendingUp',module:'hr_payroll',tab:'acc-pay'}),
    it('inventory','/accountant/inventory','স্টোর',{icon:'Package',module:'inventory'}),
    it('ai','/accountant/ai','AI সহকারী',{icon:'MessageCircle',module:'ai_assistant'}),   // D166 AI-Q4: the help guide
    it('reports','/accountant/reports','রিপোর্ট',{icon:'BarChart3',module:'reports',primary:true}),
    it('analytics','/accountant/analytics','ফি বিশ্লেষণ',{icon:'LineChart',module:'analytics'}),   // D248 ANL.2
  ],
  content_writer: [
    it('dashboard','/writer/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard'}),
    it('questions','/writer/questions','প্রশ্ন',{icon:'FileText'}),
    it('finder','/writer/finder','প্রশ্ন খুঁজুন',{icon:'Search'}),
    it('imports','/writer/imports','JSON/TOON আমদানি',{icon:'Upload'}),
    it('concepts','/writer/concepts','কনসেপ্ট',{icon:'Sparkles'}),
    it('resources','/writer/resources','স্লাইড, বই ও PDF',{icon:'Folder'}),
    it('earnings','/writer/earnings','আয় ও টাকা তোলা',{icon:'Wallet'}),
    it('question-comments','/writer/comments','প্রশ্নের মন্তব্য',{icon:'MessageCircle'}),   // D389 QBL.4
    it('ai-reviews','/writer/ai-reviews','AI উত্তর যাচাই',{icon:'MessageCircle'}),   // D164 AI-P1.4
  ],
  content_moderator: [
    it('dashboard','/writer/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard'}),
    it('review','/writer/questions','প্রশ্ন যাচাই',{icon:'ClipboardCheck'}),
    it('finder','/writer/finder','প্রশ্ন খুঁজুন',{icon:'Search'}),
    it('review-concepts','/writer/concepts','কনসেপ্ট যাচাই',{icon:'Sparkles'}),
    it('review-resources','/writer/resources','স্লাইড, বই ও PDF যাচাই',{icon:'Folder'}),
    it('question-comments','/writer/comments','প্রশ্নের মন্তব্য',{icon:'MessageCircle'}),   // D389 QBL.4
    it('ai-reviews','/writer/ai-reviews','AI উত্তর যাচাই',{icon:'MessageCircle'}),   // D164 AI-P1.4
  ],
  super_admin: [
    it('dashboard','/super-admin/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard'}),
    it('institutions','/super-admin/institutions','প্রতিষ্ঠান',{icon:'Building2'}),
    it('branches','/super-admin/branches','প্রধান অফিস ও শাখা',{icon:'Building2', since: 'R3'}),   // D250 MB.3
    it('wallet-recharges','/super-admin/wallet-recharges','ওয়ালেট রিচার্জ',{icon:'Wallet', since: 'R3'}),   // D218 WAL.1
    it('online','/super-admin/online-payments','অনলাইন ফি পেমেন্ট', {icon:'CreditCard', since: 'R2' }),
    it('payouts','/super-admin/payout-accounts','Payout অ্যাকাউন্ট', {icon:'Landmark', since: 'R4' }),   // D374 (9) SAP.7: this line and the next are hidden until a real gateway collects for the platform (D217)
    it('settlements','/super-admin/settlements','Settlement', {icon:'Handshake', since: 'R4' }),
    it('senders','/super-admin/sms-senders','SMS Sender ID', {icon:'MessageSquare', since: 'R2' }),
    it('domains','/super-admin/domains','কাস্টম ডোমেইন', {icon:'Globe', since: 'R2' }),
    it('presets','/super-admin/theme-presets','থিম প্রিসেট', {icon:'Palette', since: 'R2' }),
    it('support','/super-admin/support','সাপোর্ট টিকিট', {icon:'LifeBuoy', since: 'R1.1' }),
    it('coupons','/super-admin/coupons','কুপন', {icon:'Ticket', since: 'R5' }),
    it('exports','/super-admin/exports','প্রতিষ্ঠান export / backup / import', {icon:'Archive', since: 'R1.1' }),
    it('reports','/super-admin/reports','রিপোর্ট', {icon:'BarChart3', since: 'R5' }),
    it('qb-curriculum','/super-admin/qb/curriculum','প্রশ্নব্যাংক: পাঠ্যক্রম',{icon:'BookOpen'}),
    it('qb-writers','/super-admin/qb/writers','প্রশ্নব্যাংক: লেখক',{icon:'Users'}),
    it('qb-questions','/writer/questions','প্রশ্নব্যাংক: প্রশ্ন',{icon:'FileText'}),
    it('qb-finder','/writer/finder','প্রশ্নব্যাংক: প্রশ্ন খুঁজুন',{icon:'Search', since: 'R1'}),
    it('qb-imports','/writer/imports','প্রশ্নব্যাংক: JSON/TOON আমদানি',{icon:'Upload', since: 'R1'}),
    it('qb-updates','/super-admin/qb/updates','প্রশ্নব্যাংক: ফাইল থেকে হালনাগাদ',{icon:'Upload', since: 'R3'}),   // D391 QBUP.1
    it('qb-concepts','/writer/concepts','প্রশ্নব্যাংক: কনসেপ্ট',{icon:'Sparkles'}),
    it('qb-resources','/writer/resources','প্রশ্নব্যাংক: স্লাইড, বই ও PDF',{icon:'Folder'}),
    it('qb-pricing','/super-admin/qb/pricing','প্রশ্নব্যাংক: দাম ও নিয়ম',{icon:'Tags'}),
    it('qb-blueprints','/super-admin/qb/blueprints','প্রশ্নব্যাংক: ব্লুপ্রিন্ট',{icon:'ListChecks', since: 'R1'}),
    it('qb-quizzes','/super-admin/qb/quizzes','প্রশ্নব্যাংক: কুইজ ও প্যাকেজ',{icon:'ClipboardCheck'}),
    it('qb-withdrawals','/super-admin/qb/withdrawals','প্রশ্নব্যাংক: লেখকের টাকা তোলা',{icon:'Wallet'}),
    it('qb-exam-batches','/super-admin/qb/exam-batches','প্রশ্নব্যাংক: পরীক্ষা-ব্যাচ (SSC/HSC)',{icon:'CalendarCheck', since: 'R1'}),   // D165 ST.2
    it('qb-student-sources','/super-admin/qb/student-sources','প্রশ্নব্যাংক: শিক্ষার্থী যে উৎসের প্রশ্ন দেখবে',{icon:'ListChecks', since: 'R3'}),   // D382 QBSRC.2
    it('qb-question-comments','/writer/comments','প্রশ্নব্যাংক: প্রশ্নের মন্তব্য',{icon:'MessageCircle', since: 'R1'}),   // D389 QBL.4
    it('qb-comment-reviews','/super-admin/qb/comments','প্রশ্নব্যাংক: রিপোর্ট করা মন্তব্য',{icon:'MessageCircle', since: 'R1'}),   // D387 QBL.3
    it('ai-help','/super-admin/ai-help','AI সহকারী: নির্দেশনা',{icon:'LifeBuoy', since: 'R1'}),   // D166 AI-Q4 part 2
    it('ai-platform','/super-admin/ai','AI সহকারী: সেটিং ও রিপোর্ট',{icon:'Sparkles', since: 'R1'}),   // D164 AI-P1.5
    it('subscriptions','/super-admin/subscriptions','সাবস্ক্রিপশন',{icon:'CreditCard', since: 'R3'}),   // D187 SUB.3
    it('module-prices','/super-admin/module-prices','মডিউলের মূল্য',{icon:'Tags', since: 'R3'}),
    it('online-quiz-fees','/super-admin/online-quiz-fees','অনলাইন পরীক্ষার ক্যামেরা-ফি',{icon:'Video', since: 'R3'}),   // D247 OQZ.2
    it('coupons','/super-admin/coupons','কুপন',{icon:'Ticket', since: 'R3'}),
    it('page-guides','/super-admin/page-guides','পাতার নির্দেশিকা',{icon:'LifeBuoy', since: 'R3'}),   // D350 GDE.2
    it('settings','/super-admin/settings','সেটিংস',{icon:'Settings'}),
  ],
}

// D360 MENU.1: pages that share a `tab` show as ONE menu line (the first page this person may open, under the group name) and as
// tabs on top of each of those pages. Each tab keeps its own page key, so a grant still opens only its own tab (the server checks it too).
export const TAB_GROUPS = { 'fee-records': 'বকেয়া, রসিদ ও কিস্তি', relief: 'ছাড়, রিফান্ড ও বৃত্তি', accounting: 'হিসাব',
  people: 'কর্মকর্তা ও কর্মচারী', admission: 'ভর্তি', cards: 'আইডি কার্ড ও সনদ',   // MENU.4: the registration menu
  attendance: 'উপস্থিতি',   // MENU.6: daily and period attendance
  routine: 'রুটিন ও বদলি', syllabus: 'সিলেবাস ও হোমওয়ার্ক', 'year-end': 'বছর শেষ, প্রমোশন ও TC',   // MENU.8: class and teaching
  qb: 'প্রশ্নব্যাংক', results: 'মেধা তালিকা ও Tabulation',   // MENU.10: exams
  'notice-letter': 'নোটিশ ও চিঠি', 'sms-all': 'SMS',   // MENU.12: communication
  duty: 'দায়িত্ব ও হস্তান্তর', 'salary-setup': 'বেতন-কাঠামো ও ইনক্রিমেন্ট', payroll: 'বেতন প্রদান', 'staff-days': 'ছুটি ও উপস্থিতি',   // MENU.14: staff and salary
  transport: 'পরিবহন ও বাস ট্র্যাকিং',   // MENU.16: campus
  donation: 'দান ও তহবিল',   // MENU.18: specialised
  basics: 'সাধারণ সেটিং', site: 'ওয়েবসাইট ও চেহারা', memo: 'স্মারক', portals: 'শিক্ষার্থী ও অভিভাবক পোর্টাল', data: 'ডেটা আমদানি ও এক্সপোর্ট', billing: 'সাবস্ক্রিপশন ও ওয়ালেট',   // MENU.20: settings
  'acc-dues': 'বকেয়া ও কিস্তি', 'acc-relief': 'ছাড় ও রিফান্ড', 'acc-pay': 'বেতন, অগ্রিম ও সমন্বয়',
  'my-pay': 'আমার বেতন ও ছুটি', 'my-notice': 'নোটিশ ও বার্তা',   // MENU.22: the accountant's own menu (its own keys, so a ticked admin page never lands among these tabs); D392 MENU.24: the teacher's own pages
  'my-plan': 'রুটিন ও ক্যালেন্ডার', 'my-study': 'হোমওয়ার্ক ও পাঠ', 'my-result': 'ফলাফল ও অগ্রগতি', 'my-practice': 'প্রশ্নব্যাংক ও অনুশীলন', 'my-money': 'ফি, ওয়ালেট ও বৃত্তি', 'my-campus': 'লাইব্রেরি, পরিবহন ও হোস্টেল',   // D392 MENU.25: the student (some shared with the guardian)
  'my-days': 'উপস্থিতি ও ছুটি', 'my-fees': 'ফি ও বৃত্তি', 'my-contact': 'বার্তা, নোটিশ ও সভা', 'my-care': 'আচরণ ও স্বাস্থ্য',   // the guardian
  'my-self': 'আমার তথ্য ও হাজিরা' }   // the staff

// D392 MENU.24: a person's own pages (`my-` tabs) sit under different admin groups (D353); they still are one line, in the group that has
// most of them, and that group's pages are the first tabs. Returns each own tab's pages in that order.
const ownTabs = (nav) => {
  const groups = {}
  nav.forEach((g, at) => (g.children ?? [g]).forEach((i) => { if (i.tab?.startsWith('my-')) ((groups[i.tab] ??= {})[at] ??= []).push(i) }))
  return Object.fromEntries(Object.entries(groups).map(([tab, by]) => [tab, Object.values(by).sort((a, b) => b.length - a.length).flat()]))
}

/** the menu with every tab group folded into its first visible page, and a page listed twice shown once */
export function foldTabs(nav, translate = (l) => l) {
  const own = ownTabs(nav)
  const fold = (list) => {
    const seen = new Set()
    const paths = new Set()
    return list.flatMap((i) => {
      if (i.children) { const children = fold(i.children); return children.length ? [{ ...i, children }] : [] }
      if (i.path && paths.has(i.path)) return []   // two lines opening the same page show once
      if (i.path) paths.add(i.path)
      if (!i.tab) return [i]
      if (own[i.tab]) {
        if (own[i.tab][0] !== i) return []
        return [own[i.tab].length > 1 ? { ...i, label: translate(TAB_GROUPS[i.tab]), shortLabel: i.label, tabPaths: own[i.tab].map((x) => x.path), ...(own[i.tab].some((x) => x.primary) ? { primary: true } : {}) } : i]   // one page alone keeps its own name; shortLabel: for the phone's bottom bar
      }
      if (seen.has(i.tab)) return []
      seen.add(i.tab)
      return [{ ...i, label: translate(TAB_GROUPS[i.tab]), tabPaths: list.filter((x) => x.tab === i.tab).map((x) => x.path) }]   // the line is marked on each of its tabs
    })
  }
  return fold(nav)
}

/** the tabs (pages of the same group this person may open) for the page at pathname; [] when it is not in a group */
export function tabsFor(nav, pathname) {
  const flat = nav.flatMap((i) => i.children ?? [i])
  const here = flat.filter((i) => i.tab && i.path && (pathname === i.path || pathname.startsWith(i.path + '/'))).sort((a, b) => b.path.length - a.path.length)[0]
  if (!here) return []
  const out = []
  for (const i of ownTabs(nav)[here.tab] ?? flat) if (i.tab === here.tab && !out.some((o) => o.path === i.path)) out.push(i)
  return out.length > 1 ? out : []
}

// buildNav (docs/THEMING.md "nav/menu.js"): drop what the institution's modules / settings / this release hide, resolve {term} labels.
// `roleNeeds` hides an item when the institution type has no such role (a private batch has no teachers); `feature` items stay
// hidden in the spike (plan features are an open owner question, PM-1).
export function buildNav(role, { modules = [], settings = {}, roles = [], release = 'R1', features = {}, institutionType = null, staffKeys = [], featuresOff = [] } = {}, term = (k) => k, translate = (l) => l) {
  // D169: a staff item with staffKey shows only when the selected department holds that duty key (the API checks it again)
  const ok = (i) => !i.navHidden && (!i.staffKey || staffKeys.includes(i.staffKey)) && (!i.module || modules.includes(i.module)) && !(i.hideWhen && i.hideWhen(settings))
    && shipped(i.since, release) && (!i.onlyType || i.onlyType === institutionType) && (!i.onlyTypes || i.onlyTypes.includes(institutionType)) && (!i.roleNeeds || roles.includes(i.roleNeeds)) && (!i.feature || Boolean(features[i.feature])) && (!i.teacherFeature || !featuresOff.includes(i.teacherFeature))   // D205 PERM.2
  const label = (l) => (l && typeof l === 'object' && l.term ? term(l.term) : translate(l))
  // D348 YE.3: navHidden items stay in the menu list (page keys, grants, old addresses) but are not shown; the year-end page links them
  const map = (i) => ({ ...i, label: label(i.label), ...(i.tabLabel ? { tabLabel: label(i.tabLabel) } : {}), children: i.children?.filter(ok).map(map) })
  return (MENU[role === 'teacher' && institutionType === 'teachers' ? 'self_teacher' : role] ?? []).filter(ok).map(map).filter((i) => !i.children || i.children.length)
}
