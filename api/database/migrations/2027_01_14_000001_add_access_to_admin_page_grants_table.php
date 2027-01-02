<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D322 (2) ACC.1: a granted admin page is either view (GET only) or edit; today's grants keep full rights (default edit)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('admin_page_grants', function (Blueprint $t) {
            $t->enum('access', ['view', 'edit'])->default('edit')->after('page_key');
        });
    }

    public function down(): void
    {
        Schema::table('admin_page_grants', function (Blueprint $t) {
            $t->dropColumn('access');
        });
    }
};
