<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D322 (7) ACC.9: before departments leave the site, every person's active department duties become admin page ticks, so nobody
// loses work. A duty key "staff.<area>.<verb>" gives the page of that area: edit when any of its keys changes things, view when they
// only read. An existing grant is never lowered. Departments, duties and assignments stay in their tables (nothing deleted).
// Each row is written with its own institution_id, read from the same institution's rows.
return new class extends Migration
{
    private const AREA = [
        'alumni' => 'alumni', 'attendance' => 'attendance', 'batch' => 'batches', 'behavior' => 'behavior', 'bonus_scheme' => 'hr-bonus',
        'cash_book' => 'cashbook', 'cpd' => 'cpd', 'enrollment' => 'students', 'event' => 'events', 'exam' => 'exams', 'expense' => 'expenses',
        'fee' => 'collect', 'fee_refund' => 'refunds', 'fee_waiver' => 'waivers', 'health' => 'health', 'hostel' => 'hostel',
        'increment_batch' => 'hr-increments', 'inventory' => 'inventory', 'lead' => 'leads', 'leave' => 'leave', 'leave_type' => 'leave',
        'leave_substitution' => 'substitution', 'lesson_plan' => 'syllabus', 'library' => 'library', 'meeting' => 'meetings',
        'online_class' => 'online-class', 'online_quiz' => 'quiz', 'program' => 'programs', 'qb_curriculum' => 'question-bank',
        'qb_library' => 'study-materials', 'qb_paper' => 'qb-papers', 'qb_purchase' => 'qb-spending', 'report' => 'reports', 'result' => 'exams',
        'salary_adjustment' => 'hr-adjustments', 'salary_advance' => 'hr-advances', 'salary_component' => 'hr-components',
        'salary_structure' => 'hr-components', 'scholarship' => 'scholarships', 'sms_credit' => 'sms', 'sms_log' => 'sms', 'staff' => 'hr-staff',
        'staff_attendance' => 't-att', 'student' => 'students', 'subject' => 'subjects', 'teacher' => 'teachers', 'teacher_attendance' => 't-att',
        'transport' => 'transport', 'visitor' => 'visitors',
    ];   // not carried: dashboard (own), import, pay_account, salary_revision (never grantable, D322 (4))

    private const READ = ['index', 'read', 'show', 'report', 'mine', 'dues', 'preview', 'receipt', 'for_student', 'students', 'summary',
        'balance', 'range', 'resources', 'resource', 'subjects', 'refundable', 'student_payments', 'quote', 'teacher', 'fees', 'list', 'view'];

    public function up(): void
    {
        $rows = DB::table('department_duty_assignments as a')
            ->join('department_memberships as m', fn ($j) => $j->on('m.id', '=', 'a.membership_id')->on('m.institution_id', '=', 'a.institution_id'))
            ->join('department_duties as d', fn ($j) => $j->on('d.id', '=', 'a.duty_id')->on('d.institution_id', '=', 'a.institution_id'))
            ->join('users as u', fn ($j) => $j->on('u.id', '=', 'm.user_id')->on('u.institution_id', '=', 'a.institution_id'))
            ->where('a.status', 'active')->where('m.status', 'active')->where('d.status', 'active')
            ->whereIn('u.role', ['teacher', 'accountant', 'institution_staff'])
            ->get(['a.institution_id', 'm.user_id', 'd.permission_keys']);
        $want = [];
        foreach ($rows as $r) {
            foreach ((array) json_decode((string) $r->permission_keys, true) as $key) {
                if (!is_string($key) || !preg_match('/^staff\.([a-z_]+)\.([a-z_]+)$/', $key, $m) || !isset(self::AREA[$m[1]])) continue;
                $page = self::AREA[$m[1]];
                $access = in_array($m[2], self::READ, true) ? 'view' : 'edit';
                $k = "{$r->institution_id}:{$r->user_id}:{$page}";
                $want[$k] = ($want[$k] ?? 'view') === 'edit' ? 'edit' : $access;
            }
        }
        foreach ($want as $k => $access) {
            [$institution, $user, $page] = explode(':', $k);
            $q = DB::table('admin_page_grants')->where('institution_id', $institution)->where('user_id', $user)->where('page_key', $page);
            $had = $q->value('access');
            if ($had === null) {
                DB::table('admin_page_grants')->insert(['institution_id' => $institution, 'user_id' => $user, 'page_key' => $page, 'access' => $access, 'created_at' => now(), 'updated_at' => now()]);   // guard:allow(C7) a one-time carry, institution_id from the same institution's rows
            } elseif ($had === 'view' && $access === 'edit') {
                $q->update(['access' => 'edit', 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        // the carried ticks stay: they are the people's work now (D322 (7))
    }
};
