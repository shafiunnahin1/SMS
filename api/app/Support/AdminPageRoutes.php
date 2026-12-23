<?php

namespace App\Support;

// D312 DLG.2: the reviewed map from every route that admits `admin` to the admin menu page(s) it serves (AdminPages keys), to
// LOOKUP (a read-only shared list any granted person may read: the class, section, subject and student lists the pages need), or
// to PRINCIPAL (the real admin only). First matching rule wins, so specific rules come first. A route no rule matches is
// principal-only (fails closed); a test lists every admin route and requires it to match a rule here.
// Pattern: 'METHOD path' after api/v1/, METHOD `*` = any; a `{...}` segment matches one segment; a trailing `*` matches the rest.
// D322 ACC.8: payroll / PF / revisions, SMS sender and imports are real admin only (never grantable).
final class AdminPageRoutes
{
    public const LOOKUP = 'lookup';
    public const PRINCIPAL = 'principal';

    public const RULES = [
        // real admin only (D312 (4))
        // D359 PGR.1: giving page grants, admin handover and the portal settings stay the real admin's alone
        ['PUT admin/users/{id}/page-grants', self::PRINCIPAL],
        ['GET admin/page-grants', ['people-access']],   // D359: a person-access holder sees who has which page, but only the real admin changes it
        // D359 PGR.1: grantable by a page tick (were real admin only under D312 (4) / D322 ACC.8)
        ['* admin/departments*', ['people-access']], ['* admin/department-memberships*', ['people-access']],
        ['* admin/domains*', ['domain']], ['* admin/domain-purchases*', ['domain']], ['* admin/exports*', ['exports']],   // D322 ACC.8: grantable
       
        ['* admin/handover*', self::PRINCIPAL], ['* admin/page-grants*', self::PRINCIPAL], ['* admin/portal-pages*', self::PRINCIPAL],   // D322 ACC.7
        ['* admin/staff-mode*', ['people-access']],
        ['* admin/staff*', ['people-access']], ['* admin/teacher-features*', ['people-access']], ['* admin/users/*', ['people-access']],
        ['* admin/settings/payments*', ['payments']], ['* subscription/*', ['subscription']], ['* wallet/*', ['wallet']],
        ['* audit-logs*', ['people-access']], ['* profile*', self::PRINCIPAL], ['* branch-session*', self::PRINCIPAL],
        ['POST branches/{id}/enter', self::PRINCIPAL], ['POST students/{id}/anonymize', ['students']],

        // shared read-only lists
        ['GET admin/dashboard', self::LOOKUP], ['GET academic-years', self::LOOKUP], ['GET batches/{id}', self::LOOKUP],
        ['GET batches/{id}/students', self::LOOKUP], ['GET branches', self::LOOKUP], ['GET calendar', self::LOOKUP],
        ['GET exams', self::LOOKUP], ['GET exams/{id}', self::LOOKUP], ['GET exams/{id}/subjects', self::LOOKUP],
        ['GET fees/categories', self::LOOKUP], ['GET holidays', self::LOOKUP], ['GET holidays/calendar', self::LOOKUP],
        ['GET programs/{id}', self::LOOKUP], ['GET qb/class-levels', self::LOOKUP], ['GET settings', self::LOOKUP],
        ['GET settings/calendar', self::LOOKUP], ['GET students', self::LOOKUP], ['GET students/{id}', self::LOOKUP],
        ['GET subjects', self::LOOKUP], ['GET subjects/{id}', self::LOOKUP], ['GET teachers', self::LOOKUP], ['GET teachers/{id}', self::LOOKUP],

        // registration
        ['* students/id-cards/bulk', ['id-cards']], ['* students/{id}/card', ['id-cards']],
        ['* students/{id}/certificates', ['certificates']], ['* certificates*', ['certificates']],
        ['* students/{id}/tc', ['promotion']], ['* tc*', ['promotion']], ['POST students/promote', ['promotion']],
        ['* students/{id}/due-block*', ['dues']], ['* students/{id}/behavior', ['behavior']], ['* students/{id}/health', ['health']],
        ['* students*', ['students']], ['* enrollments*', ['students', 'batches']],
        ['* teachers/{id}/trainings', ['cpd']], ['* teachers*', ['teachers']],
        ['* admission/leads/*', ['leads', 'admission']], ['* admission/lead-payments/*', ['leads', 'admission']], ['* admission/*', ['admission']],
        ['* leads*', ['leads']], ['* alumni*', ['alumni']],

        // attendance
        ['* attendance-devices*', ['devices']], ['* device-punches*', ['devices']], ['* person-credentials*', ['devices']],
        ['* attendance-grants/*', ['batches']], ['* attendance*', ['attendance']], ['* period-attendance*', ['period-att']],
        ['* leave-requests/*', ['student-leave']],

        // class and teaching
        ['* academic/years/{id}/roll-*', ['roll-setup']], ['GET academic/years/{id}/result-sheets', ['next-year', 'roll-setup']], ['GET academic/years/{id}/year-end', ['next-year', 'roll-setup', 'year-sections']], ['* academic/years/{id}/sections*', ['year-sections']],
        ['GET academic/years/{id}/students', ['next-year', 'roll-setup', 'year-sections']], ['GET academic/referrers', ['next-year', 'students']], ['POST academic/years/{id}/new-student', ['next-year']], ['PUT students/{id}/referrer', ['students']], ['POST academic/years/{id}/promote', ['next-year', 'promotion']], ['POST academic/years/{id}/students/{studentId}/special-promote', ['next-year', 'promotion']],
        ['* academic/years/*', ['next-year']], ['* academic-years*', ['next-year']], ['* academic-groups*', ['programs']], ['* programs*', ['programs']],
        ['* batches*', ['batches']], ['* subjects*', ['subjects']], ['* routines*', ['routine']], ['* routine-blocks*', ['routine']],
        ['* holidays*', ['calendar']], ['* syllabus*', ['syllabus']], ['* lesson-plans*', ['syllabus']], ['* homework*', ['homework']],
        ['* online-classes*', ['online-class']],

        // exams and results
        ['* exams/{id}/admit-cards*', ['admit-cards']], ['* exams/{id}/merit-list', ['merit-list']],
        ['* exams/{id}/result-sms', ['results']], ['* exams/{id}/subjects/{subjectId}/entry', ['results']],
        ['* exams/{id}/subjects/{subjectId}/mcq-import', ['results']], ['* exams/{id}/subjects/{subjectId}/marks', ['results']], ['* exams/{id}/subjects/{subjectId}/submission', ['results']],
        ['* exams*', ['exams']], ['* exam-groups*', ['exams', 'result-sheets']], ['* results*', ['results']], ['* result-sheets*', ['result-sheets']],
        ['* online-exams*', ['quiz']], ['* online-exam-questions/*', ['quiz']], ['* exam-attempts/*', ['quiz']],
        ['* question-bank/spending', ['qb-spending']], ['* question-bank/caps', ['qb-spending']],
        ['* question-bank/papers*', ['qb-papers']], ['* question-bank/paper-folders*', ['qb-papers']], ['* question-bank/omr-scans/*', ['qb-papers']],
        ['* question-bank/concepts*', ['question-bank', 'study-materials']], ['* question-bank/resources*', ['question-bank', 'study-materials']],
        ['* question-bank/*', ['question-bank']], ['* ai/help-articles*', ['ai-help']], ['* ai/*', ['ai']],

        // fees and accounts
        ['* fees/categories*', ['categories']], ['* fees/dues', ['dues']], ['* fees/report', ['collect', 'dues']],
        ['* fees/installments*', ['installments']], ['* fees/waivers*', ['waivers']],
        ['GET fees/payments', ['collect', 'receipts']], ['POST fees/receipts/cancel', ['receipts']], ['GET fees/receipt/{id}', ['collect', 'receipts']],   // D325 RCT.2: the receipts page
        ['* fees/*', ['collect']],
        ['* admin/payments*', ['online']], ['* fee-refunds*', ['refunds']], ['* scholarships*', ['scholarships']], ['* expenses*', ['expenses']],
        ['* cashbook*', ['cashbook']], ['* teacher-payouts*', ['payouts', 'teacher_payouts']],
        ['* accounting/vouchers*', ['acc-vouchers']], ['* accounting/budgets*', ['acc-budgets']], ['* accounting/bank-reconciliation/*', ['acc-bank']],
        ['* accounting/reports/*', ['acc-reports']], ['* accounting/*', ['acc-accounts']],

        // communication
        ['* notices*', ['notices']], ['* letters*', ['letters']], ['* sms-logs*', ['sms']], ['* meetings*', ['meetings']],
        ['* events*', ['events']], ['* event-results/*', ['events']],

        // staff and salary
        ['* hr/leaves/{leave}/substitution-slots*', ['substitution']], ['* hr/substitution-slots', ['substitution']],
        ['* hr/leave-types*', ['leave']], ['* hr/leaves*', ['leave']], ['* hr/adjustments*', ['hr-adjustments']], ['* hr/advances*', ['hr-advances']],
        ['* hr/bonus-schemes*', ['hr-bonus']], ['* hr/cpd-report', ['cpd']], ['* hr/payroll-*', ['hr-payroll']], ['* hr/final-settlement/*', ['hr-payroll']],   // D359
        ['* hr/pf/*', ['hr-pf']], ['* hr/reports/*', ['hr-reports']], ['* hr/revisions*', ['hr-revisions']], ['* hr/increment-batches*', ['hr-increments']],
        ['* hr/salary-components*', ['hr-components']], ['* hr/staff-attendance', ['t-att']], ['* hr/staff*', ['hr-staff']], ['* hr/people/*', ['hr-staff']],
        ['* teacher-attendance', ['t-att']], ['* training-programs*', ['cpd']], ['* teacher-trainings/*', ['cpd']],

        // campus
        ['* library*', ['library']], ['* transport*', ['transport', 'gps']], ['* hostel*', ['hostel']], ['* inventory*', ['inventory']],
        ['* visitors*', ['visitors']],

        // specialised
        ['* hifz*', ['hifz']], ['* behavior*', ['behavior']], ['* health*', ['health']], ['* risk*', ['risk']],
        ['* donors*', ['don-donors']], ['* donation-funds*', ['don-funds']], ['* donation-campaigns*', ['don-campaigns']], ['* donations*', ['don-list']],
        ['* analytics*', ['analytics']], ['* admin/reports/*', ['reports']],

        // settings
        ['* admin/settings/general', ['general']], ['* admin/settings/language', ['general']], ['* admin/settings/calendar', ['general']],
        ['* settings', ['general']], ['* admin/settings/hifz', ['madrasa']], ['* admin/settings/memo', ['memo']],
        ['* admin/settings/sms-events', ['sms']], ['* admin/settings/sms-sender', ['sms-sender']], ['* admin/settings/terminology', ['terms']],
        ['* admin/settings/website*', ['website']], ['* admin/site/achievers*', ['achievers']], ['* admin/site/*', ['website']], ['* admin/theme*', ['appearance']],
        ['* branches*', ['branches']], ['* memo-register*', ['memo-register']], ['* imports*', ['imports']], ['* support/*', ['support']],
    ];

    /** LOOKUP, PRINCIPAL, a list of page keys, or null (no rule: principal-only) for a request method and a path after api/v1/ */
    public static function resolve(string $method, string $path): string|array|null
    {
        $method = strtoupper($method) === 'HEAD' ? 'GET' : strtoupper($method);
        $segments = explode('/', trim($path, '/'));
        foreach (self::RULES as [$pattern, $target]) {
            [$m, $p] = explode(' ', $pattern, 2);
            if ($m !== '*' && $m !== $method) continue;
            if (!self::matches(explode('/', $p), $segments)) continue;
            if ($target === self::LOOKUP && $method !== 'GET') return self::PRINCIPAL;
            return $target;
        }
        return null;
    }

    private static function matches(array $pattern, array $segments): bool
    {
        foreach ($pattern as $i => $part) {
            if (str_ends_with($part, '*')) {
                $head = substr($part, 0, -1);
                return isset($segments[$i]) && str_starts_with($segments[$i], $head);
            }
            if (!isset($segments[$i])) return false;
            if (str_starts_with($part, '{') && str_ends_with($part, '}')) continue;
            if ($part !== $segments[$i]) return false;
        }
        return count($segments) === count($pattern);
    }
}
