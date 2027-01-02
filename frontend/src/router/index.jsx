import { lazy, Suspense } from 'react'
import { createBrowserRouter, Navigate } from 'react-router-dom'
import ProtectedRoute from './ProtectedRoute'
import AppShell from '../layouts/AppShell'
import Login from '../pages/auth/Login'
const ForgotPassword = lazy(() => import('../pages/auth/ForgotPassword'))
const ResetPassword  = lazy(() => import('../pages/auth/ResetPassword'))
const ChangePassword = lazy(() => import('../pages/auth/ChangePassword'))
import Loader from '../components/Loader'
import { MENU } from '../nav/menu'

// docs/templates/react-core-files.md "src/router/index.jsx" (Revision 6): ONE AppShell for every role; the walking skeleton routes the
// slice's pages; every other menu path inside a role opens NotBuilt (never a 404).
const Dashboard   = lazy(() => import('../pages/common/Dashboard'))
const NotBuilt    = lazy(() => import('../pages/common/NotBuilt'))
// R3.12: the R3 money pages (named exports of one file per area)
const r3 = (file, name) => lazy(() => import(`../pages/r3/${file}.jsx`).then(m => ({ default: m[name] })))
const AccVouchers = r3('Accounting', 'Vouchers'), AccAccounts = r3('Accounting', 'Accounts'), AccBudgets = r3('Accounting', 'Budgets'), AccBank = r3('Accounting', 'Bank'), AccReports = r3('Accounting', 'Reports')
const DonDonors = r3('Donations', 'Donors'), DonFunds = r3('Donations', 'Funds'), DonCampaigns = r3('Donations', 'Campaigns'), DonList = r3('Donations', 'DonationList')
const hr = (name) => r3('Hr', name)
const HrSetup = hr('SalarySetup'), HrStaff = hr('Staff'), HrComponents = hr('Components'), HrRevisions = hr('Revisions'), HrIncrements = hr('Increments'), HrBonus = hr('Bonus'), HrAdjustments = hr('Adjustments')
const MyAttendance = lazy(() => import('../pages/r3/MyAttendance'))   // D383 WIFI.6
const PresenceSettings = lazy(() => import('../pages/admin/settings/PresenceSettings'))   // D383 WIFI.2
const HrAdvances = hr('Advances'), HrPayroll = hr('Payroll'), HrPf = hr('ProvidentFund'), HrLeave = hr('Leave'), HrAttendance = hr('StaffAttendance'), HrLate = hr('LateDays'), HrReports = hr('HrReports'), MySalary = hr('MySalary'), MyLeave = hr('MyLeave')
const StaffAccounts = r3('Staff', 'StaffAccounts'), MyProfile = r3('Staff', 'MyProfile')
const Expenses = r3('Money', 'Expenses'), Refunds = r3('Money', 'Refunds'), Inventory = r3('Money', 'Inventory'), CashBook = r3('Money', 'CashBook')
const StudentList = lazy(() => import('../pages/admin/students/StudentList'))
const StudentAdd  = lazy(() => import('../pages/admin/students/StudentAdd'))
const FeeCollect  = lazy(() => import('../pages/admin/fees/FeeCollect'))
const FeeCategories = lazy(() => import('../pages/admin/fees/FeeCategories'))
const AdminNotices = lazy(() => import('../pages/notices/AdminNotices'))   // D193 NTC.1
const NoticeBoard = lazy(() => import('../pages/notices/NoticeBoard'))
const AdmitCards = lazy(() => import('../pages/cards/AdmitCards'))   // D193 ADM.1
const ResultSheets = lazy(() => import('../pages/exams/ResultSheets'))   // D197 AAD.2
const StudentLeaves = lazy(() => import('../pages/leave/StudentLeaves'))   // D197 AAD.3
const MyPeriods = lazy(() => import('../pages/attendance/MyPeriods'))   // D197 AAD.4
const CoverDesk = lazy(() => import('../pages/substitution/CoverDesk'))   // D200 SUBL.5
const Leads = lazy(() => import('../pages/leads/Leads'))   // D202 PUB.1
const MyReferrals = lazy(() => import('../pages/leads/MyReferrals'))   // D203 REF.1
const AdmissionCycles = lazy(() => import('../pages/admission/AdmissionCycles'))   // D209 ACY.1
const MemoSettings = lazy(() => import('../pages/admin/memo/MemoSettings'))   // D210 MEMO.1
const PromotionTc = lazy(() => import('../pages/documents/PromotionTc'))   // D210 PTC.1
const NextYear = lazy(() => import('../pages/admin/academic/NextYear'))   // D300 AY.2
const RollSetup = lazy(() => import('../pages/academic/RollSetup'))   // D300 AY.3
const YearSections = lazy(() => import('../pages/academic/YearSections'))   // D306 AY.4
const YearEnd = lazy(() => import('../pages/academic/YearEnd'))   // D348 YE.3
const Certificates = lazy(() => import('../pages/documents/Certificates'))   // D210 CERT.1
const Letters = lazy(() => import('../pages/documents/Letters'))   // D210 LTR.1
const Installments = lazy(() => import('../pages/fees/Installments'))   // D211 INST.2
const PortalSettings = lazy(() => import('../pages/admin/settings/PortalSettings'))   // D322 ACC.7
const CalendarAdmin = lazy(() => import('../pages/calendar/CalendarAdmin'))   // D213 CAL.1
const CalendarView = lazy(() => import('../pages/calendar/CalendarView'))   // D213 CAL.2
const Hifz = lazy(() => import('../pages/hifz/Hifz'))   // D214 MAD.1
const Analytics = lazy(() => import('../pages/analytics/Analytics'))   // D248 ANL.2
const AttendanceDevices = lazy(() => import('../pages/devices/AttendanceDevices'))   // D249 ADV.3
const Branches = lazy(() => import('../pages/branches/Branches'))   // D250 MB.3
const BranchEntry = lazy(() => import('../pages/branches/BranchEntry'))
const SuperBranches = lazy(() => import('../pages/super/Branches'))
const StaffDeviceCards = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffDeviceCards })))
const Risk = lazy(() => import('../pages/risk/Risk'))   // D216 RISK.2
const TeacherPayouts = lazy(() => import('../pages/payouts/TeacherPayouts'))   // D223 TPO.2
const MyPayouts = lazy(() => import('../pages/payouts/MyPayouts'))
const SyllabusAdmin = lazy(() => import('../pages/syllabus/SyllabusAdmin'))   // D224 SYL.3
const SyllabusTeacher = lazy(() => import('../pages/syllabus/SyllabusTeacher'))
const StaffLessonPlans = lazy(() => import('../pages/syllabus/StaffLessonPlans'))   // D225
const SyllabusFamily = lazy(() => import('../pages/syllabus/SyllabusFamily'))
const Library = lazy(() => import('../pages/library/Library'))   // D227 LIB.2
const MyLibrary = lazy(() => import('../pages/library/MyLibrary'))
const Transport = lazy(() => import('../pages/transport/Transport'))   // D229 TRN.2
const MyTransport = lazy(() => import('../pages/transport/MyTransport'))
const OnlineClasses = lazy(() => import('../pages/online-class/OnlineClasses'))   // D231 OCL.2
const MyOnlineClasses = lazy(() => import('../pages/online-class/MyOnlineClasses'))
const StaffOnlineClasses = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffOnlineClasses })))
const StaffLibrary = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffLibrary })))
const StaffTransport = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffTransport })))
const StaffHostel = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffHostel })))
const Hostel = lazy(() => import('../pages/hostel/Hostel'))   // D233 HST.2
const MyHostel = lazy(() => import('../pages/hostel/MyHostel'))
const Meetings = lazy(() => import('../pages/meeting/Meetings'))   // D235 MTG.2
const ParentMeetings = lazy(() => import('../pages/meeting/ParentMeetings'))
const Messages = lazy(() => import('../pages/messages/Messages'))   // D374 MSG.1
const StaffMeetings = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffMeetings })))
const Health = lazy(() => import('../pages/health/Health'))   // D235 HLT.2
const TeacherHealth = lazy(() => import('../pages/health/TeacherHealth'))
const ChildHealth = lazy(() => import('../pages/health/ChildHealth'))
const StaffHealth = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffHealth })))
const Behavior = lazy(() => import('../pages/behavior/Behavior'))   // D235 BHV.2
const Scholarships = lazy(() => import('../pages/scholarship/Scholarships'))   // D236 SCH.2
const Visitors = lazy(() => import('../pages/visitor/Visitors'))   // D240 VIS.2
const Competitions = lazy(() => import('../pages/event/Competitions'))   // D242 EVT.2
const Training = lazy(() => import('../pages/cpd/Training'))   // D244 CPD.2
const MyTraining = lazy(() => import('../pages/cpd/MyTraining'))
const StaffTraining = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffTraining })))
const Alumni = lazy(() => import('../pages/alumni/Alumni'))   // D243 ALM.2
const StaffAlumni = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffAlumni })))
const PublicAlumni = lazy(() => import('../pages/public/PublicAlumni'))
const PublicTeachers = lazy(() => import('../pages/public/PublicPeople').then(m => ({ default: m.PublicTeachers })))   // D286 WEB.2
const PublicFounders = lazy(() => import('../pages/public/PublicPeople').then(m => ({ default: m.PublicFounders })))
const PublicFormerStaff = lazy(() => import('../pages/public/PublicPeople').then(m => ({ default: m.PublicFormerStaff })))
const PublicAchievers = lazy(() => import('../pages/public/PublicPeople').then(m => ({ default: m.PublicAchievers })))
const PublicGallery = lazy(() => import('../pages/public/PublicGallery'))   // D364 GAL.1
const PublicTestimonials = lazy(() => import('../pages/public/PublicPeople').then(m => ({ default: m.PublicTestimonials })))
const MyAwards = lazy(() => import('../pages/event/Awards'))
const ChildAwards = lazy(() => import('../pages/event/Awards').then(m => ({ default: m.ChildAwards })))
const StaffCompetitions = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffCompetitions })))
const StaffVisitors = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffVisitors })))
const QbMistakes = lazy(() => import('../pages/student/QbMistakes'))   // D238 MST.2
const MyScholarships = lazy(() => import('../pages/scholarship/FamilyScholarships'))   // D236 SCH.3
const ChildScholarships = lazy(() => import('../pages/scholarship/FamilyScholarships').then(m => ({ default: m.ChildScholarships })))
const StaffScholarships = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffScholarships })))
const ChildBehavior = lazy(() => import('../pages/behavior/ChildBehavior'))
const StaffBehavior = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffBehavior })))
const OnlinePayments = lazy(() => import('../pages/payments/OnlinePayments'))   // D217 OPAY.3
const WalletRecharge = lazy(() => import('../pages/wallet/WalletRecharge'))   // D218 WAL.1
const StudentWallet = lazy(() => import('../pages/wallet/StudentWallet'))   // D218 WAL.3
const WalletRecharges = lazy(() => import('../pages/super/WalletRecharges'))
const SmsSenders = lazy(() => import('../pages/super/SmsSenders'))
const Terminology = lazy(() => import('../pages/admin/settings/Terminology'))   // D374 TERM.1
const Appearance = lazy(() => import('../pages/admin/settings/Appearance'))   // D374 THM.1
const ThemePresets = lazy(() => import('../pages/super/ThemePresets'))
const SuperDomains = lazy(() => import('../pages/super/SuperDomains'))   // D260 SAP.3
const PaymentSettings = lazy(() => import('../pages/payments/PaymentSettings'))
const HifzParent = lazy(() => import('../pages/hifz/HifzParent'))
const MadrasaSettings = lazy(() => import('../pages/admin/MadrasaSettings'))
const PublicCalendar = lazy(() => import('../pages/public/PublicCalendar'))
const SharedFiles = lazy(() => import('../pages/share/SharedFiles'))   // D394 UPL.4
const HomeworkTeacher = lazy(() => import('../pages/homework/HomeworkTeacher'))   // D212 HW.2
const HomeworkStudent = lazy(() => import('../pages/homework/HomeworkStudent'))
const HomeworkParent = lazy(() => import('../pages/homework/HomeworkParent'))
const VerifyDocument = lazy(() => import('../pages/public/VerifyDocument'))
const FeeReceiptPage = lazy(() => import('../pages/public/FeeReceiptPage'))   // D324 FEE.4
const MemoRegister = lazy(() => import('../pages/admin/memo/MemoRegister'))
const MyCovers = lazy(() => import('../pages/substitution/MyCovers'))
const PeriodReport = lazy(() => import('../pages/attendance/PeriodReport'))
const ParentLeave = lazy(() => import('../pages/parent/Leave'))
const ParentTestimonial = lazy(() => import('../pages/parent/Testimonial'))   // D286 WEB.3
const IdCards = lazy(() => import('../pages/cards/IdCards'))
const RoutineBuilder = lazy(() => import('../pages/routine/RoutineBuilder'))   // D193 RTN.1
const MyRoutine = lazy(() => import('../pages/routine/MyRoutine'))
const SupportTickets = lazy(() => import('../pages/support/SupportTickets'))   // D193 SUP.1
const DataExport = lazy(() => import('../pages/export/DataExport'))   // D193 EXP.1
const SuperExports = lazy(() => import('../pages/export/SuperExports'))
const PeopleAccess = lazy(() => import('../pages/admin/access/PeopleAccess'))   // D205 PERM.3
const WebsiteSettings = lazy(() => import('../pages/admin/settings/WebsiteSettings'))   // D202 PUB.3
const Achievers = lazy(() => import('../pages/admin/Achievers'))   // D318 ACH.2
const DomainSettings = lazy(() => import('../pages/admin/settings/DomainSettings'))   // D270 CDM.2
const PublicSite = import('../pages/public/PublicSite')
const PublicRoot = lazy(() => PublicSite.then(m => ({ default: m.PublicRoot })))
const PublicGate = lazy(() => PublicSite.then(m => ({ default: m.PublicGate })))
const PublicAdmission = lazy(() => PublicSite.then(m => ({ default: m.PublicAdmission })))
const NoticesEntry = lazy(() => PublicSite.then(m => ({ default: m.NoticesEntry })))
const GeneralSettings = lazy(() => import('../pages/admin/settings/GeneralSettings'))   // D197 AAD.1 (+ the existing general settings API)
const StudentDashboard = lazy(() => import('../pages/student/Portal').then(m => ({ default: m.StudentDashboard })))   // D195 STP.1
const StudentResults = lazy(() => import('../pages/student/Portal').then(m => ({ default: m.StudentResults })))
const StudentFees = lazy(() => import('../pages/student/Portal').then(m => ({ default: m.StudentFees })))
const StudentAttendance = lazy(() => import('../pages/student/Portal').then(m => ({ default: m.StudentAttendance })))
const FeeLedger   = lazy(() => import('../pages/admin/fees/FeeLedger'))
const FeeReceipts = lazy(() => import('../pages/admin/fees/FeeReceipts'))   // D325 RCT.2
const ExamList    = lazy(() => import('../pages/admin/exams/ExamList'))
const ExamGroupDetail = lazy(() => import('../pages/admin/exams/ExamGroupDetail'))
const ExamDetail  = lazy(() => import('../pages/admin/exams/ExamDetail'))
const ExamFolders = lazy(() => import('../pages/admin/exams/ExamFolders'))   // D323 EXM.1: one exams page (results merged in)
const MarksEntry  = lazy(() => import('../pages/exams/MarksEntry'))
const MyMarks     = lazy(() => import('../pages/teacher/MyMarks'))
const ParentResults = lazy(() => import('../pages/parent/Results'))
const SmsCenter   = lazy(() => import('../pages/admin/sms/SmsCenter'))
const SmsTemplates = lazy(() => import('../pages/admin/sms/SmsTemplates'))   // D374 CPL.1
const SmsCampaigns = lazy(() => import('../pages/admin/sms/SmsCampaigns'))   // D374 CPL.2
const FeeReminders = lazy(() => import('../pages/admin/fees/FeeReminders'))   // D377 DUE.1
const SmsEmergency = lazy(() => import('../pages/admin/sms/SmsEmergency'))   // D374 CPL.3
const SmsSettings = lazy(() => import('../pages/admin/settings/SmsSettings'))
const Reports     = lazy(() => import('../pages/reports/Reports'))
const ParentFees  = lazy(() => import('../pages/parent/Fees'))
const Attendance  = lazy(() => import('../pages/attendance/Take'))
const Notifications = lazy(() => import('../pages/notifications/Notifications'))   // D365 BELL.2
const OpenNotification = lazy(() => import('../pages/notifications/OpenNotification'))
const ParentHome  = lazy(() => import('../pages/parent/Home'))
const ParentAttendance = lazy(() => import('../pages/parent/Attendance'))
const StudentProfile = lazy(() => import('../pages/admin/students/StudentProfile'))
const StudentPrint = lazy(() => import('../pages/admin/students/StudentPrint'))   // D361 PRB.2
const Imports     = lazy(() => import('../pages/admin/settings/Imports'))
const Programs    = lazy(() => import('../pages/admin/academic/Programs'))
const Subjects    = lazy(() => import('../pages/admin/academic/Subjects'))
const BatchList   = lazy(() => import('../pages/admin/batches/BatchList'))
const BatchDetail = lazy(() => import('../pages/admin/batches/BatchDetail'))
const TeacherList = lazy(() => import('../pages/admin/teachers/TeacherList'))
const MyBatches   = lazy(() => import('../pages/teacher/MyBatches'))
const MyAccountProfile = lazy(() => import('../pages/MyAccountProfile'))   // D292 PRF.1
const AdminHandover = lazy(() => import('../pages/admin/handover/AdminHandover'))   // D287 ADH.1
const TeacherStudentsPage = lazy(() => import('../pages/teacher/TeacherStudents').then(m => ({ default: m.TeacherStudents })))
const TeacherStudentProfile = lazy(() => import('../pages/teacher/TeacherStudents').then(m => ({ default: m.TeacherStudentProfile })))
const Landing     = lazy(() => import('../pages/central/Landing'))
const LegalPage   = lazy(() => import('../pages/legal/LegalPage'))
const Signup      = lazy(() => import('../pages/central/Signup'))
const LearnerSignup = lazy(() => import('../pages/central/LearnerSignup'))   // D165 ST.1
const TeacherSignup = lazy(() => import('../pages/central/TeacherSignup'))   // D390 TCH.1
const QbPractice = lazy(() => import('../pages/student/QbPractice'))   // D165 ST.4
const LearnerProfile = lazy(() => import('../pages/learner/LearnerProfile'))   // D165 ST.1
const Institutions      = lazy(() => import('../pages/super/Institutions'))
const InstitutionDetail = lazy(() => import('../pages/super/InstitutionDetail'))
const PlatformSettings  = lazy(() => import('../pages/super/PlatformSettings'))
const PageGuides = lazy(() => import('../pages/super/PageGuides'))   // D350 GDE.2
const QbCurriculum      = lazy(() => import('../pages/super/QbCurriculum'))
const QbWriters         = lazy(() => import('../pages/super/QbWriters'))
const QbPricing         = lazy(() => import('../pages/super/QbPricing'))
const QbBlueprints      = lazy(() => import('../pages/super/QbBlueprints'))   // R2.1.5 (D126 (3))
const QbDashboard       = lazy(() => import('../pages/writer/QbDashboard'))   // R2.1.1 (D110)
const QbFinder          = lazy(() => import('../pages/writer/QbFinder'))   // R2.1.2 (D114 (3))
const QbCommentReplies          = lazy(() => import('../pages/writer/QbCommentReplies'))   // D389 QBL.4
const QbImports         = lazy(() => import('../pages/writer/QbImports'))   // R2.1.3 (D123)
const QbImportReview    = lazy(() => import('../pages/writer/QbImportReview'))
const QbQuestions       = lazy(() => import('../pages/writer/QbQuestions'))
const QbQuestionEdit    = lazy(() => import('../pages/writer/QbQuestionEdit'))
const QbQuestionStart   = lazy(() => import('../pages/writer/QbQuestionStart'))   // D73
const QbContentList     = lazy(() => import('../pages/writer/QbContentList'))
const QbConceptEdit     = lazy(() => import('../pages/writer/QbConceptEdit'))
const QbResourceEdit    = lazy(() => import('../pages/writer/QbResourceEdit'))
const QbLibrary         = lazy(() => import('../pages/qb/QbLibrary'))
const QbSpending        = lazy(() => import('../pages/qb/QbSpending'))
const QbPapers          = lazy(() => import('../pages/qb/QbPapers'))
const QbPaperEdit       = lazy(() => import('../pages/qb/QbPaperEdit'))
const QbOmr             = lazy(() => import('../pages/qb/QbOmr'))
const AiChat            = lazy(() => import('../pages/ai/AiChat'))   // D164 AI-P1.3
const QbExamBatches     = lazy(() => import('../pages/super/QbExamBatches'))   // D165 ST.2
const QbComments        = lazy(() => import('../pages/qb/QbComments'))   // D387 QBL.3
const QbCommentReviews  = lazy(() => import('../pages/super/QbCommentReviews'))   // D387 QBL.3
const QbStudentSources  = lazy(() => import('../pages/super/QbStudentSources'))   // D382 QBSRC.2
const QbBulkUpdate              = lazy(() => import('../pages/super/QbBulkUpdate'))   // D391 QBUP.1
const AiPlatform        = lazy(() => import('../pages/super/AiPlatform'))   // D164 AI-P1.5
const ModulePrices      = lazy(() => import('../pages/super/ModulePrices'))   // D187 SUB.3
const OnlineQuizFees = lazy(() => import('../pages/super/OnlineQuizFees'))   // D247 OQZ.2
const OnlineExams = lazy(() => import('../pages/online-quiz/OnlineExams'))   // D247 OQZ.2
const MyOnlineExams = lazy(() => import('../pages/online-quiz/MyOnlineExams'))   // D247 OQZ.3
const TakeOnlineExam = lazy(() => import('../pages/online-quiz/TakeOnlineExam'))
const StaffOnlineExams = lazy(() => import('../pages/staff/StaffCampus').then(m => ({ default: m.StaffOnlineExams })))
const Coupons           = lazy(() => import('../pages/super/Coupons'))
const SubscriptionStatus = lazy(() => import('../pages/super/SubscriptionStatus'))
const Subscription      = lazy(() => import('../pages/admin/subscription/Subscription'))
const HelpArticles      = lazy(() => import('../pages/ai/HelpArticles'))   // D166 AI-Q4 part 2
const StaffStudents     = lazy(() => import('../pages/staff/StaffStudents').then(m => ({ default: m.StaffStudents })))   // D169 STW.2
const StaffStudentAdd   = lazy(() => import('../pages/staff/StaffStudents').then(m => ({ default: m.StaffStudentAdd })))   // D169 STW.3
const StaffFeeCollect   = lazy(() => import('../pages/staff/StaffStudents').then(m => ({ default: m.StaffFeeCollect })))   // D169 STW.4
const FeeWaivers = lazy(() => import('../pages/admin/fees/FeeWaivers'))   // D275 ADF.4
const StaffFeeWaivers = lazy(() => import('../pages/admin/fees/FeeWaivers').then(m => ({ default: m.StaffFeeWaivers })))   // D275 ADF.4
const StaffAttendance   = lazy(() => import('../pages/staff/StaffStudents').then(m => ({ default: m.StaffAttendance })))   // D169 STW.5
const StaffStudentProfile = lazy(() => import('../pages/staff/StaffStudents').then(m => ({ default: m.StaffStudentProfile })))
const AiReviews         = lazy(() => import('../pages/writer/AiReviews'))   // D164 AI-P1.4
const QbPaperPreview    = lazy(() => import('../pages/qb/QbPaperPreview'))
const QbAllQuestions    = lazy(() => import('../pages/qb/QbAllQuestions'))
const QbStudy           = lazy(() => import('../pages/student/QbStudy'))
const QbStudentQuizzes  = lazy(() => import('../pages/student/QbQuizzes'))
const QbQuizAttempt     = lazy(() => import('../pages/student/QbQuizAttempt'))
const QbQuizAdmin       = lazy(() => import('../pages/super/QbQuizzes'))
const QbPublicQuiz      = lazy(() => import('../pages/public/QbPublicQuiz'))
const QbEarnings        = lazy(() => import('../pages/writer/QbEarnings'))
const QbWithdrawals     = lazy(() => import('../pages/super/QbWithdrawals'))
const DevComponents = import.meta.env.DEV ? lazy(() => import('../pages/dev/Components')) : null   // not in production builds

