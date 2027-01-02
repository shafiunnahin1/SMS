<?php

namespace App\Services\Privacy;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, Institution};
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\{Cache, DB, Storage};

// docs/legal/privacy-and-consent.md section 5.3 (D27: `tenant:purge`, by manual approval only). An institution that has been
// suspended or expired for 30+ days can be removed completely: every row with its institution_id (children first, ORDER),
// the users' tokens and one-time codes, both disks' institutions/{id}/ folders, its cache keys, and finally the institution.
// What remains is one platform audit row with counts only - no personal data. Cannot be undone (backups age out in 30 days).
class TenantPurgeService
{
    public const WAIT_DAYS = 30;

    /** Every table with an institution_id, children before parents (FK order). TenantPurgeFilesTest fails when a new one is missing. */
    public const ORDER = [
        'leave_substitution_events', 'leave_substitution_slots', 'leave_substitution_operations',   // D200 SUBL.1: history first (FKs to departments, leaves, users, teachers, routines)
        'account_activation_requests', 'institution_registrations',
        'department_duty_assignments', 'department_memberships', 'department_duties', 'institution_departments',
        'staff_attendance_grants', 'learner_profiles', 'ai_attachments', 'ai_answer_reveals', 'ai_reviews', 'ai_messages', 'ai_conversations', 'ai_answer_bank', 'ai_help_articles', 'exam_result_sms', 'exam_mark_submissions', 'exam_papers', 'qb_paper_items', 'qb_paper_sections', 'qb_paper_variants', 'qb_omr_scans', 'qb_omr_forms', 'qb_paper_revisions', 'qb_papers', 'qb_paper_folders', 'qb_quiz_attempts', 'qb_practice_attempts', 'qb_student_package_access', 'qb_student_scope_access', 'qb_student_unlocks',   // D165 learner profiles; D65 question bank; D127 scans/forms before papers
        'qb_student_orders', 'qb_unlocks', 'qb_teacher_unlocks',   // D390 TCH.2 (FK users)
        'qb_student_list_items', 'qb_student_lists', 'qb_question_reads',   // D387 QBL.1 (FK users)
        'qb_question_comment_reports', 'qb_question_comments',   // D387 QBL.3 (FK users); a reply of another institution stays, without its parent
        'salary_adjustments', 'salary_advances', 'donations', 'donation_campaigns', 'donation_funds', 'donors', 'budget_lines', 'budgets', 'voucher_lines', 'vouchers', 'ledger_accounts', 'provident_fund_entries', 'payroll_items', 'payroll_runs', 'salary_structure_lines', 'salary_structures', 'salary_revisions', 'salary_components', 'salary_pay_accounts', 'bonus_schemes',
        'leave_applications', 'leave_types', 'staff_mapping_reviews', 'staff_attendances', 'teacher_attendances', 'staff_members',
        'inventory_movements', 'inventory_items',   // R3.9 store: movements reference items
        'domain_purchases',   // D281 CDM.3: before institution_domains and sms_credit_transactions (FKs to both)
        'institution_domains',   // D270 CDM.1 (FK institutions); the daily sweep already removed their Cloudflare hostnames
        'staff_attendance_requests', 'presence_gaps', 'presence_events', 'presence_networks',   // D383 WIFI.1
        'mobile_devices',   // D273 RM.1 (FK users); later RM tables (sync, presence) go before it - docs/database/migrations.md
        'institution_legal_texts',   // D379 LGL.1 (FK users)
        'gallery_items', 'gallery_albums',   // D364 GAL.1
        'site_testimonials', 'site_achievers', 'site_people',   // D286 WEB.1 (FKs to students, users)
        'teacher_feature_overrides', 'admin_page_grants', 'portal_page_settings', 'messages', 'device_punches', 'person_credentials', 'attendance_devices', 'exam_attempt_recordings', 'exam_attempts', 'exam_questions', 'online_exams', 'teacher_trainings', 'training_programs', 'alumni', 'event_results', 'visitor_logs', 'scholarship_applications', 'scholarships', 'behavior_logs', 'student_health_records', 'parent_meetings', 'hostel_attendance', 'hostel_visitors', 'hostel_mess_bills', 'hostel_mess_months', 'hostel_mess_bazar', 'hostel_meal_offs', 'hostel_allocations', 'hostel_rooms', 'hostels', 'online_classes', 'student_transport', 'route_stops', 'transport_routes', 'vehicles', 'book_issues', 'books', 'syllabus_coverage', 'lesson_plans', 'syllabus_units', 'teacher_payouts', 'wallet_gift_redemptions', 'wallet_gift_transactions', 'user_wallet_transactions', 'user_wallets', 'wallet_recharge_requests', 'institution_payment_gateways', 'risk_flags', 'hifz_records', 'exam_seat_plans', 'event_registrations', 'institution_events', 'homework_submissions', 'homeworks', 'fee_installments', 'fee_installment_plans', 'official_letters', 'certificates', 'tc_certificates', 'memo_numbers', 'memo_files', 'admission_draws', 'lead_payments', 'admission_cycles', 'admission_leads', 'routine_blocks', 'period_attendances', 'student_leave_requests', 'guide_dismissals', 'final_results', 'result_sheets', 'due_block_exemptions', 'tenant_exports', 'support_ticket_messages', 'support_tickets', 'notice_receipts', 'notices', 'routines', 'fee_receipt_cancellations', 'fee_receipt_carries', 'fee_receipt_links', 'fee_refunds', 'cash_book_closings', 'cash_book_periods', 'expenses', 'results', 'exam_subjects', 'attendances', 'fee_waivers', 'fee_payments', 'online_payments', 'fee_structures', 'consents', 'parent_student', 'roll_setups', 'year_students', 'enrollments',   // D300 AY.2: year_students -> enrollments, batches, students
        'import_rows', 'import_jobs', 'sms_logs', 'sms_campaigns', 'sms_templates', 'sms_credit_transactions', 'batch_teachers', 'teacher_subjects', 'subject_groups', 'exams', 'exam_group_programs', 'exam_groups',   // D297 EXG.1: exams -> exam_groups; programs after
        'fee_reminder_students',   // D377 DUE.2
        'students', 'batches', 'academic_groups', 'subjects', 'teachers', 'programs',   // D296: batches -> academic_groups
        'fee_categories', 'holidays', 'academic_years',
        'coupon_redemptions', 'subscription_invoice_lines', 'institution_module_subscriptions', 'subscription_invoices', 'payments', 'audit_logs', 'users',   // D187 lines before invoices
    ];

