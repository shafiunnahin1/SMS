<?php

namespace App\Support;

// D90 exact approved action keys. Identity/principal-only routes are never grantable duties.
final class DepartmentPermissionKeys
{
    public const ALL = [
        'staff.attendance.index',
        'staff.attendance.report',
        'staff.attendance.store',
        'staff.attendance.summary',
        'staff.attendance.update',
        'staff.batch.destroy',
        'staff.batch.index',
        'staff.batch.mine',
        'staff.batch.show',
        'staff.batch.store',
        'staff.batch.students',
        'staff.batch.update',
        'staff.bonus_scheme.cancel',
        'staff.bonus_scheme.destroy',
        'staff.bonus_scheme.index',
        'staff.bonus_scheme.preview',
        'staff.bonus_scheme.show',
        'staff.bonus_scheme.store',
        'staff.bonus_scheme.update',
        'staff.cash_book.close',
        'staff.cash_book.range',
        'staff.cash_book.report',
        'staff.cash_book.show',
        'staff.dashboard.accountant',
        'staff.dashboard.teacher',
        'staff.enrollment.end',
        'staff.enrollment.for_student',
        'staff.enrollment.store',
        'staff.enrollment.transfer',
        'staff.enrollment.update',
        'staff.exam.destroy',
        'staff.exam.index',
        'staff.exam.publish',
        'staff.exam.show',
        'staff.exam.store',
        'staff.exam.subjects',
        'staff.exam.update',
        'staff.exam.update_subjects',
        'staff.expense.destroy',
        'staff.expense.index',
        'staff.expense.report',
        'staff.expense.show',
        'staff.expense.store',
        'staff.expense.update',
        'staff.fee.categories',
        'staff.fee.collect',
        'staff.fee.dues',
        'staff.fee.payments',
        'staff.fee.receipt',
        'staff.fee.report',
        'staff.fee.store_category',
        'staff.fee.student_payments',
        'staff.fee.update_category',
        'staff.fee_refund.index',
        'staff.fee_refund.process',
        'staff.fee_refund.refundable',
        'staff.fee_refund.show',
        'staff.fee_refund.store',
        'staff.import.dry_run',
        'staff.import.errors',
        'staff.import.index',
        'staff.import.mapping',
        'staff.import.rollback',
        'staff.import.run',
        'staff.import.show',
        'staff.import.store',
        'staff.import.template',
        'staff.increment_batch.preview',
        'staff.increment_batch.store',
        'staff.leave.apply',
        'staff.leave.balance',
        'staff.leave.cancel_own_pending',
        'staff.leave.index',
        'staff.leave.mine',
        'staff.leave.store',
        'staff.leave_type.index',
        'staff.pay_account.show',
        'staff.program.destroy',
        'staff.program.index',
        'staff.program.show',
        'staff.program.store',
        'staff.program.update',
        'staff.qb_curriculum.class_levels',
        'staff.qb_library.concept',
        'staff.qb_library.concepts',
        'staff.qb_library.curriculum',
        'staff.qb_library.resource',
        'staff.qb_library.resources',
        'staff.qb_paper.destroy',
        'staff.qb_paper.finalize',
        'staff.qb_paper.index',
        'staff.qb_paper.pdf',
        'staff.qb_paper.show',
        'staff.qb_paper.store',
        'staff.qb_paper.update',
        'staff.qb_purchase.buy',
        'staff.qb_purchase.buy_many',
        'staff.qb_purchase.caps',
        'staff.qb_purchase.question',
        'staff.qb_purchase.questions',
        'staff.qb_purchase.quote',
        'staff.qb_purchase.spending',
        'staff.report.attendance',
        'staff.report.dues',
        'staff.report.fees',
        'staff.report.students',
        'staff.result.bulk_store',
        'staff.result.entry_sheet',
        'staff.result.index',
        'staff.result.marksheet',
        'staff.result.update',
        'staff.salary_adjustment.index',
        'staff.salary_adjustment.store',
        'staff.salary_adjustment.suggest_extra_class',
        'staff.salary_advance.disburse',
        'staff.salary_advance.index',
        'staff.salary_advance.mine',
        'staff.salary_advance.show',
        'staff.salary_advance.store',
        'staff.salary_component.destroy',
        'staff.salary_component.index',
        'staff.salary_component.store',
        'staff.salary_component.update',
        'staff.salary_revision.cancel',
        'staff.salary_revision.index',
        'staff.salary_revision.letter',
        'staff.salary_revision.show',
        'staff.salary_revision.store',
        'staff.salary_structure.history',
        'staff.sms_credit.balance',
        'staff.sms_credit.purchase',
        'staff.sms_log.index',
        'staff.staff.index',
        'staff.staff.show',
        'staff.staff_attendance.index',
        'staff.staff_attendance.store',
        'staff.student.destroy',
        'staff.student.index',
        'staff.student.show',
        'staff.student.store',
        'staff.student.update',
        'staff.subject.destroy',
        'staff.subject.index',
        'staff.subject.show',
        'staff.subject.store',
        'staff.subject.update',
        'staff.teacher.index',
        'staff.teacher.show',
        'staff.teacher_attendance.index',
        'staff.teacher_attendance.store',
    ];