const S = (C, props) => <Suspense fallback={<Loader type="page" />}><C {...props} /></Suspense>
// Step 3.5: the auth pages exist on both hosts; /change-password needs a login (any role)
const authRoutes = [
  { path: '/login', element: <Login /> },
  { path: '/forgot-password', element: S(ForgotPassword) },
  { path: '/reset-password', element: S(ResetPassword) },
  { path: '/change-password', element: <ProtectedRoute>{S(ChangePassword)}</ProtectedRoute> },
  // Step 8.1 (D27): the privacy policy and the terms, on every host, no login
  { path: '/privacy', element: <Suspense fallback={<Loader type="page" />}><LegalPage doc="privacy" /></Suspense> },
  { path: '/terms', element: <Suspense fallback={<Loader type="page" />}><LegalPage doc="terms" /></Suspense> },
]
// MenuReleaseTest: every menu item a role can see in this release has a route of its own - a built page or, until its step, NotBuilt.
// The paths come from nav/menu.js so a new menu entry cannot silently 404.
const menuPaths = (role, prefix) => [].concat(role).flatMap(r => MENU[r] ?? []).flatMap(i => i.children ?? [i]).map(i => i.path).filter(p => p?.startsWith(prefix + '/'))
const area = (path, role, children) => {
  const built = new Set(children.map(c => c.path))
  const placeholders = [...new Set(menuPaths(role, path))].map(p => p.slice(path.length + 1)).filter(p => !built.has(p))
    .map(p => ({ path: p, element: S(NotBuilt), placeholder: true }))
  return {
    path, element: <ProtectedRoute role={role}><AppShell /></ProtectedRoute>,
    children: [...children, ...placeholders, { path: '*', element: S(NotBuilt) }],
  }
}

