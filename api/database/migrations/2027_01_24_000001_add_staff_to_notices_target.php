<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D365 BELL.1: a notice may be for the accountants and staff only; no row changes
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE notices MODIFY target ENUM('all','students','teachers','parents','staff') DEFAULT 'all'");   // guard:allow(C7) schema change, no tenant data
    }

    public function down(): void
    {
        // a staff notice must not become everybody's: it goes back to "not published", which only the admin sees
        DB::table('notices')->where('target', 'staff')->update(['target' => 'teachers', 'published_at' => null]);   // guard:allow(C7) every tenant's rows, before the value goes away
        DB::statement("ALTER TABLE notices MODIFY target ENUM('all','students','teachers','parents') DEFAULT 'all'");   // guard:allow(C7)
    }
};