    /** D102: the nine R3.9 inventory keys; kept apart so ALL stays exactly the D90 contract's 150 options */
    public const D102 = [
        'staff.inventory.item_destroy',
        'staff.inventory.item_index',
        'staff.inventory.item_store',
        'staff.inventory.item_update',
        'staff.inventory.ledger',
        'staff.inventory.movement',
        'staff.inventory.receipt',
        'staff.inventory.report',
        'staff.inventory.stock',
    ];

    /** D204 GAP.3: department staff working admission leads - one key each, none implies another; delete and convert are never duties */
    public const D204 = [
        'staff.lead.create',
        'staff.lead.read',
        'staff.lead.update',
    ];

    /** D201 SUBM.3: department staff as cover reviewers - no key implies another; nominate / accept / decline are never duties */
    public const D201 = [
        'staff.leave_substitution.clear_offer',
        'staff.leave_substitution.offer',
        'staff.leave_substitution.read',
        'staff.leave_substitution.refresh_source',
    ];

    /** D225: department staff working lesson plans - one key each, none implies another */
    public const D225 = [
        'staff.lesson_plan.create',
        'staff.lesson_plan.delete',
        'staff.lesson_plan.mark',
        'staff.lesson_plan.read',
        'staff.lesson_plan.update',
    ];

    /** D235: department staff keeping the behaviour log - read does not imply manage */
    /** D247: department staff keeping online exams - read does not imply manage */
    public const D247_ONLINE_QUIZ = [
        'staff.online_quiz.manage',
        'staff.online_quiz.read',
    ];

    /** D244: department staff keeping teacher training (CPD) - read does not imply manage */
    public const D244_CPD = [
        'staff.cpd.manage',
        'staff.cpd.read',
    ];

    /** D243: department staff keeping alumni - read does not imply manage */
    public const D243_ALUMNI = [
        'staff.alumni.manage',
        'staff.alumni.read',
    ];

    /** D242: department staff running event competitions - read does not imply manage */
    public const D242_EVENT = [
        'staff.event.manage',
        'staff.event.read',
    ];

    /** D240: department staff keeping the visitor log - read does not imply manage */
    public const D240_VISITOR = [
        'staff.visitor.manage',
        'staff.visitor.read',
    ];

    /** D275 ADF.3: fee discounts - staff list them and only request one; the principal (admin) decides */
    public const D275_FEE_WAIVER = [
        'staff.fee_waiver.index',
        'staff.fee_waiver.request',
    ];

    /** D236: department staff keeping scholarships - read does not imply manage */
    public const D236_SCHOLARSHIP = [
        'staff.scholarship.manage',
        'staff.scholarship.read',
    ];

    public const D235_BEHAVIOR = [
        'staff.behavior.manage',
        'staff.behavior.read',
    ];

    /** D235: department staff keeping health records - read does not imply manage */
    public const D235_HEALTH = [
        'staff.health.manage',
        'staff.health.read',
    ];

    /** D235: department staff running parent meetings - read does not imply manage */
    public const D235_MEETING = [
        'staff.meeting.manage',
        'staff.meeting.read',
    ];

    /** D233: department staff running the hostel - read does not imply manage */
    public const D233 = [
        'staff.hostel.manage',
        'staff.hostel.read',
    ];

    /** D231: department staff running online classes - read does not imply manage */
    public const D231 = [
        'staff.online_class.manage',
        'staff.online_class.read',
    ];

    /** D229: department staff running transport - read does not imply manage */
    public const D229 = [
        'staff.transport.manage',
        'staff.transport.read',
    ];

    /** D227: department staff running the library - one key each, none implies another */
    public const D227 = [
        'staff.library.circulate',
        'staff.library.manage',
        'staff.library.read',
    ];

    /** every key a duty may hold: the D90 contract plus owner-approved later additions */
    public static function known(): array
    {
        return [...self::ALL, ...self::D102, ...self::D201, ...self::D204, ...self::D225, ...self::D227, ...self::D229, ...self::D231, ...self::D233, ...self::D235_MEETING, ...self::D235_HEALTH, ...self::D235_BEHAVIOR, ...self::D236_SCHOLARSHIP, ...self::D240_VISITOR, ...self::D242_EVENT, ...self::D243_ALUMNI, ...self::D244_CPD, ...self::D247_ONLINE_QUIZ, ...self::D275_FEE_WAIVER];
    }
}
