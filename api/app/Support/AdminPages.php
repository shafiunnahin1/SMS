<?php

namespace App\Support;

// D312: the admin menu pages that may be granted, by menu group, with the same keys as frontend/src/nav/menu.js (admin).
// Not listed = real admin only: dashboard and profile (own), departments, person access, admin handover, staff mode, officer
// accounts (logins and passwords), domain, payment setup, exports, subscription and wallet.
final class AdminPages
{
    public const GROUPS = [
        'registration' => ['students', 'teachers', 'hr-staff', 'leads', 'admission', 'id-cards', 'certificates', 'alumni'],
        'attendance-group' => ['attendance', 'period-att', 'student-leave', 'devices'],
        'academic' => ['programs', 'batches', 'next-year', 'roll-setup', 'year-sections', 'subjects', 'routine', 'substitution', 'calendar', 'syllabus', 'homework', 'online-class', 'promotion'],
        'exam-group' => ['results', 'exams', 'question-bank', 'ai', 'qb-papers', 'study-materials', 'qb-spending', 'admit-cards', 'merit-list', 'result-sheets', 'quiz'],
        'fees' => ['collect', 'dues', 'installments', 'categories', 'waivers', 'online', 'refunds', 'scholarships', 'expenses', 'cashbook', 'teacher_payouts', 'payouts', 'acc-vouchers', 'acc-accounts', 'acc-budgets', 'acc-bank', 'acc-reports'],
        'communication' => ['notices', 'letters', 'sms', 'sms-templates', 'sms-campaigns', 'emergency', 'meetings', 'events'],
        'hr' => ['hr-components', 'hr-revisions', 'hr-increments', 'hr-bonus', 'hr-adjustments', 'hr-advances', 'hr-payroll', 'hr-pf', 'leave', 't-att', 'hr-reports', 'cpd'],
        'campus' => ['library', 'transport', 'gps', 'hostel', 'inventory', 'visitors'],
        'specialised' => ['hifz', 'behavior', 'health', 'risk', 'don-donors', 'don-funds', 'don-campaigns', 'don-list', 'analytics', 'ai-help'],
        'reports' => ['reports'],
        'settings' => ['general', 'branches', 'appearance', 'website', 'sms-sender', 'memo', 'madrasa', 'memo-register', 'terms', 'imports', 'support'],
    ];

    /** the users who may hold grants */
    public const ROLES = ['teacher', 'accountant', 'institution_staff'];

    public static function keys(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::GROUPS))));
    }
}
