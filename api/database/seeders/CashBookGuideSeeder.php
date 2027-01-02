<?php

namespace Database\Seeders;

use App\Models\PageGuide;
use Illuminate\Database\Seeder;

// D357 (7): the cash book page guide now explains the whole cash book work (register, filters, print, day close, period close,
// voucher, undo). PageGuideSeeder only fills missing pages, so this refreshes the two cash book pages - but never a text the
// Super Admin has edited (updated_by set). The version goes up, so the guide pops up once again. Safe to run again.
class CashBookGuideSeeder extends Seeder
{
    // owner 2026-12-24: the voucher guide too; D360 MENU.3: the fees and accounts pages (what for, how, how to print)
    public const PAGES = ['admin/fees/cashbook', 'accountant/cashbook', 'admin/accounting/vouchers',
        'admin/fees/collect', 'admin/fees/dues', 'admin/fees/receipts', 'admin/fees/installments', 'admin/fees/categories', 'admin/fees/waivers',
        'admin/fees/refunds', 'admin/scholarships', 'admin/payments', 'admin/expenses', 'admin/teacher-payouts',
        'admin/accounting/accounts', 'admin/accounting/budgets', 'admin/accounting/bank', 'admin/accounting/reports',
        // MENU.5: the registration menu
        'admin/students', 'admin/teachers', 'admin/staff', 'admin/hr/staff', 'admin/leads', 'admin/admission', 'admin/students/id-cards', 'admin/certificates', 'admin/alumni',
        // MENU.7: the attendance menu
        'admin/attendance', 'admin/attendance/periods', 'admin/leave/students', 'admin/devices',
        // MENU.9: the class and teaching menu
        'admin/academic/programs', 'admin/batches', 'admin/academic/year-end', 'admin/academic/subjects', 'admin/academic/routine', 'admin/academic/substitutions', 'admin/academic/calendar', 'admin/academic/syllabus', 'admin/homework', 'admin/online-class', 'admin/academic/promotion',
        // MENU.11: the exams menu
        'admin/exams', 'admin/question-bank', 'admin/question-bank/papers', 'admin/question-bank/spending', 'admin/ai', 'admin/study-materials', 'admin/exams/admit-cards', 'admin/exams/merit-list', 'admin/exams/result-sheets', 'admin/quiz',
        // MENU.13: the communication menu
        'admin/notices', 'admin/letters', 'admin/sms', 'admin/meetings', 'admin/events',
        // MENU.15: the staff and salary menu
        'admin/access', 'admin/handover', 'admin/hr/salary-setup', 'admin/hr/salary-components', 'admin/hr/revisions', 'admin/hr/increments', 'admin/hr/payroll', 'admin/hr/bonus', 'admin/hr/adjustments', 'admin/hr/advances', 'admin/hr/reports', 'admin/hr/pf', 'admin/hr/leave', 'admin/hr/attendance', 'admin/hr/late-days', 'admin/hr/training', 'teacher/leave',
        // MENU.17: the campus menu
        'admin/library', 'admin/transport', 'admin/transport/live', 'admin/hostel', 'admin/inventory', 'admin/visitors',
        // MENU.19: the specialised menu
        'admin/hifz', 'admin/behavior', 'admin/health', 'admin/risk', 'admin/donations/donors', 'admin/donations/funds', 'admin/donations/campaigns', 'admin/donations', 'admin/analytics', 'admin/ai-help',
        // MENU.21: the settings menu
        'admin/settings/general', 'admin/settings/madrasa', 'admin/settings/terminology', 'admin/settings/appearance', 'admin/settings/domain', 'admin/settings/branches',
        'admin/settings/payments', 'admin/settings/sms', 'admin/settings/memo', 'admin/memo-register', 'admin/settings/student-portal', 'admin/settings/parent-portal',
        'admin/settings/imports', 'admin/settings/exports', 'admin/support', 'admin/subscription', 'admin/wallet',
        // MENU.23: the accountant's menu and the last admin pages in the short form
        'accountant/dashboard', 'accountant/admission', 'accountant/fees/collect', 'accountant/fees/dues', 'accountant/fees/installments', 'accountant/fees/waivers',
        'accountant/refunds', 'accountant/payments', 'accountant/expenses', 'accountant/teacher-payouts', 'accountant/accounting', 'accountant/donations',
        'accountant/hr/payroll', 'accountant/hr/advances', 'accountant/hr/adjustments', 'accountant/hr/revisions', 'accountant/inventory', 'accountant/ai',
        'accountant/reports', 'admin/reports', 'accountant/analytics', 'accountant/library', 'admin/dashboard', 'admin/profile',
        'admin/exams/results', 'admin/academic/next-year', 'admin/academic/roll-setup', 'admin/academic/year-sections', 'admin/achievers', 'admin/fees/reminders',
        'admin/sms/campaigns', 'admin/sms/emergency', 'admin/sms/templates',
        // D364 GAL.1: the website settings
        'admin/settings/website'];

    public function run(): void
    {
        $texts = PageGuideSeeder::texts();
        foreach (self::PAGES as $key) {
            $new = array_map(fn ($v) => is_array($v) ? implode("\n", $v) : $v, $texts[$key]);
            $guide = PageGuide::where('page_key', $key)->first();
            if (!$guide) { PageGuide::create(['page_key' => $key, 'version' => 1, 'updated_by' => null] + $new); continue; }
            if ($guide->updated_by !== null || $guide->steps_bn === $new['steps_bn']) continue;
            $guide->fill($new + ['version' => $guide->version + 1])->save();
        }
    }
}
