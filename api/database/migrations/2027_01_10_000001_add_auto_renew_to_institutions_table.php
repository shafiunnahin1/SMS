<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D320 BIL.1: due module subscriptions renew from the wallet automatically; on for every institution, the admin may switch it off.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', fn (Blueprint $t) => $t->boolean('auto_renew')->default(true)->after('sms_balance'));
    }

    public function down(): void
    {
        Schema::table('institutions', fn (Blueprint $t) => $t->dropColumn('auto_renew'));
    }
};
