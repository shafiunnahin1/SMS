<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Step 8.1 retention (docs/legal/privacy-and-consent.md section 4): sms:trim daily, audit:trim weekly
\Illuminate\Support\Facades\Schedule::command('sms:trim')->dailyAt('02:10');
\Illuminate\Support\Facades\Schedule::command('audit:trim')->weeklyOn(0, '02:30');

// QB.10: quiz attempts whose time is over are submitted by the server
\Illuminate\Support\Facades\Schedule::command('qb:close-quiz-attempts')->everyMinute()->withoutOverlapping();

\Illuminate\Support\Facades\Schedule::command('qb:list-reminders')->everyMinute()->withoutOverlapping();   // D387 (2) QBL.2

// Step 9.1 (D64): queue backlog alert - Laravel's queue:monitor fires QueueBusy above the limit (listener: AppServiceProvider)
\Illuminate\Support\Facades\Schedule::command('queue:monitor ' . collect(config('monitoring.queues'))->map(fn ($q) => 'redis:' . $q)->implode(',')
    . ' --max=' . config('monitoring.queue_depth'))->everyFiveMinutes();

// php artisan ops:alert-test - a forced error through the normal reporter: proves the alert path end to end (Done When of 9.1)
Artisan::command('ops:alert-test', function () {
    if (!app(\App\Services\Ops\AlertService::class)->enabled()) { $this->error('No ALERT_WEBHOOK_URL / ALERT_EMAIL set - nothing would be sent.'); return 1; }
    report(new \RuntimeException('ops:alert-test - a forced error, safe to ignore'));
    $this->info('Forced error reported - check the webhook / mailbox.');
    return 0;
})->purpose('Send a forced error through the alert path');

// D86 / R3.5: only due approved revisions; no payroll execution.
\Illuminate\Support\Facades\Schedule::command('payroll:apply-revisions')->dailyAt('00:15')->withoutOverlapping();

// D166 (5) AI-Q5: chat photos are kept one day
\Illuminate\Support\Facades\Schedule::command('ai:attachments-purge')->hourly()->withoutOverlapping();

// D365 BELL.1: a notice written for a later time is announced once, when its time comes
\Illuminate\Support\Facades\Schedule::command('notices:announce')->everyMinute()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('fees:remind')->everyFiveMinutes()->withoutOverlapping();   // D377 (3) DUE.2
\Illuminate\Support\Facades\Schedule::command('sms:dispatch')->everyMinute()->withoutOverlapping();   // D374 (5) CPL.2

