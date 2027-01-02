<?php

namespace App\Console\Commands;

use App\Models\{AttendanceDevice, User};
use App\Notifications\GeneralNotification;
use App\Support\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

// D249 ADV.2 (attendance-devices.md section 5): during school hours (settings.devices.school_hours, default 07:00-17:00 Dhaka, not
// Friday) an active device silent for 15 minutes tells the admins in the app - once per silence (it speaks again -> a new silence).
class DevicesHealth extends Command
{
    protected $signature = 'devices:health';
    protected $description = 'Tell the admins in the app about attendance devices that went silent';

    public function handle(): int
    {
        $n = 0;
        $now = now()->setTimezone('Asia/Dhaka');
        Tenancy::each(function ($i) use (&$n, $now) {
            if (!app(\App\Services\ModuleGate::class)->allows($i, 'attendance_devices')) return;
            [$from, $to] = explode('-', (string) data_get($i->settings, 'devices.school_hours', '07:00-17:00')) + [1 => '17:00'];
            if ($now->isFriday() || $now->format('H:i') < $from || $now->format('H:i') > $to) return;
            foreach (AttendanceDevice::where('status', 'active')->get() as $d) {
                if ($d->last_seen_at && $d->last_seen_at->gt(now()->subMinutes(15))) continue;
                $key = 'device-silent:' . $d->id . ':' . ($d->last_seen_at?->getTimestamp() ?? 'never');
                if (!Cache::add($key, 1, now()->addDays(2))) continue;   // told already for this silence
                foreach (User::where('role', 'admin')->where('is_active', true)->get() as $u) {
                    $u->notify(new GeneralNotification(__('attendance_devices.silent_title'), __('attendance_devices.silent_body', ['name' => $d->name]), 'device_silent', ['device_id' => $d->id]));
                }
                $n++;
            }
        });
        $this->info("silent {$n}");
        return self::SUCCESS;
    }
}
