<?php

namespace App\Support;

/**
 * D365 (4d): one list of everything the system records (the `AuditLog` action names) with who is told about it in the bell and by
 * push, or why nobody is. A new audited action must be added here: NoticeCatalogTest and tests/TestCase.php fail without it.
 * Names are written in full. The task beside a line is the one that sends the message; `now` = it is sent (before D365, or built
 * since by PUSH.3).
 */
final class NoticeCatalog
{
    /** in-app message type => the module it belongs to (module off = nobody is told) */
    public const MODULES = [
        'presence_in' => 'teacher_attendance', 'presence_off' => 'teacher_attendance', 'presence_silent' => 'teacher_attendance', 'presence_out' => 'teacher_attendance', 'presence_request' => 'teacher_attendance',   // D383 WIFI.1
        'emergency_alert' => 'sms',   // D374 CPL.3
        'qb_list_due' => 'question_bank',   // D387 (2) QBL.2
        'qb_comment_reply' => 'question_bank',   // D389 QBL.4
        'attendance_absent' => 'attendance', 'fee_paid' => 'fees', 'fee_due_reminder' => 'fees', 'result_published' => 'exams', 'notice_new' => 'notices',
        'homework_new' => 'homework', 'holiday_new' => 'academic_calendar', 'staff_leave' => 'hr_payroll', 'leave_substitution' => 'substitution',
        'salary_paid' => 'hr_payroll', 'fee_refund' => 'fees',
        'exam_routine' => 'exams', 'routine_changed' => 'routine', 'event_notice' => 'academic_calendar', 'salary_advance' => 'hr_payroll', 'attendance_missing' => 'attendance', 'receipt_cancelled' => 'fees', 'fee_waiver' => 'fees',
        'homework_submitted' => 'homework', 'transport_seat' => 'transport', 'hostel_seat' => 'hostel',
        'result_corrected' => 'exams', 'online_exam_graded' => 'online_quiz', 'online_exam_retimed' => 'online_quiz', 'online_exam_restored' => 'online_quiz', 'seat_plan' => 'exams', 'hostel_bill' => 'hostel',
        'exam_tomorrow' => 'exams', 'event_tomorrow' => 'academic_calendar', 'book_due' => 'library', 'notice_reminder' => 'notices', 'cpd_cancelled' => 'cpd', 'stock_low' => 'inventory',
        'attendance_present' => 'attendance', 'attendance_late' => 'attendance', 'hifz_entry' => 'hifz', 'cashbook_closed' => 'cashbook', 'cashbook_reopened' => 'cashbook', 'voucher_reversed' => 'accounting',
    ];