export const tenantRoutes = [
  ...authRoutes,
  { path: '/branch-entry', element: S(BranchEntry) },   // D250 MB.3: the head office admin's one-time entry (no login yet)
  area('/admin', 'admin', [
    { path: 'profile', element: S(MyAccountProfile) },   // D292 PRF.1
    { path: 'handover', element: S(AdminHandover) },   // D287 ADH.1
    { path: 'question-bank', element: S(QbAllQuestions) },   // D133/D134: Question Bank opens on All Questions
    { path: 'ai', element: S(AiChat) },   // D164 AI-P1.3
    { path: 'ai-help', element: S(HelpArticles) },   // D166 AI-Q4 part 2
    { path: 'study-materials', element: S(QbLibrary) },   // D134: concepts and resources
    { path: 'question-bank/spending', element: S(QbSpending) },   // QB.7
    { path: 'question-bank/comments', element: S(QbComments) },   // D387 QBL.3
    { path: 'question-bank/papers', element: S(QbPapers) },   // QB.8
    { path: 'question-bank/all-questions', element: S(QbAllQuestions) },   // D133: qbank's All Questions
    { path: 'question-bank/papers/:id', element: S(QbPaperEdit) },
    { path: 'question-bank/papers/:id/omr', element: S(QbOmr) },
    { path: 'question-bank/papers/:id/preview', element: S(QbPaperPreview) },   // D133: print preview with the Paper Controller
    { path: 'dashboard', element: S(Dashboard) },
    { path: 'students', element: S(StudentList) },
    { path: 'students/add', element: S(StudentAdd) },
    { path: 'students/print', element: S(StudentPrint) },   // D361 PRB.2: the whole list on A4
    { path: 'students/:id', element: S(StudentProfile) },
    { path: 'settings/imports', element: S(Imports) },
    { path: 'fees/collect', element: S(FeeCollect) },
    { path: 'fees/categories', element: S(FeeCategories) },
    { path: 'fees/reminders', element: S(FeeReminders) },   // D377 DUE.1
    { path: 'fees/waivers', element: S(FeeWaivers) },   // D275 ADF.4
    { path: 'notices', element: S(AdminNotices) },
    { path: 'exams/admit-cards', element: S(AdmitCards) }, { path: 'exams/result-sheets', element: S(ResultSheets) }, { path: 'leave/students', element: S(StudentLeaves) }, { path: 'students/id-cards', element: S(IdCards) },
    { path: 'academic/routine', element: S(RoutineBuilder) },
    { path: 'academic/calendar', element: S(CalendarAdmin) },   // D213 CAL.1
    { path: 'settings/student-portal', element: S(PortalSettings, { portal: 'student' }) }, { path: 'settings/parent-portal', element: S(PortalSettings, { portal: 'parent' }) },   // D322 ACC.7
    { path: 'academic/syllabus', element: S(SyllabusAdmin) },   // D224 SYL.3
    { path: 'library', element: S(Library) },   // D227 LIB.2
    { path: 'transport', element: S(Transport) },   // D229 TRN.2
    { path: 'online-class', element: S(OnlineClasses) },   // D231 OCL.2
    { path: 'quiz', element: S(OnlineExams) },   // D247 OQZ.2
    { path: 'hostel', element: S(Hostel) },   // D233 HST.2
    { path: 'meetings', element: S(Meetings) },   // D235 MTG.2
    { path: 'health', element: S(Health) },   // D235 HLT.2
    { path: 'behavior', element: S(Behavior) },   // D235 BHV.2
    { path: 'scholarships', element: S(Scholarships) },   // D236 SCH.2
    { path: 'visitors', element: S(Visitors) },   // D240 VIS.2
    { path: 'events', element: S(Competitions) },   // D242 EVT.2
    { path: 'alumni', element: S(Alumni) },   // D243 ALM.2
    { path: 'support', element: S(SupportTickets, { mode: 'institution' }) },
    { path: 'settings/exports', element: S(DataExport) },
    { path: 'settings/general', element: S(GeneralSettings) },
    { path: 'settings/website', element: S(WebsiteSettings) },   // D202 PUB.3
    { path: 'achievers', element: S(Achievers) },   // D318 ACH.2
    { path: 'settings/domain', element: S(DomainSettings) },   // D270 CDM.2
    { path: 'access', element: S(PeopleAccess) },   // D205 PERM.3
    { path: 'admission', element: S(AdmissionCycles) },   // D209 ACY.1
    { path: 'settings/presence', element: S(PresenceSettings) },   // D383 WIFI.2
    { path: 'settings/memo', element: S(MemoSettings) },   // D210 MEMO.1
    { path: 'settings/madrasa', element: S(MadrasaSettings) },   // D214 MAD.1
    { path: 'settings/terminology', element: S(Terminology) },   // D374 TERM.1
    { path: 'settings/appearance', element: S(Appearance) },   // D374 THM.1
    { path: 'hifz', element: S(Hifz) },
    { path: 'analytics', element: S(Analytics, { mode: 'admin' }) },   // D248 ANL.2
    { path: 'devices', element: S(AttendanceDevices, { mode: 'admin' }) },   // D249 ADV.3
    { path: 'settings/branches', element: S(Branches) },   // D250 MB.3
    { path: 'risk', element: S(Risk) },   // D216 RISK.2
    { path: 'teacher-payouts', element: S(TeacherPayouts) },   // D223 TPO.2
    { path: 'library', element: S(Library) },   // D227 LIB.2: the library fines
    { path: 'payments', element: S(OnlinePayments) },   // D217 OPAY.3
    { path: 'settings/payments', element: S(PaymentSettings) },
    { path: 'academic/promotion', element: S(PromotionTc) },   // D210 PTC.1
    { path: 'academic/year-end', element: S(YearEnd) },   // D348 YE.3
    { path: 'academic/next-year', element: S(NextYear) },   // D300 AY.2
    { path: 'academic/roll-setup', element: S(RollSetup) },   // D300 AY.3
    { path: 'academic/year-sections', element: S(YearSections) },   // D306 AY.4
    { path: 'certificates', element: S(Certificates) },   // D210 CERT.1
    { path: 'letters', element: S(Letters) },   // D210 LTR.1
    { path: 'homework', element: S(HomeworkTeacher) },   // D212 HW.2
    { path: 'fees/installments', element: S(Installments) },   // D211 INST.2
    { path: 'memo-register', element: S(MemoRegister) },
    { path: 'fees/dues', element: S(FeeLedger) },
    { path: 'fees/receipts', element: S(FeeReceipts) },   // D325 RCT.2
    { path: 'sms', element: S(SmsCenter) }, { path: 'sms/templates', element: S(SmsTemplates) }, { path: 'sms/campaigns', element: S(SmsCampaigns) }, { path: 'sms/emergency', element: S(SmsEmergency) },
    { path: 'wallet', element: S(WalletRecharge) },   // D218 WAL.1
    { path: 'subscription', element: S(Subscription) },   // D187 SUB.3
    { path: 'settings/sms', element: S(SmsSettings) },
    { path: 'reports', element: S(Reports) },
    { path: 'exams', element: S(ExamFolders) },
    { path: 'exams/old', element: S(ExamList) },
    { path: 'exams/groups/:id', element: S(ExamGroupDetail) },
    { path: 'exams/results', element: <Navigate to="/admin/exams" replace /> },   // D323: old links land on the one page
    { path: 'exams/:id', element: S(ExamDetail) },
    { path: 'exams/:examId/entry/:subjectId', element: S(MarksEntry) },
    { path: 'attendance', element: S(Attendance) }, { path: 'attendance/periods', element: S(PeriodReport) }, { path: 'academic/substitutions', element: S(CoverDesk) }, { path: 'leads', element: S(Leads) },
    { path: 'academic/programs', element: S(Programs) },
    { path: 'academic/subjects', element: S(Subjects) },
    { path: 'batches', element: S(BatchList) },
    { path: 'batches/:id', element: S(BatchDetail) },
    { path: 'teachers', element: S(TeacherList) },
    { path: 'fees/cashbook', element: S(CashBook) }, { path: 'fees/refunds', element: S(Refunds) }, { path: 'expenses', element: S(Expenses) }, { path: 'inventory', element: S(Inventory) },
    { path: 'accounting/vouchers', element: S(AccVouchers) }, { path: 'accounting/accounts', element: S(AccAccounts) }, { path: 'accounting/budgets', element: S(AccBudgets) },
    { path: 'accounting/bank', element: S(AccBank) }, { path: 'accounting/reports', element: S(AccReports) },
    { path: 'hr/staff', element: S(HrStaff) }, { path: 'hr/salary-setup', element: S(HrSetup) }, { path: 'hr/salary-components', element: S(HrComponents) }, { path: 'hr/revisions', element: S(HrRevisions) },
    { path: 'hr/increments', element: S(HrIncrements) }, { path: 'hr/bonus', element: S(HrBonus) }, { path: 'hr/adjustments', element: S(HrAdjustments) }, { path: 'hr/advances', element: S(HrAdvances) },
    { path: 'hr/payroll', element: S(HrPayroll) }, { path: 'hr/pf', element: S(HrPf) }, { path: 'hr/leave', element: S(HrLeave) }, { path: 'hr/attendance', element: S(HrAttendance) }, { path: 'hr/late-days', element: S(HrLate) }, { path: 'hr/reports', element: S(HrReports) }, { path: 'hr/training', element: S(Training) },
    { path: 'staff', element: S(StaffAccounts) },   // D322 ACC.9: departments left the site
    { path: 'donations/donors', element: S(DonDonors) }, { path: 'donations/funds', element: S(DonFunds) }, { path: 'donations/campaigns', element: S(DonCampaigns) }, { path: 'donations', element: S(DonList) },
    // Step 3.4: the component gallery - development builds only (import.meta.env.DEV is false in `vite build`)
    ...(import.meta.env.DEV ? [{ path: 'dev/components', element: S(DevComponents) }] : []),
  ]),
  area('/accountant', 'accountant', [{ path: 'my-attendance', element: S(MyAttendance) },
    { path: 'analytics', element: S(Analytics, { mode: 'accountant' }) },   // D248 ANL.2
    { path: 'teacher-payouts', element: S(TeacherPayouts) },   // D223 TPO.2
    { path: 'payments', element: S(OnlinePayments) },   // D217 OPAY.3 (read only)
    { path: 'dashboard', element: S(Dashboard) },
    { path: 'admission', element: S(AdmissionCycles) },   // D209 ACY.2: the list and cash only
    { path: 'fees/installments', element: S(Installments) },   // D211 INST.2
    { path: 'ai', element: S(AiChat) },   // D166 AI-Q4: the help guide
    { path: 'fees/collect', element: S(FeeCollect) },
    { path: 'fees/dues', element: S(FeeLedger) },
    { path: 'fees/receipts', element: S(FeeReceipts) },   // D325 RCT.2
    { path: 'fees/waivers', element: S(FeeWaivers) },   // D275 ADF.4: list and requests
    { path: 'reports', element: S(Reports) },
    { path: 'cashbook', element: S(CashBook) }, { path: 'refunds', element: S(Refunds) }, { path: 'expenses', element: S(Expenses) }, { path: 'inventory', element: S(Inventory) },
    { path: 'accounting', element: S(AccVouchers) }, { path: 'donations', element: S(DonList) },
    { path: 'hr/payroll', element: S(HrPayroll) }, { path: 'hr/advances', element: S(HrAdvances) }, { path: 'hr/adjustments', element: S(HrAdjustments) }, { path: 'hr/revisions', element: S(HrRevisions) },
  ]),
  area('/teacher', 'teacher', [{ path: 'wallet', element: S(StudentWallet, { base: '/teacher/wallet' }) },   // D390 TCH.1: self-registered teachers
    { path: 'my-attendance', element: S(MyAttendance) }, { path: 'device-cards', element: S(AttendanceDevices, { mode: 'teacher' }) }, { path: 'analytics', element: S(Analytics, { mode: 'teacher' }) }, { path: 'behavior', element: S(Behavior) }, { path: 'health', element: S(TeacherHealth) }, { path: 'meetings', element: S(Meetings) }, { path: 'messages', element: S(Messages) }, { path: 'online-class', element: S(OnlineClasses) }, { path: 'syllabus', element: S(SyllabusTeacher) }, { path: 'payouts', element: S(MyPayouts) }, { path: 'training', element: S(MyTraining) }, { path: 'quiz', element: S(OnlineExams) }, { path: 'risk', element: S(Risk) }, { path: 'hifz', element: S(Hifz) }, { path: 'calendar', element: S(CalendarView) }, { path: 'dashboard', element: S(Dashboard) }, { path: 'referrals', element: S(MyReferrals) }, { path: 'leave/students', element: S(StudentLeaves) }, { path: 'leave', element: S(MyLeave) }, { path: 'periods', element: S(MyPeriods) }, { path: 'substitutions', element: S(MyCovers) }, { path: 'attendance', element: S(Attendance) }, { path: 'batches', element: S(MyBatches) }, { path: 'students', element: S(TeacherStudentsPage) }, { path: 'students/:id', element: S(TeacherStudentProfile) }, { path: 'profile', element: S(MyAccountProfile) }, { path: 'marks', element: S(MyMarks) }, { path: 'exams', element: S(ExamFolders) }, { path: 'roll-setup', element: S(RollSetup) }, { path: 'year-end', element: S(YearEnd) }, { path: 'next-year', element: S(NextYear) }, { path: 'year-sections', element: S(YearSections) }, { path: 'exams/old', element: S(ExamList) }, { path: 'exams/groups/:id', element: S(ExamGroupDetail) }, { path: 'exams/:id', element: S(ExamDetail) }, { path: 'marks/:examId/:subjectId', element: S(MarksEntry) }, { path: 'question-bank', element: S(QbAllQuestions) }, { path: 'materials', element: S(QbLibrary) }, { path: 'question-bank/papers', element: S(QbPapers) }, { path: 'question-bank/all-questions', element: S(QbAllQuestions) }, { path: 'question-bank/papers/:id', element: S(QbPaperEdit) }, { path: 'question-bank/papers/:id/omr', element: S(QbOmr) }, { path: 'question-bank/papers/:id/preview', element: S(QbPaperPreview) }, { path: 'salary', element: S(MySalary) }, { path: 'ai', element: S(AiChat) }, { path: 'routine', element: S(MyRoutine) }, { path: 'homework', element: S(HomeworkTeacher) }]),
  area('/staff', ['institution_staff', 'teacher'], [   // D206 TDM.4: a teacher in department mode uses the staff pages
{ path: 'my-attendance', element: S(MyAttendance) }, { path: 'device-cards', element: S(StaffDeviceCards) }, { path: 'lesson-plans', element: S(StaffLessonPlans) }, { path: 'library', element: S(StaffLibrary) }, { path: 'transport', element: S(StaffTransport) }, { path: 'online-class', element: S(StaffOnlineClasses) }, { path: 'hostel', element: S(StaffHostel) }, { path: 'meetings', element: S(StaffMeetings) }, { path: 'health', element: S(StaffHealth) }, { path: 'behavior', element: S(StaffBehavior) }, { path: 'scholarships', element: S(StaffScholarships) }, { path: 'visitors', element: S(StaffVisitors) }, { path: 'events', element: S(StaffCompetitions) }, { path: 'alumni', element: S(StaffAlumni) }, { path: 'training', element: S(StaffTraining) }, { path: 'quiz', element: S(StaffOnlineExams) }, { path: 'leads', element: S(Leads) }, { path: 'referrals', element: S(MyReferrals) }, { path: 'profile', element: S(MyProfile) }, { path: 'ai', element: S(AiChat) }, { path: 'students', element: S(StaffStudents) }, { path: 'students/new', element: S(StaffStudentAdd) }, { path: 'students/:id', element: S(StaffStudentProfile) }, { path: 'fees/collect', element: S(StaffFeeCollect) }, { path: 'fees/waivers', element: S(StaffFeeWaivers) }, { path: 'attendance', element: S(StaffAttendance) }, { path: 'substitutions', element: S(CoverDesk) }]),   // D201 SUBM.3: the cover desk for staff reviewers   // R3.12 / D88-D91; D168: the help guide; D169 STW.2
  area('/student', 'student', [{ path: 'analytics', element: S(Analytics, { mode: 'student' }) }, { path: 'quiz', element: S(MyOnlineExams) }, { path: 'quiz/:id', element: S(TakeOnlineExam) }, { path: 'awards', element: S(MyAwards) }, { path: 'mistakes', element: S(QbMistakes) }, { path: 'scholarships', element: S(MyScholarships) }, { path: 'syllabus', element: S(SyllabusFamily) }, { path: 'library', element: S(MyLibrary) }, { path: 'transport', element: S(MyTransport) }, { path: 'online-class', element: S(MyOnlineClasses) }, { path: 'hostel', element: S(MyHostel) }, { path: 'wallet', element: S(StudentWallet) }, { path: 'calendar', element: S(CalendarView) }, { path: 'question-bank', element: S(QbStudy) }, { path: 'quizzes', element: S(QbStudentQuizzes) }, { path: 'quizzes/:id', element: S(QbQuizAttempt) }, { path: 'my-class', element: S(LearnerProfile) }, { path: 'practice', element: S(QbPractice) }, { path: 'ai', element: S(AiChat) }, { path: 'routine', element: S(MyRoutine) }, { path: 'dashboard', element: S(StudentDashboard) }, { path: 'results', element: S(StudentResults) }, { path: 'fees', element: S(StudentFees) }, { path: 'attendance', element: S(StudentAttendance) }, { path: 'materials', element: S(QbStudy, { initialTab: 'concepts' }) }, { path: 'homework', element: S(HomeworkStudent) }]),   // D195 STP.1; D165 ST.6: the student assistant   // QB.9 / QB.10: the student portal (other student screens: R1.1)
  area('/parent', 'parent', [
    { path: 'syllabus', element: S(SyllabusFamily) },   // D224 SYL.3
    { path: 'library', element: S(MyLibrary) },   // D227 LIB.2
    { path: 'transport', element: S(MyTransport) },   // D229 TRN.2
    { path: 'online-class', element: S(MyOnlineClasses) },   // D231 OCL.2
    { path: 'quiz', element: S(MyOnlineExams) },   // D247 OQZ.3
    { path: 'hostel', element: S(MyHostel) },   // D233 HST.2
    { path: 'messages', element: S(Messages) },   // D374 MSG.1
    { path: 'meetings', element: S(ParentMeetings) },   // D235 MTG.2
    { path: 'child/health', element: S(ChildHealth) },   // D235 HLT.2
    { path: 'child/behavior', element: S(ChildBehavior) },   // D235 BHV.2
    { path: 'child/scholarships', element: S(ChildScholarships) },   // D236 SCH.3
    { path: 'child/awards', element: S(ChildAwards) },   // D242 EVT.2
    { path: 'dashboard', element: S(ParentHome) },
    { path: 'fees', element: S(ParentFees) },
    { path: 'attendance', element: S(ParentAttendance) },
    { path: 'results', element: S(ParentResults) },
    { path: 'leave', element: S(ParentLeave) },
    { path: 'testimonial', element: S(ParentTestimonial) },   // D286 WEB.3
    { path: 'homework', element: S(HomeworkParent) },   // D212 HW.2
    { path: 'calendar', element: S(CalendarView) },   // D213 CAL.2
    { path: 'hifz', element: S(HifzParent) },   // D214 MAD.1
    { path: 'analytics', element: S(Analytics, { mode: 'parent' }) },   // D248 ANL.2
    { path: 'ai', element: S(AiChat) },   // D166 AI-Q4
  ]),
  // D193 NTC.1: one notice board for the reader roles (the menu links /notices for each of them)
  // D202 PUB.3: signed out, /notices is the public site's notice page (when the site is on); signed in, the readers' board
  { path: '/notices', element: S(NoticesEntry, { board: <ProtectedRoute role={['teacher', 'student', 'parent', 'accountant']}><AppShell /></ProtectedRoute> }), children: [{ index: true, element: S(NoticeBoard) }] },
  // D365 BELL.2: the bell's own page, for all six roles of an institution; the app opens a push at /notifications/open/{id}
  { path: '/notifications', element: <ProtectedRoute role={['admin', 'teacher', 'accountant', 'institution_staff', 'student', 'parent']}><AppShell /></ProtectedRoute>,
    children: [{ index: true, element: S(Notifications) }, { path: 'open/:id', element: S(OpenNotification) }] },
  // D394 (4) UPL.4: a file shared from another app; the service worker (or the Android app) opens this address
  { path: '/share', element: <ProtectedRoute role={['admin', 'teacher', 'accountant', 'institution_staff', 'student', 'parent']}><AppShell /></ProtectedRoute>, children: [{ index: true, element: S(SharedFiles) }] },
  { path: '/admission', element: <Suspense fallback={<Loader type="page" />}><PublicGate><PublicAdmission /></PublicGate></Suspense> },
  { path: '/calendar', element: <Suspense fallback={<Loader type="page" />}><PublicGate><PublicCalendar /></PublicGate></Suspense> },   // D213 CAL.2: the public calendar
  { path: '/alumni', element: <Suspense fallback={<Loader type="page" />}><PublicGate><PublicAlumni /></PublicGate></Suspense> },   // D243 ALM.2: verified alumni, no contact data
  { path: '/teachers', element: <Suspense fallback={<Loader type="page" />}><PublicGate><PublicTeachers /></PublicGate></Suspense> },
  { path: '/founders', element: <Suspense fallback={<Loader type="page" />}><PublicGate><PublicFounders /></PublicGate></Suspense> },
  { path: '/former-staff', element: <Suspense fallback={<Loader type="page" />}><PublicGate><PublicFormerStaff /></PublicGate></Suspense> },
  { path: '/achievers', element: <Suspense fallback={<Loader type="page" />}><PublicGate><PublicAchievers /></PublicGate></Suspense> },
  { path: '/testimonials', element: <Suspense fallback={<Loader type="page" />}><PublicGate><PublicTestimonials /></PublicGate></Suspense> },   // D286 WEB.2: people on the public site
  { path: '/gallery', element: <Suspense fallback={<Loader type="page" />}><PublicGate><PublicGallery /></PublicGate></Suspense> },   // D364 GAL.1
  { path: '/verify/:code', element: <Suspense fallback={<Loader type="page" />}><PublicGate><VerifyDocument /></PublicGate></Suspense> },   // D210 CERT.1: the QR on a certificate / TC
  { path: '/r/:code', element: <Suspense fallback={<Loader type="page" />}><FeeReceiptPage /></Suspense> },   // D324 FEE.4: a receipt's QR page (no login, not indexed)
  { path: '/', element: S(PublicRoot) },   // D202 PUB.3: the public home while the site is on, otherwise /login
  { path: '*', element: <Navigate to="/login" replace /> },
]

