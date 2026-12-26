<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D378 (2) WPUSH.1: a browser may hold a push token as well; no row changes
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE mobile_devices MODIFY platform ENUM('android','ios','web') NOT NULL DEFAULT 'android'");   // guard:allow(C7) schema change, no tenant data
    }

    public function down(): void
    {
        DB::table('mobile_devices')->where('platform', 'web')->delete();   // guard:allow(C7) every tenant's browser registrations, before the value goes away; a browser registers again
        DB::statement("ALTER TABLE mobile_devices MODIFY platform ENUM('android','ios') NOT NULL DEFAULT 'android'");   // guard:allow(C7)
    }
};
