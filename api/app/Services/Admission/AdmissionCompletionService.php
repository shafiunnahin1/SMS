<?php

namespace App\Services\Admission;

use App\Models\{AuditLog, Enrollment, FeeCategory, ParentStudent, Student, User};
use App\Services\{EnrollmentService, FeeService};
use App\Support\Tenancy;
use Illuminate\Support\Collection;

// D275 ADF.2 (docs/modules/fees-advanced.md "Admission fee and discounts (D275)" §2): an admission into a batch waits as a
// `pending` enrollment while a fee marked `completes_admission` applies to it; it becomes `active` once those dues are settled.
class AdmissionCompletionService
{
    public function __construct(private FeeService $fees) {}

    /** The marked categories (once / yearly) whose amount for this enrollment is above 0 */
    public function requiredCategories(Enrollment $e): Collection
    {
        return FeeCategory::where('completes_admission', true)->orderBy('id')->get()
            ->filter(fn ($c) => $this->fees->resolveAmount($e, $c) !== null)->values();
    }

    /** Every pending enrollment of the student whose marked dues are all paid or discounted to 0 becomes active (same transaction as the caller) */
    public function completeSettled(Student $s): void
    {
        // D317 NYA.1: a payment or a discount may confirm the student's place in a coming year
        \App\Models\YearStudent::where('student_id', $s->id)->whereIn('status', \App\Models\YearStudent::OPEN)->with('year')->get()
            ->each(fn ($y) => app(\App\Services\Academic\YearStudentService::class)->sync($y->setRelation('student', $s)));
        $pending = Enrollment::where('student_id', $s->id)->where('status', 'pending')->orderBy('id')->get();
        if ($pending->isEmpty()) return;
        $open = $this->fees->dueLines($s)->pluck('enrollment_id')->unique();
        foreach ($pending as $e) {
            if ($open->contains($e->id)) continue;
            $this->activate($e);
        }
    }

    public function activate(Enrollment $e): void
    {
        $student = $e->student;
        $e->update(['status' => 'active', 'is_primary' => !$student->primaryEnrollment()->exists()]);   // enrolled_at unchanged
        app(EnrollmentService::class)->syncCache($student);
        if (auth()->id()) AuditLog::record('admission.completed', $e);   // the hourly year switch has no user (D399); ids only, no names or amounts (G9)
    }

    /** A student waiting only on pending enrollments (no active one) */
    public function incomplete(Student $s): bool
    {
        $statuses = Enrollment::where('student_id', $s->id)->whereIn('status', ['active', 'pending'])->pluck('status');
        return $statuses->contains('pending') && !$statuses->contains('active');
    }

    /** Student and parent logins wait for the admission: a parent is refused only when every linked child is incomplete */
    public function blocksLogin(User $user): bool
    {
        if (!in_array($user->role, ['student', 'parent'], true) || !$user->institution_id) return false;
        // a token can be issued outside a tenant request (console, tests): read in the user's own institution, never another
        if (!Tenancy::current()) {
            $inst = \App\Models\Institution::find($user->institution_id);
            return $inst ? Tenancy::as($inst, fn () => $this->blocksLogin($user)) : false;
        }
        if ($user->role === 'student') {
            $s = Student::where('user_id', $user->id)->first();
            return $s !== null && $this->incomplete($s);
        }
        if ($user->role === 'parent') {
            $children = Student::whereIn('id', ParentStudent::where('parent_user_id', $user->id)->select('student_id'))->get();
            return $children->isNotEmpty() && $children->every(fn ($s) => $this->incomplete($s));
        }
        return false;
    }
}