// Central host (Step 3.1): landing, signup (Step 5.1 is blocked - placeholder), login, Super Admin (Step 4.7 dashboard, Step 5.3 panel)
export const centralRoutes = [
  { path: '/', element: S(Landing) },
  { path: '/signup', element: S(Signup) },
  { path: '/learner-signup', element: S(LearnerSignup) },   // D165 ST.1
  { path: '/teacher-signup', element: S(TeacherSignup) },   // D390 TCH.1
  // QB.10: the platform's public quizzes, no login
  { path: '/quizzes', element: S(QbPublicQuiz) },
  { path: '/quizzes/:id', element: S(QbPublicQuiz) },
  ...authRoutes,
  area('/super-admin', 'super_admin', [
    { path: 'dashboard', element: S(Dashboard) },
    { path: 'institutions', element: S(Institutions) },
    { path: 'institutions/:id', element: S(InstitutionDetail) },
    { path: 'settings', element: S(PlatformSettings) },
    { path: 'page-guides', element: S(PageGuides) },   // D350 GDE.2
    { path: 'qb/curriculum', element: S(QbCurriculum) },
    { path: 'qb/writers', element: S(QbWriters) },
    { path: 'qb/pricing', element: S(QbPricing) },   // QB.6
    { path: 'qb/blueprints', element: S(QbBlueprints) },   // R2.1.5 (D126)
    { path: 'support', element: S(SupportTickets, { mode: 'super' }) },   // D193 SUP.1
    { path: 'online-payments', element: S(OnlinePayments, { mode: 'super' }) },   // D217 OPAY.3
    { path: 'wallet-recharges', element: S(WalletRecharges) },   // D218 WAL.1
    { path: 'sms-senders', element: S(SmsSenders) },   // D261 SAP.1 (read-only)
    { path: 'theme-presets', element: S(ThemePresets) },   // D260 SAP.2
    { path: 'domains', element: S(SuperDomains) },   // D260 SAP.3
    { path: 'exports', element: S(SuperExports) },   // D193 EXP.1
    { path: 'qb/quizzes', element: S(QbQuizAdmin) },   // QB.10
    { path: 'qb/withdrawals', element: S(QbWithdrawals) },   // QB.10b
    { path: 'ai', element: S(AiPlatform) },   // D164 AI-P1.5
    { path: 'module-prices', element: S(ModulePrices) },   // D187 SUB.3
    { path: 'online-quiz-fees', element: S(OnlineQuizFees) },   // D247 OQZ.2
    { path: 'branches', element: S(SuperBranches) },   // D250 MB.3
    { path: 'coupons', element: S(Coupons) },
    { path: 'subscriptions', element: S(SubscriptionStatus) },
    { path: 'ai-help', element: S(HelpArticles, { mode: 'super' }) },   // D166 AI-Q4 part 2
    { path: 'qb/exam-batches', element: S(QbExamBatches) },   // D165 ST.2
    { path: 'qb/comments', element: S(QbCommentReviews) },   // D387 QBL.3
    { path: 'qb/student-sources', element: S(QbStudentSources) },   // D382 QBSRC.2
    { path: 'qb/updates', element: S(QbBulkUpdate) },   // D391 QBUP.1
  ]),
  // D65 QB.2: the question-bank writers' panel (writers, moderators and the Super Admin)
  area('/writer', ['content_writer', 'content_moderator', 'super_admin'], [
    { path: 'dashboard', element: S(QbDashboard) },
    { path: 'questions', element: S(QbQuestions) },
    { path: 'ai-reviews', element: S(AiReviews) },   // D164 AI-P1.4
    { path: 'comments', element: S(QbCommentReplies) },   // D389 QBL.4
    { path: 'finder', element: S(QbFinder) },
    { path: 'imports', element: S(QbImports) },
    { path: 'imports/:id', element: S(QbImportReview) },
    { path: 'questions/start', element: S(QbQuestionStart) },   // D73: qbank's new-question form, a draft first
    { path: 'questions/:id', element: S(QbQuestionEdit) },
    { path: 'concepts', element: <Suspense fallback={<Loader type="page" />}><QbContentList kind="concepts" /></Suspense> },   // QB.5
    { path: 'concepts/:id', element: S(QbConceptEdit) },
    { path: 'resources', element: <Suspense fallback={<Loader type="page" />}><QbContentList kind="resources" /></Suspense> },
    { path: 'resources/:id', element: S(QbResourceEdit) },
    { path: 'earnings', element: S(QbEarnings) },   // QB.10b (content_writer)
  ]),
  // D365 BELL.3: the bell's own page for the platform's people
  { path: '/notifications', element: <ProtectedRoute role={['super_admin', 'content_writer', 'content_moderator']}><AppShell /></ProtectedRoute>,
    children: [{ index: true, element: S(Notifications) }, { path: 'open/:id', element: S(OpenNotification) }] },
  { path: '*', element: <Navigate to="/login" replace /> },
]

export const makeRouter = (isCentral) => createBrowserRouter(isCentral ? centralRoutes : tenantRoutes)
