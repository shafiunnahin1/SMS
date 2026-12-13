<?php

use App\Support\Religion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// D314 REL.1: a religion subject (subjects.religion; NULL = an ordinary subject) and students.religion as keys
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subjects', function (Blueprint $t) {
            $t->string('religion', 20)->nullable()->after('is_optional');
        });
        // unambiguous free text becomes a key; anything else is left for the admin to fix
        DB::table('students')->whereNotNull('religion')->select('id', 'religion')->orderBy('id')   // guard:allow(C7) every tenant's rows, one column mapped
            ->chunkById(500, function ($rows) {
                foreach ($rows as $r) {
                    $key = Religion::fromText($r->religion);
                    if ($key !== null && $key !== $r->religion) DB::table('students')->where('id', $r->id)->update(['religion' => $key]);   // guard:allow(C7)
                }
            });
    }

    public function down(): void
    {
        Schema::table('subjects', fn (Blueprint $t) => $t->dropColumn('religion'));
    }
};
