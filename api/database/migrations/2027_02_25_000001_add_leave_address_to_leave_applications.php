<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D393 (2) LVF.2: where the person stays during the leave; optional, so the older rows stay empty
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_applications', fn (Blueprint $t) => $t->string('leave_address')->nullable()->after('reason'));
    }

    public function down(): void
    {
        Schema::table('leave_applications', fn (Blueprint $t) => $t->dropColumn('leave_address'));
    }
};