    /** action => [task, who is told] */
    public const TOLD = [
        'attendance_request.sent' => ['now', 'whoever may enter the attendance'], 'attendance_request.approved' => ['now', 'whoever asked'], 'attendance_request.rejected' => ['now', 'whoever asked'], 'attendance.cancelled' => ['now', 'the person of the row'], 'attendance.late_excused' => ['now', 'the person of the row'], 'attendance.late_excuse_taken_back' => ['now', 'the person of the row'],   // D383 WIFI.6
        'salary.rules' => self::SETTINGS,   // D400 PRL.3
        'holiday.weekly' => self::SETTINGS, 'hours.updated' => self::SETTINGS,   // D386 HRS.1, HRS.2
        'presence.settings' => self::SETTINGS, 'presence.phone_registered' => ['now', 'the admins, when it waits for them'],   // D383 WIFI.1
        'presence.phone_approved' => ['now', 'the owner of the phone'], 'presence.phone_refused' => ['now', 'the owner of the phone'], 'presence.phone_revoked' => ['now', 'the owner of the phone'],
        'fee_reminder.settings' => self::SETTINGS, 'fee_reminder.choice' => self::SETTINGS,   // D377 DUE.2
        'examinee_fees.head' => self::SETTINGS, 'examinee_fees.first_stage' => self::SETTINGS,   // D397 BRD.1
        'past_year_dues.set' => self::SETTINGS,   // D399 YR.3
        'fee_reminder.sent' => ['now', 'the parents of the students, by bell and push; by SMS as chosen'], 'fee_reminder.sms_now' => ['now', 'the families that have not seen it, by SMS'],   // D377 DUE.1
        'sms_emergency.sent' => ['now', 'the parents or the staff it is for, by SMS, bell and push'], 'sms_emergency.all_clear' => ['now', 'the same people'],   // D374 CPL.3
        // the first ten events (D365 (4))
        'attendance.marked' => ['BELL.1', 'parents: absent, present or late, on a changed status'],
        'installment.paid' => ['BELL.1', 'parents'],
        'result_sheet.published' => ['BELL.1', 'students with a result, their parents'],
        'notice.created' => ['BELL.1', 'the audience of the notice, at its publish time'],
        'notice.updated' => ['BELL.1', 'people a changed audience adds; a changed text tells nobody again'],
        'homework.created' => ['now', 'students and parents of the class'],
        'holiday.created' => ['BELL.1', 'everyone'],
        'roll_list.published' => ['now', 'students and parents'],
        'leave.requested' => ['BELL.1', 'everyone who may approve leave'],
        'leave.approved' => ['BELL.1', 'the applicant'], 'leave.rejected' => ['BELL.1', 'the applicant'], 'leave.cancelled' => ['BELL.1', 'the applicant'],

        // told before D365 (draft, part A)
        'homework.graded' => ['now', 'student and parents'],
        'exam.marks_approve' => ['now', 'the subject teacher or the admins, whoever acts next'],
        'exam.marks_reject' => ['now', 'the subject teacher or the admins, whoever acts next'],
        'exam.marks_reopen' => ['now', 'the subject teacher or the admins, whoever acts next'],
        'exam.marks_request' => ['now', 'the subject teacher or the admins, whoever acts next'],
        'exam.marks_submit' => ['now', 'the subject teacher or the admins, whoever acts next'],
        'online_class.cancelled' => ['now', 'students and parents of the class'],
        'online_class.created' => ['now', 'students and parents of the class'],
        'online_class.updated' => ['now', 'students and parents of the class'],
        'online_exam.published' => ['now', 'students and parents'], 'online_exam.attempt_cancelled' => ['now', 'student and parents'],
        'meeting.cancelled' => ['now', 'the parent and the teacher of the meeting'],
        'meeting.confirmed' => ['now', 'the parent and the teacher of the meeting'],
        'meeting.parent_asked_retime' => ['now', 'the parent and the teacher of the meeting'],
        'meeting.parent_cancelled' => ['now', 'the parent and the teacher of the meeting'],
        'meeting.parent_requested' => ['now', 'the parent and the teacher of the meeting'],
        'meeting.requested' => ['now', 'the parent and the teacher of the meeting'],
        'meeting.updated' => ['now', 'the parent and the teacher of the meeting'],
        'student_leave.approved' => ['now', 'the parent'], 'student_leave.rejected' => ['now', 'the parent'], 'student_leave.cancelled' => ['now', 'the parent'],
        'behavior.parent_told' => ['now', 'parents'],
        'hostel.attendance' => ['now', 'parents of a child absent at night'],
        'scholarship.approved' => ['now', 'parents'], 'scholarship.rejected' => ['now', 'parents'],
        'event.result_added' => ['now', 'student and parents'],
        'cpd.enrolled' => ['now', 'the teacher'],
        'salary.revision.applied' => ['now', 'the employee'],
        'teacher_payout.paid' => ['now', 'the teacher'],
        'ai.review_rewritten' => ['now', 'the person who asked'],
        'wallet.cash_recharged' => ['now', 'the owner of the wallet'], 'wallet.cash_reversed' => ['now', 'the owner of the wallet'],
        'wallet.recharge_approved' => ['now', 'the person who asked'], 'wallet.recharge_rejected' => ['now', 'the person who asked'],

        // parts B and C
        'salary.payroll.paid' => ['now', 'the employees paid'],
        'refund.processed' => ['now', 'parents'],
        'event.created' => ['now', 'the people the event is for'],
        'salary.advance.approved' => ['now', 'the employee'], 'salary.advance.rejected' => ['now', 'the employee'],

        // part D
        'fee_receipt.cancelled' => ['now', 'parents'], 'fee_receipt.corrected' => ['now', 'parents: the new receipt is told as a payment'],
        'fee_waiver.created' => ['now', 'who may decide, when it is a request'], 'fee_waiver.approved' => ['now', 'the person who asked'], 'fee_waiver.rejected' => ['now', 'the person who asked'],
        'holiday.updated' => ['now', 'the people told before'], 'holiday.deleted' => ['now', 'the people told before'],
        'event.updated' => ['now', 'the people told before'], 'event.deleted' => ['now', 'the people told before'],
        'exam.deleted' => ['now', 'the people told of its routine'],
        'homework.submitted' => ['now', 'the teacher, once a day for each homework'],
        'salary.payroll.reviewed' => ['now', 'admins (waiting for approval)'], 'teacher_payout.generated' => ['now', 'admins (waiting for approval)'],
        'department_duty_assignment.granted' => ['now', 'the person'],
        'year_section.transferred' => ['now', 'student and parents who know the old section from the roll list'], 'year_section.divided' => ['now', 'the same'],
        'enrollment.section_changed' => ['now', 'student and parents, when they had a section already'],
        'transport.assigned' => ['now', 'student and parents'], 'transport.ended' => ['now', 'student and parents; a move is told once, as the new route'],
        'hostel.allocated' => ['now', 'student and parents'], 'hostel.checked_out' => ['now', 'student and parents; a move is told once, as the new room'],

        // part E
        'exam.result_corrected' => ['now', 'student and parents'],
        'online_exam.graded' => ['now', 'student and parents'], 'online_exam.updated' => ['now', 'students and parents, when a published exam gets another time'],
        'online_exam.attempt_restored' => ['now', 'student and parents'],
        'seat_plan.generated' => ['now', 'student and parents'], 'seat_plan.moved' => ['now', 'student and parents'],
        'certificate.issued' => ['now', 'student and parents'], 'tc.issued' => ['now', 'student and parents'],
        'students.promoted' => ['now', 'student and parents'],
        'year_student.promotion' => ['now', 'student and parents'],
        'year_student.special_promotion' => ['now', 'student and parents'],
        'hostel.mess_closed' => ['now', 'parents (the monthly bill)'],
        'admin_page_grants.user' => ['now', 'the person'], 'attendance.grant_given' => ['now', 'the person'], 'attendance.grant_revoked' => ['now', 'the person'],
        'cpd.training_cancelled' => ['now', 'the teachers in it'],
        'refund.requested' => ['now', 'people who may decide'], 'scholarship.applied' => ['now', 'people who may decide'],
        'site.testimonial_sent' => ['now', 'people who may decide'], 'cpd.self_reported' => ['now', 'people who may decide'],
        'online_payment.needs_review' => ['now', 'admins and the super admin'],
        'inventory.issue' => ['now', 'admins, when the stock reaches the reorder level'], 'inventory.sale' => ['now', 'admins, when the stock reaches the reorder level'],
        'inventory.damage' => ['now', 'admins, when the stock reaches the reorder level'],
        'domain.activated' => ['now', 'admins'], 'domain.failed' => ['now', 'admins'],
        'admin.handover.created' => ['now', 'admins and the super admin'],
        'import.run' => ['now', 'the person who started it (finished or failed)'],
        'auth.locked' => ['now', 'the account owner'], 'profile.contact_changed' => ['now', 'the account owner'],

        // part F
        'hifz.created' => ['now', 'parents, once a day'], 'hifz.updated' => ['now', 'parents, once a day'],
        'cashbook.closed' => ['now', 'admins and accountants'],
        'cashbook.reopened' => ['now', 'admins and accountants'],
        'accounting.voucher.reversed' => ['now', 'admins and accountants'],
        'accounting.voucher.created' => ['now', 'admins and accountants, one count a day'], 'expense.created' => ['now', 'admins and accountants, one count a day'],
        'accounting.settings.updated' => self::SETTINGS, 'admission_fee_methods.updated' => self::SETTINGS, 'ai.review_setting' => self::SETTINGS, 'calendar.settings' => self::SETTINGS,
        'hifz.settings' => self::SETTINGS, 'hostel.mess_settings' => self::SETTINGS, 'institution.updated' => self::SETTINGS, 'institution.renamed' => self::SETTINGS, 'legal_text.published' => self::SETTINGS, 'library.settings' => self::SETTINGS,
        'memo_settings.updated' => self::SETTINGS, 'payment_gateway.disabled' => self::SETTINGS, 'payment_gateway.saved' => self::SETTINGS,
        'portal_page_settings.parent' => self::SETTINGS,
        'portal_page_settings.student' => self::SETTINGS,
        'risk.settings' => self::SETTINGS,
        'push_settings.updated' => self::SETTINGS, 'alarm.settings' => self::SETTINGS,   // D386 WAKE.1
        'sms_events.updated' => self::SETTINGS,
        'sms_template.created' => self::SETTINGS, 'sms_template.updated' => self::SETTINGS,   // D374 CPL.1
        'sms_sender.removed' => self::SETTINGS,
        'sms_sender.updated' => self::SETTINGS,
        'subscription.auto_renew' => self::SETTINGS,
        'syllabus.settings' => self::SETTINGS,
        'teacher_features.institution' => self::SETTINGS,
        'teacher_features.user' => self::SETTINGS,
        'theme.updated' => self::SETTINGS,
        'website.hero_uploaded' => self::SETTINGS,
        'website.updated' => self::SETTINGS,
        'fee_structure.class_amounts' => self::SETTINGS,
        'leave_type.created' => self::SETTINGS,
        'leave_type.updated' => self::SETTINGS,
        'qb.concept.published' => self::WRITER, 'qb.concept.rejected' => self::WRITER, 'qb.question.published' => self::WRITER, 'qb.question.rejected' => self::WRITER,
        'qb.resource.published' => self::WRITER, 'qb.resource.rejected' => self::WRITER, 'qb.withdrawal.paid' => self::WRITER, 'qb.withdrawal.rejected' => self::WRITER,
        'qb.writer.updated' => self::WRITER, 'qb.writer_settings.updated' => self::WRITER,
        'qb.concept.submitted' => self::MODERATOR, 'qb.question.submitted' => self::MODERATOR, 'qb.resource.submitted' => self::MODERATOR, 'qb.import.submitted' => self::MODERATOR,
        'institution.created' => ['now', 'the super admin'], 'wallet.recharge_requested' => ['now', 'the super admin'],
        'domain_purchase.expired' => ['now', 'the admins of the institution and the super admin'],
        'domain_purchase.paid' => ['now', 'the admins of the institution and the super admin'],
        'domain_purchase.refunded' => ['now', 'the admins of the institution and the super admin'],
        'domain_purchase.registered' => ['now', 'the admins of the institution and the super admin'],
        'domain_purchase.removed' => ['now', 'the admins of the institution and the super admin'],
        'domain_purchase.renewal_paid' => ['now', 'the admins of the institution and the super admin'],
        'domain_purchase.renewed' => ['now', 'the admins of the institution and the super admin'],
        'domain_purchase.settings_set' => ['now', 'the admins of the institution and the super admin'],
        'qb.withdrawal.requested' => ['now', 'the super admin'],
    ];

