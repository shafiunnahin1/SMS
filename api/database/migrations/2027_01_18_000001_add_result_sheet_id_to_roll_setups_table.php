<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D345 FRR.2: the published result sheet a class's new rolls come from; NULL = the old way (exam group percentages)
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roll_setups', function (Blueprint $t) {
            $t->unsignedBigInteger('result_sheet_id')->nullable()->after('weights');
            $t->foreign('result_sheet_id')->references('id')->on('result_sheets');
        });
    }

    public function down(): void
    {
        Schema::table('roll_setups', function (Blueprint $t) {
            $t->dropForeign(['result_sheet_id']);
            $t->dropColumn('result_sheet_id');
        });
    }
};
