<?php

namespace App\Support;

/**
 * D374 (4) CPL.1: every SMS the system writes by itself. For each: the SMS event it belongs to (SmsEventPolicy; null = always on), the
 * language line with the text sent today, its words (the name the admin sees => the name in the language line) and the words that must stay.
 * Security messages (codes, a changed phone or e-mail) are not here: they are not reworded.
 */
final class SmsTextCatalog
{
    private const PERIOD = ['date' => 'date', 'time' => 'time', 'class' => 'class', 'subject' => 'subject'];

    public const TEXTS = [
        'absent_alert'        => ['attendance_absent', 'sms.absent', ['student_name' => 'name', 'date' => 'date', 'batch' => 'batch'], ['student_name', 'date']],
        'fee_receipt'         => ['fee_paid', 'sms.fee_received', ['amount' => 'amount', 'receipt_no' => 'receipt'], ['amount', 'receipt_no']],
        'installment_before'  => ['fee_due_reminder', 'sms.installment_before', ['installment_no' => 'no', 'amount' => 'amount', 'date' => 'date'], ['amount', 'date']],
        'installment_overdue' => ['fee_due_reminder', 'sms.installment_overdue', ['installment_no' => 'no', 'amount' => 'amount', 'date' => 'date'], ['amount', 'date']],
        'fee_due'             => [null, 'sms.fee_due', ['student_name' => 'name', 'due_amount' => 'amount'], ['student_name', 'due_amount']],   // D377 DUE.1: sent from its own page, no D208 mode
        'fee_refund'          => ['fee_refund', 'refund.sms', ['amount' => 'amount', 'receipt_no' => 'receipt'], ['amount', 'receipt_no']],
        'result'              => ['result_published', 'sms.result', ['institution' => 'institution', 'student_name' => 'name', 'exam' => 'exam', 'total' => 'total', 'full_marks' => 'full',
            'percentage' => 'percentage', 'rank' => 'rank'], ['student_name', 'exam']],
        'result_gpa'          => ['result_published', 'sms.result_gpa', ['gpa' => 'gpa'], ['gpa']],
        'result_corrected'    => ['result_published', 'sms.result_corrected', ['exam' => 'exam', 'student_name' => 'name', 'subject' => 'subject', 'before' => 'before', 'after' => 'after',
            'total' => 'total', 'rank' => 'rank'], ['exam', 'student_name', 'subject', 'after']],
        'marks_reminder_soon'  => [null, 'exams.reminder.soon', ['exam' => 'exam', 'subject' => 'subject', 'deadline' => 'deadline'], ['subject', 'deadline']],
        'marks_reminder_today' => [null, 'exams.reminder.today', ['exam' => 'exam', 'subject' => 'subject', 'deadline' => 'deadline'], ['subject', 'deadline']],
        'student_leave_approved' => ['student_leave', 'leave.approved', ['student_name' => 'name', 'from' => 'from', 'to' => 'to'], ['student_name']],
        'student_leave_rejected' => ['student_leave', 'leave.rejected', ['student_name' => 'name', 'from' => 'from', 'to' => 'to'], ['student_name']],
        'risk_parent_notice'  => ['risk_parent_notice', 'risk.parent_sms', ['student_name' => 'name'], ['student_name']],
        'homework_new'        => ['homework_new', 'homework.sms', ['subject' => 'subject', 'title' => 'title', 'date' => 'date'], ['title']],
        'holiday_new'         => ['holiday_new', 'calendar.holiday_sms', ['title' => 'title', 'dates' => 'dates'], ['dates']],
        'roll_published'      => ['roll_published', 'years.roll_sms', ['student_name' => 'name', 'year' => 'year', 'program' => 'class', 'roll' => 'roll', 'section' => 'section'], ['student_name', 'roll']],
        'admission_new_lead'  => ['admission_new_lead', 'messages.public_admission_sms', ['applicant_name' => 'name', 'phone' => 'phone'], ['applicant_name', 'phone']],
        'admission_selected'  => ['admission_result', 'admission.sms.selected', ['cycle' => 'cycle', 'application_no' => 'no', 'date' => 'date'], ['application_no', 'date']],
        'admission_waiting'   => ['admission_result', 'admission.sms.waiting', ['cycle' => 'cycle', 'application_no' => 'no'], ['application_no']],
        'admission_rejected'  => ['admission_result', 'admission.sms.rejected', ['cycle' => 'cycle', 'application_no' => 'no'], ['application_no']],
        'staff_leave_requested' => ['staff_leave', 'hr.sms_requested', [], []],
        'staff_leave_approved'  => ['staff_leave', 'hr.sms_approved', [], []],
        'staff_leave_rejected'  => ['staff_leave', 'hr.sms_rejected', [], []],
        'staff_leave_cancelled' => ['staff_leave', 'hr.sms_cancelled', [], []],
        'salary_updated'      => ['salary', 'salary.updated', [], []],
        'salary_decrement'    => ['salary', 'salary.decrement_notice', [], []],
        'cover_offer_created' => ['substitution', 'substitution.offer_created', self::PERIOD + ['original_teacher' => 'original'], ['date', 'time', 'class']],
        'cover_assigned'      => ['substitution', 'substitution.cover_assigned', self::PERIOD + ['original_teacher' => 'original'], ['date', 'time', 'class']],   // D366 LCR.2
        'cover_replaced'      => ['substitution', 'substitution.cover_replaced', self::PERIOD + ['original_teacher' => 'original'], ['date', 'time', 'class']],
        'cover_offer_accepted' => ['substitution', 'substitution.offer_accepted', self::PERIOD + ['cover_teacher' => 'substitute'], ['date', 'time', 'class']],
        'cover_offer_declined' => ['substitution', 'substitution.offer_declined', self::PERIOD, ['date', 'time', 'class']],
        'cover_cleared'       => ['substitution', 'substitution.cover_cleared', self::PERIOD, ['date', 'time', 'class']],
        'cover_source_invalidated' => ['substitution', 'substitution.source_invalidated', self::PERIOD, ['date', 'time', 'class']],
        'cover_substitute_leave_invalidated' => ['substitution', 'substitution.substitute_leave_invalidated', self::PERIOD, ['date', 'time', 'class']],
        'cover_leave_cancelled' => ['substitution', 'substitution.leave_cancelled', self::PERIOD, ['date', 'time', 'class']],
        'cover_leave_rejected' => ['substitution', 'substitution.leave_rejected', self::PERIOD, ['date', 'time', 'class']],
        'cover_source_refreshed' => ['substitution', 'substitution.source_refreshed', self::PERIOD, ['date', 'time', 'class']],
    ];

    /** the words of an institution's own text: what a campaign can fill in for each guardian or staff member (CPL.2) */
    public const OWN_WORDS = ['student_name', 'guardian_name', 'program', 'batch', 'due_amount', 'date', 'institution', 'short_name'];

    public const OWN_CATEGORIES = ['promotional', 'emergency'];

    public static function event(string $code): ?string { return self::TEXTS[$code][0]; }

    public static function line(string $code): string { return self::TEXTS[$code][1]; }

    /** @return string[] */
    public static function words(?string $code): array { return $code === null ? self::OWN_WORDS : array_keys(self::TEXTS[$code][2]); }

    /** @return string[] */
    public static function required(?string $code): array { return $code === null ? [] : self::TEXTS[$code][3]; }

    /** the text sent today, with {word} in place of Laravel's :word */
    public static function original(string $code, string $locale): string
    {
        $text = (string) __(self::line($code), [], $locale);
        $map = [];
        foreach (self::TEXTS[$code][2] as $word => $var) $map[":{$var}"] = '{' . $word . '}';
        return strtr($text, $map);   // the longest name first, as strtr does
    }
}
