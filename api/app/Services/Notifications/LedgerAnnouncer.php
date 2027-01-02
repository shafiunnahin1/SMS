<?php

namespace App\Services\Notifications;

use App\Models\{AuditLog, CashBookClosing, Institution, Student, User, Voucher};
use App\Services\SmsService;
use App\Support\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Cache, DB};

// D365 PUSH.3 (part 4): the cash book and vouchers for the admins and accountants, a changed setting for every admin, and the day's hifz
// entry for the parents. Never an amount, a reason, a value or a secret in the words.
class LedgerAnnouncer
{
    use FindsPeople;

    /** audited action => the settings page (its menu key; the name is bell.setting_pages.<key>) */
    public const SETTING_PAGES = [
        'accounting.settings.updated' => 'accounting', 'admission_fee_methods.updated' => 'admission', 'ai.review_setting' => 'ai', 'calendar.settings' => 'madrasa', 'hifz.settings' => 'madrasa',
        'hostel.mess_settings' => 'hostel', 'institution.updated' => 'general', 'institution.renamed' => 'general', 'legal_text.published' => 'general', 'library.settings' => 'library', 'memo_settings.updated' => 'memo', 'payment_gateway.disabled' => 'payments',
        'payment_gateway.saved' => 'payments', 'portal_page_settings.parent' => 'parent-portal', 'portal_page_settings.student' => 'student-portal', 'risk.settings' => 'risk', 'push_settings.updated' => 'sms-sender', 'alarm.settings' => 'sms-sender',
        'sms_events.updated' => 'sms-sender', 'sms_sender.removed' => 'sms-sender', 'sms_sender.updated' => 'sms-sender', 'sms_template.created' => 'sms-templates', 'sms_template.updated' => 'sms-templates', 'subscription.auto_renew' => 'subscription', 'syllabus.settings' => 'syllabus',
        'teacher_features.institution' => 'teacher-features', 'teacher_features.user' => 'teacher-features', 'theme.updated' => 'appearance', 'website.hero_uploaded' => 'website', 'website.updated' => 'website',
        'fee_reminder.settings' => 'fee-reminders', 'fee_reminder.choice' => 'fee-reminders',   // D377 DUE.2
        'presence.settings' => 'presence',   // D383 WIFI.1
        'salary.rules' => 'hr-payroll',   // D400 PRL.3
        'holiday.weekly' => 'calendar', 'hours.updated' => 'calendar',   // D386 HRS.1, HRS.2
        'examinee_fees.head' => 'categories', 'examinee_fees.first_stage' => 'categories',   // D397 BRD.1
        'past_year_dues.set' => 'categories',   // D399 YR.3
        'fee_structure.class_amounts' => 'categories', 'leave_type.created' => 'leave', 'leave_type.updated' => 'leave',
    ];

    public function __construct(private Bell $bell) {}

    public function cashBook(CashBookClosing $row): void
    {
        $what = $row->status === 'closed' ? 'closed' : 'reopened';
        $this->bell->later($this->staff(['admin', 'accountant']), "cashbook_{$what}", "bell.cashbook_{$what}", ['date' => $row->date->format('d/m/Y')], ['date' => $row->date->toDateString()], "cashbook:{$row->id}");
    }

    public function voucherReversed(Voucher $original): void
    {
        $this->bell->later($this->staff(['admin', 'accountant']), 'voucher_reversed', 'bell.voucher_reversed', ['no' => $original->voucher_no], ['voucher_id' => $original->id], "voucher-reversed:{$original->id}");
    }

    /** what people wrote in the 24 hours before $until; rows the system posts by itself are not counted. @return bool whether there was anything */
    public function daily(CarbonImmutable $until): bool
    {
        $in = fn ($q) => $q->where('created_at', '>=', $until->subDay())->where('created_at', '<', $until);
        $expenses = $in(AuditLog::where('institution_id', Tenancy::current()->id)->where('action', 'expense.created'))->count();
        $vouchers = $in(Voucher::where('source', 'manual')->whereNull('reverses_id'))->count();
        if (!$expenses && !$vouchers) return false;
        $this->bell->later($this->staff(['admin', 'accountant']), 'finance_daily', 'bell.finance_daily', ['expenses' => $expenses, 'vouchers' => $vouchers], ['expenses' => $expenses, 'vouchers' => $vouchers], 'finance:' . $until->toDateString());
        return true;
    }

    /** once a day for each child, and only for an entry of today */
    public function hifz(int $studentId, string $date): void
    {
        if ($date !== today()->toDateString() || !$s = Student::active()->with(['user:id,name', 'parents:id'])->find($studentId)) return;
        $this->bell->later($this->families(collect([$s]), self: false), 'hifz_entry', 'bell.hifz_entry', ['name' => $this->name($s)], ['student_id' => $s->id], "hifz:{$s->id}:{$date}");
    }

    /**
     * Called for every audited action. Who and which page, the same page once in ten minutes. A change made by the platform names the
     * platform, not the person; it runs without a bound institution, and a setting of the platform itself concerns no institution.
     */
    public function setting(AuditLog $log): void
    {
        if (!($page = self::SETTING_PAGES[$log->action] ?? null) || !$log->institution_id) return;
        $by = User::find($log->user_id);
        DB::afterCommit(function () use ($log, $page, $by) {
            if (!($i = Institution::find($log->institution_id)) || !Cache::add("setting-told:{$i->id}:{$page}", 1, 600)) return;
            Tenancy::as($i, function () use ($log, $page, $by) {
                $admins = User::inTenant()->where('is_active', true)->where('role', 'admin')->get();
                foreach ($admins->groupBy(fn ($u) => app(SmsService::class)->localeFor($u, Tenancy::current())) as $locale => $to) {   // the page's name is a word of the reader's language
                    $this->bell->later($to->modelKeys(), 'settings_changed', 'bell.settings_changed', ['name' => $by?->institution_id ? $by->name : __('bell.platform', [], $locale), 'page' => __("bell.setting_pages.{$page}", [], $locale)],
                        ['page' => $page], "setting:{$log->id}");
                }
            });
        });
    }
}
