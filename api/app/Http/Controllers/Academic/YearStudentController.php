<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Models\{AcademicYear, YearStudent};
use App\Services\Academic\YearStudentService;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D300 (2)(3) AY.2: who is in which class of a coming academic year; admission (staff) and promotion (principal) are independent.
class YearStudentController extends Controller
{
    public function __construct(private YearStudentService $places) {}

    /** GET /academic/years/{id}/students?program_id= */
    public function index(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $request->validate(['program_id' => 'nullable|integer']);
        return response()->json(['success' => true, 'data' => $this->places->list($year, $request->integer('program_id') ?: null)]);
    }

    /** POST /academic/years/{id}/students - admission into a class of that year */
    public function store(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);   // another institution's year is a 404 before any validation
        $d = $request->validate(['student_id' => ['required', 'integer', $this->own('students')], 'program_id' => ['required', 'integer', $this->own('programs')],
            'group_id' => ['nullable', 'integer', $this->own('academic_groups')], 'source' => 'sometimes|in:admission,repeat']);   // D317: repeat = the same class again
        $row = $this->places->place($year, $d['student_id'], $d['program_id'], $d['group_id'] ?? null, $d['source'] ?? 'admission', $request->user()->id);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->places->row($row)], 201);
    }

    /**
     * D332/D333 NYA.4 POST /academic/years/{id}/new-student: a brand-new student's admission into a class of a coming year in one step -
     * the student is created and admitted directly (confirmed, paid or not; unpaid fees stay as dues). An optional roll (unique in that
     * class of that year; empty = the next by serial) and an optional referrer (an active teacher / staff member of this institution).
     * The admin, staff and teachers; only the admin records the guardian's paper consent (as D169 for staff).
     */
    public function storeNew(Request $request, int $id, \App\Services\StudentService $students, \App\Services\ConsentService $consents)
    {
        $year = AcademicYear::findOrFail($id);
        $t = Tenancy::current()->id;
        $request->merge(\App\Support\Digits::studentInput($request->all()));
        // D335 FAF.1: the full admission form (the same rules as adding a student), without the section / fee / discount / sibling boxes
        $full = collect((new \App\Http\Requests\Academic\StoreStudentRequest())->rules())
            ->reject(fn ($r, $k) => in_array($k, ['batch_id', 'roll_no', 'fee_override', 'sibling_of', 'sibling_index'], true) || str_starts_with($k, 'waivers'))->all();
        $d = $request->validate($full + [
            'program_id' => ['required', 'integer', $this->own('programs')], 'group_id' => ['nullable', 'integer', $this->own('academic_groups')],
            'roll_no' => 'nullable|integer|min:1|max:9999',
            'referred_by' => ['nullable', 'integer', Rule::exists('users', 'id')->where('institution_id', $t)->whereIn('role', ['teacher', 'institution_staff'])->where('is_active', 1)->whereNull('deleted_at')],
        ]);
        $admin = $request->user()->role === 'admin';
        if (!$admin) unset($d['admission_date'], $d['board_reg_no'], $d['board_roll_no'], $d['consent_data'], $d['consent_sms'], $d['consent_guardian_name']);   // D294: the admin sets these
        $row = \Illuminate\Support\Facades\DB::transaction(function () use ($d, $year, $students, $consents, $request) {
            $profile = collect($d)->except(['program_id', 'group_id', 'roll_no', 'referred_by', 'photo', 'consent_data', 'consent_sms', 'consent_guardian_name', 'permanent_same'])->all();
            $profile['admission_date'] ??= today()->toDateString();
            $student = $students->create($profile);
            if ($request->hasFile('photo')) $student->forceFill(['photo' => \App\Support\StudentFiles::storePhoto($student, $request->file('photo'))])->save();
            if (!empty($d['referred_by'])) {
                $student->forceFill(['referred_by' => $d['referred_by']])->save();
                \App\Models\AuditLog::record('student.referrer_changed', $student, ['from' => null, 'to' => (int) $d['referred_by']]);
            }
            $guardian = ['name' => $d['consent_guardian_name'] ?? $d['father_name'] ?? $d['mother_name'] ?? null];
            foreach (['consent_data' => 'data_processing', 'consent_sms' => 'sms'] as $field => $type) {
                if (!empty($d[$field])) $consents->record($student, $type, 'paper', $guardian, $request->user()->id);
            }
            return $this->places->placeDirect($year, $student->id, (int) $d['program_id'], $d['group_id'] ?? null, $d['roll_no'] ?? null, $request->user()->id);
        });
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->places->row($row)], 201);
    }

    /** D332 NYA.4 PUT /students/{id}/referrer {referred_by|null} (admin): set, change or clear a student's referrer; audited */
    public function updateReferrer(Request $request, int $id)
    {
        $student = \App\Models\Student::findOrFail($id);
        $d = $request->validate(['referred_by' => ['present', 'nullable', 'integer', Rule::exists('users', 'id')->where('institution_id', Tenancy::current()->id)
            ->whereIn('role', ['teacher', 'institution_staff'])->where('is_active', 1)->whereNull('deleted_at')]]);
        $from = $student->referred_by;
        $student->forceFill(['referred_by' => $d['referred_by']])->save();
        if ($from !== $student->referred_by) \App\Models\AuditLog::record('student.referrer_changed', $student, ['from' => $from, 'to' => $student->referred_by]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['referred_by' => $student->referred_by]]);
    }

    /** D332 NYA.4 GET /academic/referrers: the active teachers and staff who may be named as a referrer */
    public function referrers()
    {
        return response()->json(['success' => true, 'data' => \App\Models\User::whereIn('role', ['teacher', 'institution_staff'])->where('is_active', 1)
            ->orderBy('name')->get(['id', 'name', 'role'])->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'role' => $u->role])->values()]);
    }

    /** POST /academic/years/{id}/promote - the principal promotes students without admission */
    public function promote(Request $request, int $id)
    {
        $year = AcademicYear::findOrFail($id);
        $d = $request->validate(['program_id' => ['required', 'integer', $this->own('programs')], 'group_id' => ['nullable', 'integer', $this->own('academic_groups')],
            'student_ids' => 'required|array|min:1|max:500', 'student_ids.*' => 'integer']);
        $out = $this->places->promote($year, $d['program_id'], $d['group_id'] ?? null, $d['student_ids'], $request->user()->id);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $out]);
    }

    /** DELETE /academic/years/{id}/students/{studentId} - take back a student's place; D317 (C)(b): answers the receipts to refund */
    public function destroy(int $id, int $studentId)
    {
        $row = YearStudent::where('academic_year_id', AcademicYear::findOrFail($id)->id)->where('student_id', $studentId)->firstOrFail();
        $this->places->cancel($row);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['receipts' => $this->places->receipts($row)]]);
    }

    /** D317 (C)(a): POST /academic/years/{id}/students/{studentId}/special-promote {reason} */
    public function specialPromote(Request $request, int $id, int $studentId)
    {
        $row = YearStudent::where('academic_year_id', AcademicYear::findOrFail($id)->id)->where('student_id', $studentId)->firstOrFail();
        $d = $request->validate(['reason' => 'required|string|min:3|max:500']);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->places->row($this->places->specialPromote($row, $d['reason'], $request->user()->id))]);
    }

    private function own(string $table)
    {
        return Rule::exists($table, 'id')->where('institution_id', Tenancy::current()->id);
    }
}