    /** Since when the institution has been out of service: the last suspension (audit) or the subscription's expiry */
    public function inactiveSince(Institution $i): ?Carbon
    {
        if ($i->status === 'suspended') {
            $at = AuditLog::anyInstitution()->where('institution_id', $i->id)->where('action', 'institution.suspended')->max('created_at');
            return $at ? Carbon::parse($at) : null;
        }
        return $i->status === 'expired' ? $i->subscription_expires_at : null;
    }

    public function eligible(Institution $i): bool
    {
        $since = $this->inactiveSince($i);
        return $since !== null && $since->lte(now()->subDays(self::WAIT_DAYS));
    }

    /** Institutions that may be purged now */
    public function candidates()
    {
        return Institution::whereIn('status', ['suspended', 'expired'])->orderBy('id')->get()->filter(fn ($i) => $this->eligible($i))->values();
    }

    /** What a purge would remove: rows per table and files on each disk */
    public function dryRun(Institution $i): array
    {
        $this->assertEligible($i);
        return ['tables' => collect(self::ORDER)->mapWithKeys(fn ($t) => [$t => DB::table($t)->where('institution_id', $i->id)->count()])->all(),
            'files' => $this->files($i)];
    }

    public function execute(Institution $i, int $by): array
    {
        $this->assertEligible($i);
        $userIds = DB::table('users')->where('institution_id', $i->id)->pluck('id');
        $files = $this->files($i);
        $counts = DB::transaction(function () use ($i, $userIds) {
            $counts = [];
            DB::table('personal_access_tokens')->where('tokenable_type', \App\Models\User::class)->whereIn('tokenable_id', $userIds)->delete();
            // D90: activation evidence references OTP rows and must be purged first.
            $counts['account_activation_requests'] = DB::table('account_activation_requests')->where('institution_id', $i->id)->delete();
            DB::table('otp_tokens')->whereIn('user_id', $userIds)->delete();
            foreach (self::ORDER as $t) {
                if ($t === 'account_activation_requests') continue;
                if ($t === 'users') DB::table('institutions')->where('id', $i->id)->update(['switched_by' => null]);
                if ($t === 'qb_paper_folders') DB::table($t)->where('institution_id', $i->id)->update(['parent_id' => null]);   // D126: folders point at folders
                if ($t === 'expenses') {
                    // D27 approved full-tenant purge: immutable expense ledger children precede their parents.
                    $counts[$t] = 0;
                    DB::table($t)->where('institution_id', $i->id)->orderByDesc('id')->chunkByIdDesc(500, function ($rows) use ($t, $i, &$counts) {
                        foreach ($rows as $row) $counts[$t] += DB::table($t)->where('institution_id', $i->id)->where('id', $row->id)->delete();
                    });
                } else $counts[$t] = DB::table($t)->where('institution_id', $i->id)->delete();
            }
            DB::table('institutions')->where('id', $i->id)->delete();
            return $counts;
        });
        foreach (['private', 'public'] as $disk) Storage::disk($disk)->deleteDirectory("institutions/{$i->id}");
        foreach (["bootstrap:{$i->id}", "theme:{$i->id}", "current_year:{$i->id}", 'tenant:host:' . $i->slug . '.' . config('tenancy.base_domain')] as $key) Cache::forget($key);

        // the platform's own record: counts and who, never names (section 5.3 step 4)
        AuditLog::anyInstitution()->create(['institution_id' => null, 'user_id' => $by, 'action' => 'tenant.purged', 'model' => 'Institution', 'model_id' => $i->id,
            'new_data' => ['rows' => array_sum($counts), 'tables' => array_filter($counts), 'files' => $files], 'ip_address' => request()?->ip()]);
        return ['tables' => $counts, 'files' => $files];
    }

    private function assertEligible(Institution $i): void
    {
        if (!$this->eligible($i)) throw new BusinessException('not suspended or expired for 30 days', 'purge_not_eligible', 422, ['days' => self::WAIT_DAYS]);
    }

    private function files(Institution $i): array
    {
        return collect(['private', 'public'])->mapWithKeys(fn ($d) => [$d => count(Storage::disk($d)->allFiles("institutions/{$i->id}"))])->all();
    }
}
