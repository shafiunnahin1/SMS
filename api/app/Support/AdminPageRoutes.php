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
       
        ['* admin/handover*', self::PRINCIPAL], ['* admin/page-grants*', self::PRINCIPAL], ['* admin/portal-pages*', self::PRINCIPAL], ['* admin/messages*', self::PRINCIPAL], ['* admin/settings/legal*', self::PRINCIPAL],   // D322 ACC.7
        ['* admin/staff-mode*', ['people-access']],
        ['* admin/staff*', ['people-access']], ['* admin/teacher-features*', ['people-access']], ['* admin/users/*', ['people-access']],
        ['GET subscription/sms-credits', ['subscription', 'sms', 'wallet']], ['POST subscription/sms-credits', ['subscription', 'wallet']],   // ONEP.1: the SMS balance on the SMS page, buying SMS from the wallet
        ['* admin/settings/payments*', ['payments']], ['* subscription/*', ['subscription']], ['* wallet/*', ['wallet']],
        ['* audit-logs*', ['people-access']], ['* profile*', self::PRINCIPAL], ['* presence/*', self::PRINCIPAL],   // D383 (3), (4) WIFI.1: the admin's own
        ['* branch-session*', self::PRINCIPAL],
        ['POST branches/{id}/enter', self::PRINCIPAL], ['POST students/{id}/anonymize', ['students']], ['POST students/{id}/password*', ['students']],   // D381 STPW.1


        // shared read-only lists
        ['GET academic-groups', self::LOOKUP], ['GET academic/years', self::LOOKUP], ['GET batches', self::LOOKUP], ['GET programs', self::LOOKUP],   // ONEP.1: no role rule of their own
        ['GET admin/dashboard', self::PRINCIPAL], ['GET academic-years', self::LOOKUP], ['GET batches/{id}', self::LOOKUP],
        ['GET batches/{id}/students', self::LOOKUP], ['GET branches', self::LOOKUP], ['GET calendar', self::LOOKUP],
        ['GET exams', self::LOOKUP], ['GET exams/{id}', self::LOOKUP], ['GET exams/{id}/subjects', self::LOOKUP],
        ['GET fees/categories', self::LOOKUP], ['GET holidays', self::LOOKUP], ['GET holidays/calendar', self::LOOKUP],
        ['GET programs/{id}', self::LOOKUP], ['GET qb/class-levels', self::LOOKUP], ['GET settings', self::LOOKUP],
        ['GET settings/calendar', self::LOOKUP], ['GET students', self::LOOKUP], ['GET students/{id}', self::LOOKUP],
        ['GET subjects', self::LOOKUP], ['GET subjects/{id}', self::LOOKUP], ['GET teachers', self::LOOKUP], ['GET teachers/{id}', self::LOOKUP],

        // ONEP.1 (D353 (3)): what a page's own screen shows or saves opens with that page's tick too, not only with the page the record
        // belongs to. A list a form picks from is opened to read only; one part of a record: PARTS below
        ['GET admin/settings/general', ['general', 'madrasa', 'students', 'teachers', 'admission', 'leads', 'next-year', 'programs', 'batches', 'subjects']],   // the second-language name
        ['* admin/settings/calendar', ['general', 'madrasa']], ['* admin/settings/sms-events', ['sms', 'sms-sender']], ['* admin/settings/push', ['sms-sender']], ['* admin/settings/alarm', ['sms-sender']], ['POST admin/theme/logo', ['appearance', 'website']],
        ['* students/{id}/due-block*', ['dues', 'students']], ['GET attendance/report', ['attendance', 'reports']],
        ['GET events', ['calendar', 'events']], ['POST events', ['calendar', 'events']], ['PUT events/{id}', ['calendar', 'events']], ['DELETE events/{id}', ['calendar', 'events']],
        ['GET events/{id}/registrations', ['calendar', 'events']], ['* academic-years*', ['calendar', 'next-year']], ['* exams/{id}/seat-plan*', ['calendar', 'exams']],
        ['GET exams/{id}/merit-list', ['merit-list', 'exams']],
        ['GET question-bank/curriculum', ['question-bank', 'qb-papers', 'study-materials']], ['GET question-bank/blueprints', ['question-bank', 'qb-papers', 'study-materials']],
        ['GET question-bank/questions', ['question-bank', 'qb-papers']], ['GET question-bank/questions/{id}', ['question-bank', 'qb-papers']],
        ['GET question-bank/blueprints/{id}/candidates', ['question-bank', 'qb-papers']], ['POST question-bank/blueprints/{id}/plan', ['question-bank', 'qb-papers']],
        ['GET question-bank/quote', ['question-bank', 'qb-papers', 'study-materials', 'ai']], ['POST question-bank/buy', ['question-bank', 'qb-papers', 'study-materials', 'ai']],
        ['POST question-bank/buy-many', ['question-bank', 'qb-papers']],
        ['GET question-bank/papers', ['qb-papers', 'exams']], ['GET question-bank/papers/{id}', ['qb-papers', 'exams']], ['GET question-bank/paper-folders', ['qb-papers', 'exams']],
        ['GET fees/dues', ['dues', 'collect', 'waivers', 'installments']],
        ['GET accounting/accounts', ['acc-accounts', 'acc-budgets', 'acc-bank', 'acc-reports']], ['GET accounting/budgets', ['acc-budgets', 'acc-reports']],
        ['GET hr/staff', ['hr-staff', 'hr-revisions', 'hr-adjustments', 'hr-advances', 'hr-pf', 'leave', 't-att']],
        ['GET donors', ['don-donors', 'don-list']], ['GET donation-funds', ['don-funds', 'don-campaigns', 'don-list']], ['GET donation-campaigns', ['don-campaigns', 'don-list']],

        // registration
        ['* students/id-cards/bulk', ['id-cards']], ['* students/{id}/card', ['id-cards']],
        ['* students/{id}/certificates', ['certificates']], ['* certificates*', ['certificates']],
        ['* students/{id}/tc', ['promotion']], ['* tc*', ['promotion']], ['POST students/promote', ['promotion']],
        ['* students/{id}/behavior', ['behavior']], ['* students/{id}/health', ['health']],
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
        ['GET academic/years/{id}/students', ['next-year', 'roll-setup', 'year-sections']], ['GET academic/referrers', ['next-year', 'students', 'leads']], ['POST academic/years/{id}/new-student', ['next-year']], ['PUT students/{id}/referrer', ['students']], ['POST academic/years/{id}/promote', ['next-year', 'promotion']], ['POST academic/years/{id}/students/{studentId}/special-promote', ['next-year', 'promotion']],
        ['* academic/years/*', ['next-year']], ['* academic-groups*', ['programs']], ['* programs*', ['programs']],
        ['* batches*', ['batches']], ['* subjects*', ['subjects']], ['* routines*', ['routine']], ['* routine-blocks*', ['routine']],
        ['* holidays*', ['calendar']], ['* institution-hours', ['calendar']], ['* syllabus*', ['syllabus']], ['* lesson-plans*', ['syllabus']], ['* homework*', ['homework']],
        ['* online-classes*', ['online-class']],

        // exams and results
        ['* exams/{id}/admit-cards*', ['admit-cards']], ['* exams/{id}/merit-list', ['merit-list']],
        ['* exams/{id}/result-sms', ['results']], ['* exams/{id}/subjects/{subjectId}/entry', ['results']],
        ['* exams/{id}/subjects/{subjectId}/mcq-import', ['results']], ['* exams/{id}/subjects/{subjectId}/marks', ['results']], ['* exams/{id}/subjects/{subjectId}/submission', ['results']],
        ['* exams*', ['exams']], ['* exam-groups*', ['exams', 'result-sheets']], ['* results*', ['results']], ['* result-sheets*', ['result-sheets']],
        ['* online-exams*', ['quiz']], ['* online-exam-questions/*', ['quiz']], ['* exam-attempts/*', ['quiz']],
        ['* question-bank/spending', ['qb-spending']], ['* question-bank/caps', ['qb-spending']], ['* question-bank/comment-reviews*', ['qb-comments']], ['* question-bank/comment-settings', ['qb-comments']],
        ['POST question-bank/papers', ['qb-papers', 'question-bank']],   // the question page's "make a paper"
        ['* question-bank/papers*', ['qb-papers']], ['* question-bank/paper-folders*', ['qb-papers']], ['* question-bank/omr-scans/*', ['qb-papers']],
        ['* question-bank/concepts*', ['question-bank', 'study-materials']], ['* question-bank/resources*', ['question-bank', 'study-materials']],
        ['* question-bank/*', ['question-bank']], ['* ai/help-articles*', ['ai-help']], ['* ai/*', ['ai']],

        // fees and accounts
        ['* fees/categories*', ['categories']], ['* fees/report', ['collect', 'dues']],
        ['* fees/examinees*', ['categories']],   // D397 BRD.1
        ['* fees/past-years*', ['categories']],   // D399 YR.3
        ['* fees/reminders*', ['fee-reminders']],   // D377 DUE.1
        ['* fees/installments*', ['installments']], ['* fees/waivers*', ['waivers']],
        ['GET fees/payments', ['collect', 'receipts']], ['POST fees/receipts/cancel', ['receipts']], ['GET fees/receipt/{id}', ['collect', 'receipts']],   // D325 RCT.2: the receipts page
        ['* fees/*', ['collect']],
        ['* admin/payments*', ['online']], ['* fee-refunds*', ['refunds']], ['* scholarships*', ['scholarships']], ['* expenses*', ['expenses']],
        ['* cashbook*', ['cashbook']], ['* teacher-payouts*', ['payouts', 'teacher_payouts']],
        ['* accounting/vouchers*', ['acc-vouchers']], ['* accounting/budgets*', ['acc-budgets']], ['* accounting/bank-reconciliation/*', ['acc-bank']],
        ['* accounting/reports/*', ['acc-reports']], ['* accounting/*', ['acc-accounts']],

        // communication
        ['* notices*', ['notices']], ['* letters*', ['letters']], ['* sms-logs*', ['sms']], ['POST sms/templates/preview', ['sms-templates', 'sms-campaigns', 'emergency']], ['* sms/templates*', ['sms-templates']], ['* sms/campaigns*', ['sms-campaigns']], ['* sms/emergency*', ['emergency']], ['* meetings*', ['meetings']],
        ['* events*', ['events']], ['* event-results/*', ['events']],

        // staff and salary
        ['GET hr/leaves/{leave}/substitution-slots', ['substitution', 'leave']], ['GET hr/leaves/{leave}/substitution-slots/{slot}/candidates', ['substitution', 'leave']],   // the leave page approves with its covers
        ['* hr/leaves/{leave}/substitution-slots*', ['substitution', 'leave']], ['* hr/substitution-slots', ['substitution']],
        ['* hr/leave-types*', ['leave']], ['* hr/leaves*', ['leave']], ['* hr/adjustments*', ['hr-adjustments']], ['* hr/advances*', ['hr-advances']],
        ['* hr/bonus-schemes*', ['hr-bonus']], ['* hr/cpd-report', ['cpd']], ['PUT hr/payroll-rules', self::PRINCIPAL] /* D400 (3) */, ['* hr/payroll-*', ['hr-payroll']], ['* hr/final-settlement/*', ['hr-payroll']],   // D359
        ['* hr/pf/*', ['hr-pf']], ['* hr/reports/*', ['hr-reports']], ['* hr/revisions*', ['hr-revisions']], ['* hr/salary-setup*', ['hr-salaries']],   // D400 PRL.1
        ['* hr/increment-batches*', ['hr-increments']],
        ['* hr/salary-components*', ['hr-components']], ['* hr/staff-attendance', ['t-att']], ['* hr/staff-attendance/cancel', ['t-att']], ['* hr/staff*', ['hr-staff']], ['* hr/people/*', ['hr-staff']],
        ['GET teacher-attendance/missing', ['t-att']], ['* teacher-attendance/late*', ['late-days']],   // D400 PRL.4
        ['* teacher-attendance', ['t-att']], ['* teacher-attendance/cancel', ['t-att']], ['* teacher-attendance/requests/*', ['t-att']],   // D383 (12) WIFI.6
        ['* training-programs*', ['cpd']], ['* teacher-trainings/*', ['cpd']],

        // campus
        ['* library*', ['library']], ['* transport*', ['transport', 'gps']], ['* hostel*', ['hostel']], ['* inventory*', ['inventory']],
        ['* visitors*', ['visitors']],

        // specialised
        ['* hifz*', ['hifz']], ['* behavior*', ['behavior']], ['* health*', ['health']], ['* risk*', ['risk']],
        ['* donors*', ['don-donors']], ['* donation-funds*', ['don-funds']], ['* donation-campaigns*', ['don-campaigns']], ['* donations*', ['don-list']],
        ['* analytics*', ['analytics']], ['* admin/reports/*', ['reports']],

        // settings
        ['* admin/settings/general', ['general']], ['* admin/settings/language', ['general']],
        ['* settings', ['general']], ['* admin/settings/hifz', ['madrasa']], ['* admin/settings/memo', ['memo']],
        ['* admin/settings/sms-sender', ['sms-sender']], ['* admin/settings/terminology', ['terms']],
        ['* admin/settings/website*', ['website']], ['* admin/site/achievers*', ['achievers']], ['* admin/site/*', ['website']], ['* admin/theme*', ['appearance']],
        ['* branches*', ['branches']], ['* memo-register*', ['memo-register']], ['* imports*', ['imports']], ['* support/*', ['support']],
    ];

    /** ONEP.1 (D353 (3)): one part of another page's record that a page's own screen reads or saves: [page, 'METHOD path', the fields
     *  that make up the part (name, or name => the value it must have)]. With any other field the record's own page is needed. */
    public const PARTS = [
        ['madrasa', 'PUT admin/settings/general', ['alt_name_locale', 'name_alt', 'grading']],
        ['website', 'PUT teachers/{id}', ['show_public', 'gender', 'public_bio']],
        ['batches', 'PUT students/{id}', ['religion']],
        ['admit-cards', 'PUT exams/{id}', ['admit_card_available', 'admit_card_from', 'exam_center', 'admit_card_instructions']],
        ['acc-vouchers', 'GET accounting/accounts', ['active' => '1']],   // the accounts a voucher may name, not the chart of accounts page
        ['hr-increments', 'GET hr/revisions', ['kind' => 'increment']],
    ];

    /** the pages that may send this request as a part of another page's record (PARTS) */
    public static function parts(string $method, string $path, array $input): array
    {
        $method = strtoupper($method) === 'HEAD' ? 'GET' : strtoupper($method);
        $pages = [];
        foreach (self::PARTS as [$page, $pattern, $fields]) {
            [$m, $p] = explode(' ', $pattern, 2);
            if ($m !== $method || !self::matches(explode('/', $p), explode('/', trim($path, '/')))) continue;
            $fixed = array_filter($fields, 'is_string', ARRAY_FILTER_USE_KEY);
            if ($input && array_intersect_key($input, $fixed) === $fixed && !array_diff(array_keys(array_diff_key($input, $fixed)), array_diff_key($fields, $fixed))) $pages[] = $page;
        }
        return $pages;
    }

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
