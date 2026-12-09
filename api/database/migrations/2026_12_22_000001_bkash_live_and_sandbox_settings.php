<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D265 (2): the single bKash merchant setting moves once to the set its toggle shows today (live or sandbox). Only setting keys
// are renamed - no schema change; the values (secrets stay encrypted) are not read or changed. A set already saved is kept.
return new class extends Migration
{
    private const FIELDS = ['app_key', 'app_secret', 'username', 'password', 'base_url'];

    public function up(): void
    {
        $mode = $this->mode();
        foreach (self::FIELDS as $f) {
            if (DB::table('platform_settings')->where('setting_key', "bkash_{$mode}_{$f}")->exists()) continue;
            DB::table('platform_settings')->where('setting_key', "bkash_{$f}")->update(['setting_key' => "bkash_{$mode}_{$f}"]);
        }
    }

    public function down(): void
    {
        $mode = $this->mode();
        foreach (self::FIELDS as $f) {
            if (DB::table('platform_settings')->where('setting_key', "bkash_{$f}")->exists()) continue;
            DB::table('platform_settings')->where('setting_key', "bkash_{$mode}_{$f}")->update(['setting_key' => "bkash_{$f}"]);
        }
    }

    private function mode(): string
    {
        $raw = DB::table('platform_settings')->where('setting_key', 'bkash_sandbox')->value('value');
        $v = $raw === null ? null : (json_decode((string) $raw, true)['v'] ?? null);
        return ($v === null ? (bool) config('services.bkash.sandbox') : (bool) $v) ? 'sandbox' : 'live';
    }
};
