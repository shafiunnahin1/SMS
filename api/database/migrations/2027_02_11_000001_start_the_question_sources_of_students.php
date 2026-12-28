<?php

use App\Services\Learner\StudentSourceService;
use Illuminate\Database\Migrations\Migration;

// D382 (3), D384 (3) QBSRC.1: the first choice of the sources open to students, from the published questions of this moment: board and admission
// as a whole, elsewhere only the names of a test (selection) exam. The moment is kept: a pack bought before it keeps all its questions
// (D382 (6)). One platform setting, no table or column. down() keeps it: the older code does not read it.
return new class extends Migration
{
    public function up(): void { app(StudentSourceService::class)->start(); }

    public function down(): void {}
};
