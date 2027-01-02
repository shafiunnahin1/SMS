<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D366 (1) LCR.1: a teacher's leave may be a draft while the substitutes are asked; no row changes
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE leave_applications MODIFY status ENUM('pending','approved','rejected','cancelled','draft') DEFAULT 'pending'");   // guard:allow(C7) schema change, no tenant data
    }

    public function down(): void
    {
        // a draft was never handed in: it must not become a request
        DB::table('leave_applications')->where('status', 'draft')->update(['status' => 'cancelled']);   // guard:allow(C7) every tenant's rows, before the value goes away
        DB::statement("ALTER TABLE leave_applications MODIFY status ENUM('pending','approved','rejected','cancelled') DEFAULT 'pending'");   // guard:allow(C7)
    }
};