    private const SETTINGS = ['now', 'every admin: who changed which page, never a value'];
    private const WRITER = ['now', 'the question-bank writer'];
    private const MODERATOR = ['now', 'the moderators, together every four hours'];

    /** why nobody is told => actions */
    public const NONE = [
        'left out by the owner (D365): books in and out, health records, visitors' => [
            'health.updated', 'library.issued', 'library.returned', 'visitor.checked_in', 'visitor.checked_out', 'visitor.corrected',
        ],
        'another message of the same work already tells the person, or nothing is final yet' => [
            'leave.draft_discarded',   // D366 LCR.1: the teachers who were asked are told by the cover notice
            'online_class.completed', 'meeting.completed',
            'admin.handover.stepped_down', 'attendance.staff_corrected', 'attendance.staff_saved', 'behavior.logged', 'domain.dns_verified', 'exam.result_sms_run', 'homework.paper_marked',
            'institution.registration_reviewed', 'notice.announced', 'online_payment.initiated', 'online_payment.review_accept_as_paid', 'online_payment.review_mark_refunded', 'online_payment.success',
            'roll_setup.applied', 'roll_setup.locked', 'roll_setup.manual', 'roll_setup.saved', 'roll_setup.unlocked', 'salary.revision.approved', 'subscription.paid', 'teacher_payout.approved',
        ],
        "not in the owner's list of D365: the change is seen on its own page (a message needs a new decision)" => [
            'exam.marks_deleted', 'qb.caps.updated', 'qb_comments.on', 'qb_comments.off',
            'behavior.corrected', 'certificate.cancelled', 'cpd.training_corrected', 'department_duty_assignment.revoked', 'department_membership.created', 'department_membership.updated',
            'domain.disabled', 'enrollment.roll_changed', 'event.attendance', 'event.result_corrected', 'event.result_removed', 'expense.cancelled', 'expense.corrected', 'fee_waiver.ended',
            'fees.due_block_exempted', 'fees.due_block_exemption_removed', 'hifz.deleted', 'homework.deleted', 'homework.updated', 'hostel.mess_adjusted', 'installment.due_changed',
            'installment_plan.created', 'letter.cancelled', 'letter.issued', 'memo.cancelled', 'memo.issued', 'notice.deleted', 'online_exam.deleted', 'refund.approved', 'refund.rejected',
            'risk.acknowledged', 'risk.resolved', 'salary.advance.disbursed', 'salary.advance.requested', 'salary.payroll.item_hold', 'salary.payroll.item_release', 'salary.payroll.payment_failed',
            'salary.revision.cancelled', 'salary.revision.rejected', 'scholarship.revoked', 'site.testimonial_approved', 'site.testimonial_rejected', 'sms_wallet.recharged', 'student.updated_by_staff', 'student.password_shown', 'student.password_renewed',
            'student.updated_by_teacher', 'tc.cancelled', 'user_wallet.recharged', 'wallet.gift_coupon_created', 'wallet.gift_coupon_stopped', 'wallet.gift_redeemed', 'wallet.welcome_offer_created', 'wallet.welcome_offer_off', 'wallet.welcome_offer_on', 'year_section.created', 'year_section.rolls', 'year_student.joined', 'student.genders_filled', 'year_student.cancelled', 'year_student.state',
        ],
        'the person has no account yet; admission results go by SMS' => [
            'activation.delivery_pending', 'activation.issued', 'activation.verified', 'admission.admitted', 'admission.completed', 'admission.confirmed', 'admission.declined', 'admission.promoted',
            'admission.result_sms', 'admission_cycle.closed', 'admission_cycle.created', 'admission_cycle.frozen', 'admission_cycle.lottery', 'admission_cycle.marks_saved', 'admission_cycle.merit_list',
            'admission_cycle.opened', 'admission_cycle.recommitted', 'admission_cycle.updated', 'lead.converted', 'lead.referrer_changed', 'person_credential.created', 'person_credential.imported',
        ],
        'set-up and record keeping: whoever did it sees the result at once' => [
            'academic_year.created', 'academic_year.moves_confirmed', 'academic_year.set_current', 'accounting.bank.matched', 'accounting.bank.unmatched', 'accounting.budget.approved', 'accounting.budget.created',
            'accounting.budget.lines', 'accounting.repost', 'accounting.voucher.posted', 'ai.help.approved', 'ai.help.created', 'ai.help.edited', 'alumni.added', 'alumni.deleted',
            'alumni.directory', 'alumni.unverified', 'alumni.updated', 'alumni.verified', 'attendance_device.created', 'attendance_device.disabled', 'attendance_device.secret_rotated',
            'attendance_device.updated', 'consent.presence.acknowledged', 'presence.network_saved', 'presence.network_revoked', 'presence.gap_decided', 'attendance_request.withdrawn', 'consent.granted', 'consent.revoked', 'cpd.completed', 'cpd.program_created', 'cpd.program_updated', 'department.archived', 'department.created',
            'department.updated', 'department_duty.created', 'department_duty.updated', 'device_punch.assigned', 'domain.added', 'domain.primary', 'domain.removed', 'donation.donor.created',
            'donation.donor.deleted', 'donation.donor.statement', 'donation.fund.created', 'donation.receipt', 'donation.received', 'donation.reversed', 'exam.batch_set', 'exam.mcq_imported', 'exam.paper_linked',
            'exam.paper_unlinked', 'exam.subject_removed', 'hostel.bazar_added', 'hostel.bazar_reversed', 'hostel.created', 'hostel.meals_marked', 'hostel.mess_member', 'hostel.removed',
            'hostel.room_added', 'hostel.room_removed', 'hostel.room_updated', 'hostel.updated', 'hostel.visitor_in', 'hostel.visitor_updated', 'import.rolled_back', 'import.uploaded',
            'inventory.adjust', 'inventory.item_created', 'inventory.item_removed', 'inventory.item_updated', 'inventory.receive', 'inventory.return', 'lesson_plan.skipped', 'lesson_plan.taught',
            'library.book_added', 'library.book_removed', 'library.book_updated', 'library.fine_collected', 'library.fine_waived', 'online_exam.created', 'online_exam.question_added',
            'online_exam.question_removed', 'online_exam.questions_bulk', 'online_exam.recordings_viewed', 'payment_gateway.tested', 'profile.updated', 'salary.account.updated',
            'salary.adjustment.approved', 'salary.adjustment.cancelled', 'salary.adjustment.created', 'salary.advance.skipped', 'salary.advance.written_off', 'salary.bonus.applied',
            'salary.bonus.saved', 'salary.component.deleted', 'salary.component.saved', 'salary.payroll.approved', 'salary.payroll.created', 'salary.payroll.downloaded', 'salary.payroll.final_started', 'salary.payroll.recomputed',
            'salary.pf.interest', 'salary.pf.statement', 'salary.revision.proposed', 'scholarship.closed', 'scholarship.created', 'scholarship.updated', 'site.achiever_added', 'site.achiever_removed',
            'site.achiever_updated', 'site.album_added', 'site.album_deleted', 'site.album_updated', 'site.person_added', 'site.person_removed', 'site.person_updated', 'site.photo_added',
            'site.photo_deleted', 'site.testimonial_removed', 'sms.discarded', 'sms.sent_manually', 'sms_campaign.cancelled', 'sms_campaign.scheduled', 'sms_campaign.sent', 'sms_campaign.stopped', 'staff.created', 'staff.deleted', 'staff.updated', 'staff_account.activated',
            'staff_account.activation_issued', 'staff_account.created', 'staff_account.profile_updated', 'staff_account.updated', 'student.anonymized', 'student.exported', 'student.id_converted',
            'student.referrer_changed', 'syllabus.cloned', 'syllabus.covered', 'syllabus.from_question_bank', 'syllabus.uncovered', 'syllabus.unit_created', 'syllabus.unit_deleted',
            'syllabus.unit_updated', 'teacher_payout.edited', 'transport.route_added', 'transport.route_removed', 'transport.route_updated', 'transport.stop_added', 'transport.stop_removed',
            'transport.stop_updated', 'transport.vehicle_added', 'transport.vehicle_removed', 'transport.vehicle_updated', 'year_student.admission', 'year_student.repeat',
        ],
        'a security or access record, read in the audit log' => [
            'auth.force_logout', 'auth.tokens_revoked', 'auth.unlocked', 'branch.entry_requested', 'branch.head_office_action', 'branch.head_office_entered', 'branch.head_office_left',
            'branch.linked', 'branch.unlinked', 'messages.opened', 'mobile_device.revoked', 'staff_mode.reviewed', 'staff_mode.switched', 'tenant.backup_requested', 'tenant.export_downloaded', 'tenant.export_requested',
            'tenant.imported', 'tenant.purged',
        ],
        'work of the platform itself, no institution user is concerned' => [
            'ai.platform_settings', 'coupon.active', 'coupon.created', 'coupon.paused', 'coupon.redeemed', 'institution.activated', 'institution.suspended', 'landing.video_set',
            'lead_payment.cash', 'lead_payment.reversed', 'migration.qbank.platform_account', 'module_price.set', 'online_quiz.fees_set', 'page_guide.updated', 'platform.logo_set', 'platform.sms_settings',
            'platform.super_admin_created', 'platform.super_admin_updated', 'sms_wallet.adjusted', 'theme_preset.created', 'theme_preset.deleted', 'theme_preset.updated', 'wallet.bangla_qr_set', 'wallet.channel_qr_set', 'wallet.channel_set', 'wallet.instructions_updated',
        ],
        'question-bank editing, seen on its own page' => [
            'qb_comment.hidden', 'qb_comment.restored',   // D387 QBL.3
            'qb.blueprint.created', 'qb.bought', 'qb.chapters.created', 'qb.chapters.deleted', 'qb.chapters.updated', 'qb.class-levels.created', 'qb.class-levels.deleted', 'qb.class-levels.updated',
            'qb.curriculum-nodes.created', 'qb.curriculum-nodes.deleted', 'qb.curriculum-nodes.updated', 'qb.curriculum-versions.created', 'qb.curriculum-versions.deleted', 'qb.curriculum-versions.updated',
            'qb.exam_batch_created', 'qb.exam_batch_updated', 'qb.graph_dataset.created', 'qb.graph_dataset.deleted', 'qb.graph_dataset.updated', 'qb.import.created', 'qb.import.editor_draft_opened',
            'qb.import.finalized', 'qb.paper.finalized', 'qb.paper.revised', 'qb.paper.sets_added', 'qb.paper.sets_deleted', 'qb.price.created', 'qb.price_rule.created', 'qb.price_rule.updated',
            'qb.question.updated_from_file', 'qb.quiz.created', 'qb.quiz.updated', 'qb.quiz_package.created', 'qb.quiz_package.updated', 'qb.student_order.paid', 'qb.student_sources', 'qb.subjects.created', 'qb.subjects.deleted', 'qb.subjects.updated',
            'qb.topics.created', 'qb.topics.deleted', 'qb.topics.updated', 'qb.writer.created',
        ],
    ];

