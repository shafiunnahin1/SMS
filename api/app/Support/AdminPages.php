<?php

namespace App\Support;

// D312: the admin menu pages that may be granted, by menu group, with the same keys as frontend/src/nav/menu.js (admin).
// Not listed = real admin only (D322 (4) ACC.8): dashboard and profile (own), subscription, wallet, payment setup, domain, officer
// accounts, the person page, admin handover, SMS sender, imports, payroll / PF / salary revisions, the two portal settings pages.
// Exports and achievers are grantable (D322). A grant saved earlier for a page now off this list no longer opens anything.
final class AdminPages
{
    public const GROUPS = [
        'registration' => ['students', 'teachers', 'hr-staff', 'leads', 'admission', 'id-cards', 'certificates', 'alumni'],
        'attendance-group' => ['attendance', 'period-att', 'student-leave', 'devices'],
        'academic' => ['programs', 'batches', 'next-year', 'roll-setup', 'year-sections', 'subjects', 'routine', 'substitution', 'calendar', 'syllabus', 'homework', 'online-class', 'promotion'],
        'exam-group' => ['results', 'exams', 'question-bank', 'ai', 'qb-papers', 'study-materials', 'qb-spending', 'admit-cards', 'merit-list', 'result-sheets', 'quiz'],
        'fees' => ['collect', 'dues', 'receipts', 'installments', 'categories', 'waivers', 'online', 'refunds', 'scholarships', 'expenses', 'cashbook', 'teacher_payouts', 'payouts', 'acc-vouchers', 'acc-accounts', 'acc-budgets', 'acc-bank', 'acc-reports'],
        'communication' => ['notices', 'letters', 'sms', 'sms-templates', 'sms-campaigns', 'emergency', 'meetings', 'events'],
        'hr' => ['hr-components', 'hr-increments', 'hr-bonus', 'hr-adjustments', 'hr-advances', 'leave', 't-att', 'hr-reports', 'cpd'],
        'campus' => ['library', 'transport', 'gps', 'hostel', 'inventory', 'visitors'],
        'specialised' => ['hifz', 'behavior', 'health', 'risk', 'don-donors', 'don-funds', 'don-campaigns', 'don-list', 'analytics', 'ai-help'],
        'reports' => ['reports'],
        'achievers' => ['achievers'],   // D322 (4) ACC.8
        'settings' => ['general', 'branches', 'appearance', 'website', 'memo', 'madrasa', 'memo-register', 'terms', 'exports', 'support'],
    ];

    /** the users who may hold grants */
    public const ROLES = ['teacher', 'accountant', 'institution_staff'];

    public static function keys(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::GROUPS))));
    }
}
