<?php

namespace App\Console\Commands;

use App\Models\{AuditLog, Institution, Student};
use App\Services\Auth\StudentPasswordService;
use App\Support\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * D381 (5) STPW.1: students who still have the student ID as a password they never changed get a generated one. An ID converted by
 * students:numeric-ids (D160) left the OLD ID as the password, so that is looked at too. Part of the deployment; running it again
 * changes nobody, because a student who got one no longer has the first-login mark. It prints a number only.
 */
class IssueStudentPasswords extends Command
{
    protected $signature = 'students:issue-passwords';
    protected $description = 'D381: a generated password for students whose password is still the student ID';

    public function handle(StudentPasswordService $passwords): int
    {
        $done = 0;
        // every institution, a suspended one too: its students must not come back with the ID as password
        foreach (Institution::orderBy('id')->cursor() as $institution) Tenancy::as($institution, function () use ($passwords, &$done) {
            Student::whereHas('user', fn ($q) => $q->where('role', 'student')->where('must_change_password', true)->whereNull('issued_password'))
                ->with('user')->chunkById(200, function ($students) use ($passwords, &$done) {
                    $old = AuditLog::where('action', 'student.id_converted')->where('model', 'Student')->whereIn('model_id', $students->pluck('id'))->get()->groupBy('model_id');
                    foreach ($students as $s) {
                        $ids = array_unique(array_filter([$s->student_id, $s->user->username, ...($old->get($s->id)?->map(fn ($a) => $a->new_data['old'] ?? null)->all() ?? [])]));
                        foreach ($ids as $id) {
                            if (!Hash::check((string) $id, $s->user->password)) continue;
                            $passwords->issue($s->user);
                            $done++;
                            break;
                        }
                    }
                });
        });
        $this->info("{$done} student(s) got a generated password");
        return self::SUCCESS;
    }
}
