<?php

namespace App\Http\Controllers\Academic;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Student, Teacher};
use App\Services\{AcademicStructureService, DepartmentRequestContextService};
use App\Services\Auth\StudentPasswordService;
use Illuminate\Http\Request;

// D381 (4) STPW.1: the student's generated password, for those who may edit the student: the admin and a person with the students page
// ticked "edit", staff with staff.student.update in the selected department, a teacher for the own classes and sections (D287 (2)).
// (AdminPanel answers a page tick: such a request comes here as `admin`.) The activity log names the person and the student, never the password.
class StudentPasswordController extends Controller
{
    public function __construct(private StudentPasswordService $passwords) {}

    /** null = the student has set an own password, which nobody can see */
    public function show(Request $request, int $id)
    {
        $student = $this->student($request, $id);
        $password = $student->user->issued_password;
        if ($password !== null) AuditLog::record('student.password_shown', $student);
        return $this->answer($password);
    }

    public function store(Request $request, int $id)
    {
        $student = $this->student($request, $id);
        $password = $this->passwords->issue($student->user);
        AuditLog::record('student.password_renewed', $student);
        return $this->answer($password);
    }

    private function answer(?string $password)
    {
        return response()->json(['success' => true, 'data' => ['password' => $password]])->header('Cache-Control', 'no-store, private');
    }

    private function student(Request $request, int $id): Student
    {
        $student = Student::with('user')->findOrFail($id);
        $role = $request->user()->role;
        if ($role === 'institution_staff') app(DepartmentRequestContextService::class)->forRoute($request);
        if ($role === 'teacher' && !self::teaches($request, $student)) throw new BusinessException(__('errors.forbidden'), 'forbidden', 403);
        if (!$student->user || $student->user->role !== 'student' || $student->anonymized_at) throw new BusinessException(__('errors.student_no_account'), 'student_no_account', 409);
        return $student;
    }

    /** the student is in one of the teacher's own classes or sections now */
    public static function teaches(Request $request, Student $student): bool
    {
        $teacher = Teacher::where('user_id', $request->user()->id)->first();
        return $teacher && $student->activeEnrollments()->whereIn('batch_id', app(AcademicStructureService::class)->batchesOf($teacher)->pluck('id'))->exists();
    }
}