// D187 SUB.1: module subscriptions' trial / grace / read-only state
\Illuminate\Support\Facades\Schedule::command('subscriptions:refresh')->dailyAt('00:40')->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('academic:switch-years')->hourlyAt(25)->withoutOverlapping(50);   // D300 (4) AY.5; D399: every hour, so a night with the server off is caught up
\Illuminate\Support\Facades\Schedule::command('support:auto-close')->dailyAt('03:20')->withoutOverlapping();   // D193 SUP.1
\Illuminate\Support\Facades\Schedule::command('exports:prune')->hourly()->withoutOverlapping();   // D193 EXP.1
\Illuminate\Support\Facades\Schedule::command('exams:remind-entry')->dailyAt('07:40')->withoutOverlapping();   // D197 AAD.6
\Illuminate\Support\Facades\Schedule::command('substitution:sms-sweep')->everyFifteenMinutes()->withoutOverlapping();   // D201 SUBM.2
\Illuminate\Support\Facades\Schedule::command('admission:promote')->dailyAt('00:55')->withoutOverlapping();   // D209 ACY.4
\Illuminate\Support\Facades\Schedule::command('installments:daily')->dailyAt('09:10')->withoutOverlapping();   // D211 INST.2
\Illuminate\Support\Facades\Schedule::command('risk:evaluate')->dailyAt('05:20')->withoutOverlapping();   // D216 RISK.1
\Illuminate\Support\Facades\Schedule::command('library:overdue')->dailyAt('07:30')->timezone('Asia/Dhaka')->withoutOverlapping();   // D227 (8)
\Illuminate\Support\Facades\Schedule::command('hostel:mess-close')->dailyAt('00:30')->timezone('Asia/Dhaka')->withoutOverlapping();   // D233 HST.3: last month on the 1st (idempotent daily)
\Illuminate\Support\Facades\Schedule::command('meetings:remind')->dailyAt('18:00')->timezone('Asia/Dhaka')->withoutOverlapping();   // D235 MTG.1: the evening before
\Illuminate\Support\Facades\Schedule::command('devices:health')->everyFiveMinutes()->withoutOverlapping();   // D249 ADV.2
\Illuminate\Support\Facades\Schedule::command('devices:prune')->dailyAt('03:50')->timezone('Asia/Dhaka')->withoutOverlapping();   // D249 ADV.2: raw JSON 90 days
\Illuminate\Support\Facades\Schedule::command('presence:settle')->everyFiveMinutes()->withoutOverlapping();   // D383 WIFI.1
\Illuminate\Support\Facades\Schedule::command('presence:remind')->everyFiveMinutes()->withoutOverlapping();   // D383 (4), (13) WIFI.2
\Illuminate\Support\Facades\Schedule::command('presence:prune')->dailyAt('03:55')->timezone('Asia/Dhaka')->withoutOverlapping();   // D383 (13): a year
\Illuminate\Support\Facades\Schedule::command('visitors:purge-photos')->dailyAt('03:40')->timezone('Asia/Dhaka')->withoutOverlapping();   // D240 (6): photos 90 days
\Illuminate\Support\Facades\Schedule::command('online-exams:purge-recordings')->dailyAt('03:50')->timezone('Asia/Dhaka')->withoutOverlapping();   // D247 (16): camera recordings 30 days after the exam
\Illuminate\Support\Facades\Schedule::command('syllabus:digest')->weeklyOn(6, '08:00')->timezone('Asia/Dhaka')->withoutOverlapping();   // D224 (3): Saturday morning
\Illuminate\Support\Facades\Schedule::command('risk:prune')->dailyAt('05:40')->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();   // D217 OPAY.1
// D270 CDM.1: custom domains at Cloudflare for SaaS - pending checks (and feature / suspension sweep), daily recheck of active ones
\Illuminate\Support\Facades\Schedule::command('domains:verify-pending')->everyTenMinutes()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('domains:recheck-active')->dailyAt('03:00')->withoutOverlapping();
// D281 CDM.3: bought domains - pending registrations, attach, wallet renewal cycle (the Cloudflare read is once a day per domain)
\Illuminate\Support\Facades\Schedule::command('domains:purchases')->everyTenMinutes()->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('alarms:send')->weeklyOn(5, '18:10')->timezone('Asia/Dhaka')->withoutOverlapping();   // D386 (4) WAKE.1
\Illuminate\Support\Facades\Schedule::command('push:forget-idle')->dailyAt('04:20')->withoutOverlapping();   // D365 (3) PUSH.1
// D365 (4a) PUSH.3: birthday greeting at 08:00 (owner); classes without attendance once a day, evening institutions later
\Illuminate\Support\Facades\Schedule::command('birthdays:greet')->dailyAt('08:00')->timezone('Asia/Dhaka')->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('attendance:missing')->dailyAt('15:00')->timezone('Asia/Dhaka')->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('attendance:missing --evening')->dailyAt('21:00')->timezone('Asia/Dhaka')->withoutOverlapping();
\Illuminate\Support\Facades\Schedule::command('reminders:tomorrow')->dailyAt('18:30')->timezone('Asia/Dhaka')->withoutOverlapping();   // D365 (4a) PUSH.3
\Illuminate\Support\Facades\Schedule::command('finance:daily-count')->dailyAt('20:00')->timezone('Asia/Dhaka')->withoutOverlapping();   // D365 (4a) PUSH.3
