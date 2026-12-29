// D365 BELL.2: the page a bell message opens. The website decides this, so the phone app only opens /notifications/open/{id}. A type leads to
// a page of the person's own menu (by the menu keys, first match), so a module that is off, a page not ticked or a page the
// institution hid is never opened; then, and for an unknown type, the message stays on the "all notifications" page (null).
const SUBSCRIPTION = ['subscription']
const MARKS = ['marks', 'exams']
export const PAGES = {
  attendance_absent: ['attendance'], fee_paid: ['fees'], fee_due_reminder: ['fees'], result_published: ['results'],
  // the accountant's notice board has no menu item of its own, only its address
  notice_new: (data, role) => (role === 'accountant' ? ['/notices'] : ['mine:notices', 'notices']),
  homework_new: ['homework'], homework_graded: ['homework'], holiday_new: ['calendar'], leave_substitution: ['substitutions', 'substitution'],
  // a request goes to the approvers' page, a decision to the page of one's own leave
  staff_leave: (data) => (data?.status === 'requested' ? ['admin:leave'] : ['mine:leave', 'leave']),
  student_leave: (data, role) => (role === 'parent' ? ['leave'] : ['student-leave']),
  online_class_scheduled: ['online-class'], online_class_retimed: ['online-class'], online_class_cancelled: ['online-class'],
  online_exam_published: ['quiz'], online_exam_cancelled: ['quiz'], library_overdue: ['library'], hostel_absent: ['hostel'],
  message_new: ['mine:messages', 'messages'],
  meeting_requested: ['meetings'], meeting_confirmed: ['meetings'], meeting_retimed: ['meetings'], meeting_cancelled: ['meetings'],
  meeting_parent_requested: ['meetings'], meeting_parent_retime: ['meetings'], meeting_parent_cancelled: ['meetings'], meeting_reminder: ['meetings'],
  behavior_note: ['behavior'], scholarship_decision: ['scholarships'], event_result: ['awards'], exam_marks: MARKS, marks_reminder: MARKS,
  salary_revision: ['mine:salary', 'mine:hr-payroll'], salary_paid: ['mine:salary', 'mine:hr-payroll'], fee_refund: ['fees'], teacher_payout_paid: ['mine:payouts', 'mine:teacher_payouts'], cpd_enrolled: ['training', 'cpd'], risk_high: ['risk'],
  admission_lead: ['leads'], device_silent: ['devices'], syllabus_digest: ['syllabus'], domain_purchase: ['domain'], wallet_recharge: ['wallet'],
  subscription_invoice: SUBSCRIPTION, subscription_grace: SUBSCRIPTION, subscription_renew_remind: SUBSCRIPTION, subscription_renew_short: SUBSCRIPTION,
  support_reply: ['support'], ai_review: ['ai'],
  // PUSH.3 part 2 (a birthday, a duty and a section have no page of their own)
  exam_routine: ['calendar'], routine_changed: ['routine'], event_notice: ['calendar'], salary_advance: ['mine:salary', 'mine:hr-payroll'],
  attendance_missing: ['attendance'], receipt_cancelled: ['fees'], fee_waiver: ['waivers'], homework_submitted: ['homework'],
  payroll_waiting: (data) => (data?.of === 'payouts' ? ['admin:teacher_payouts', 'admin:payouts'] : ['admin:hr-payroll']),
  transport_seat: ['transport'], hostel_seat: ['hostel'], sms_low: ['wallet'],
  // PUSH.3 part 3 (a seat, a certificate, a promotion, changed access and the account have no page of their own)
  result_corrected: ['results'], online_exam_graded: ['quiz'], online_exam_retimed: ['quiz'], online_exam_restored: ['quiz'], hostel_bill: ['fees'],
  exam_tomorrow: ['calendar'], event_tomorrow: ['calendar'], book_due: ['library'],
  notice_reminder: (data, role) => (role === 'accountant' ? ['/notices'] : ['mine:notices', 'notices']), cpd_cancelled: ['training', 'cpd'],
  presence_off: ['mine:my-attendance', 'mine:t-att'], presence_silent: ['mine:my-attendance', 'mine:t-att'],   // D383 WIFI.2
  presence_request: ['mine:my-attendance', 'mine:t-att'], presence_in: ['mine:my-attendance', 'mine:t-att'], presence_out: ['mine:my-attendance', 'mine:t-att'], presence_edited: ['mine:my-attendance', 'mine:t-att'],   // D383 WIFI.6
  request_waiting: (data) => ({ refund: ['refunds'], scholarship: ['admin:scholarships'], testimonial: ['website'], training: ['cpd'], attendance: ['admin:t-att'], phone: ['presence'] })[data?.of] ?? [],
  payment_review: ['online'], stock_low: ['inventory'], domain_state: ['domain'], admin_new: ['handover'], import_finished: ['imports'],
  // PUSH.3 part 4 (settings_changed carries the menu key of the page)
  attendance_present: ['attendance'], attendance_late: ['attendance'], hifz_entry: ['hifz'], cashbook_closed: ['cashbook'], cashbook_reopened: ['cashbook'], voucher_reversed: ['acc-vouchers'],
  qb_list_due: ['question-bank'],   // D387 QBL.2
  qb_comment_reply: ['question-bank'],   // D389 QBL.4
  finance_daily: (data) => (data?.expenses ? ['expenses', 'acc-vouchers'] : ['acc-vouchers', 'expenses']), settings_changed: (data) => (data?.page ? [data.page] : []),
}

// BELL.3: the messages of the platform's own people on the central host; their push has its own list of events (PlatformPush, D378 WPUSH.3), so they are kept apart
export const CENTRAL_PAGES = {
  qb_reviewed: (data) => [`${data?.of}s`], qb_waiting: (data) => [data?.of === 'question' ? 'review' : `review-${data?.of}s`], qb_withdrawal: ['earnings'], qb_rates: ['earnings'],
  qb_withdrawal_new: ['qb-withdrawals'], institution_new: ['institutions'], admin_changed: ['institutions'], wallet_request: ['wallet-recharges'], support_new: ['support'], support_urgent: ['support'],
}

const bare = (key) => key.replace(/^(admin|mine):/, '')

/** @param nav the person's menu as AppShell builds it (groups with children, or single items) */
export function targetOf(message, role, nav = []) {
  const wanted = PAGES[message?.type] ?? CENTRAL_PAGES[message?.type]
  if (!wanted) return null
  const items = nav.flatMap(i => i.children ?? [i]).filter(i => i.path)
  for (const key of typeof wanted === 'function' ? wanted(message.data, role) : wanted) {
    if (key.startsWith('/')) return key
    const hit = items.find(i => i.key === key) ?? items.find(i => bare(i.key) === bare(key) && fits(key, i.path))
    if (hit) return hit.path + (message.type === 'qb_list_due' && message.data?.list_id ? `?list=${Number(message.data.list_id)}`
      : message.type === 'qb_comment_reply' && message.data?.question_id ? `?question=${Number(message.data.question_id)}` : '')
  }
  return null
}

// an own page takes the key of its admin twin in the merged menu (my salary = hr-payroll), so its address tells them apart:
// "admin:" asks for the page under /admin, "mine:" for one's own; a plain key takes either
const fits = (key, path) => (key.startsWith('admin:') ? path.startsWith('/admin/') : key.startsWith('mine:') ? !path.startsWith('/admin/') : true)