    /** events that are not audited but send a message => [task, who is told] */
    public const UNAUDITED = [
        'fee paid at the counter or online' => ['BELL.1', 'parents'], 'fee due reminder' => ['BELL.1', 'parents'], 'exam result published' => ['BELL.1', 'students with a result, their parents'],
        'cover request, answer, assignment, change' => ['BELL.1', 'the teachers concerned'], 'student leave request' => ['now', 'the class teacher'],
        'support ticket' => ['now', 'the person who asked; the super admin'], 'subscription invoice and expiry' => ['now', 'admins'], 'attendance machine silent' => ['now', 'admins'],
        'weekly syllabus digest' => ['now', 'admins'],
        'student at risk' => ['now', 'the class teacher'],
        'library book overdue' => ['now', 'student and parents'],
        'message between a parent and a teacher' => ['now', 'the other side; never the text'],
        'meeting reminder' => ['now', 'the parent'],
        'exam routine published' => ['now', 'students and parents'],
        'own class routine changed' => ['now', 'the teacher'],
        'classes without attendance' => ['now', 'admins and people with the attendance page, once a day'],
        'birthday' => ['now', 'student and parents, 08:00'],
        'day-before reminder: exam, event, book due' => ['now', 'student and parents; an event: everybody it is for'],
        'notice not read before its deadline' => ['now', 'the person'],
        'SMS balance low' => ['now', 'admins'], 'password changed' => ['now', 'the account owner'],
    ];

    /** the line for an action: [task, who] when somebody is told, the reason when nobody is, null when the action is not listed */
    public static function find(string $action): array|string|null
    {
        if (isset(self::TOLD[$action])) return self::TOLD[$action];
        foreach (self::NONE as $why => $actions) if (in_array($action, $actions, true)) return $why;
        return null;
    }
}
