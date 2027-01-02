<?php

namespace App\Http\Controllers\Cpd;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Teacher, TeacherTraining};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

// D244 CPD.1: one teacher's trainings. The admin / staff see a teacher's history and correct or cancel an entry (a self-reported one
// too); a teacher sees their own trainings and total completed hours and adds an outside training (self-reported: no programme).
// Certificates (PDF or image) are on the private disk behind a 10-minute signed link. Nothing is deleted.
class TeacherTrainingController extends Controller
{
    /** GET /teachers/{id}/trainings */
    public function forTeacher(int $id)
    {
        $teacher = Teacher::with('user:id,name')->findOrFail($id);
        return response()->json(['success' => true, 'data' => self::history($teacher)]);
    }

    /** PUT /teacher-trainings/{id} - correct an entry (not a cancelled one) */
    public function update(Request $request, int $id)
    {
        $t = TeacherTraining::findOrFail($id);
        if ($t->status === 'cancelled') throw ValidationException::withMessages(['status' => __('cpd.cancelled_locked')]);
        $f = $request->validate(['title' => 'sometimes|string|max:150', 'type' => 'nullable|string|max:50', 'completed_date' => 'nullable|date_format:Y-m-d|before_or_equal:today',
            'duration_hours' => 'nullable|integer|min:0|max:2000', 'notes' => 'nullable|string|max:1000'] + self::certificateRule());
        unset($f['certificate']);
        if ($t->status === 'planned') unset($f['completed_date']);   // a planned entry is completed through the programme
        $t->update($f);
        self::storeCertificate($request, $t);
        AuditLog::record('cpd.training_corrected', $t, ['fields' => array_keys($f)]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::row($t->fresh(['teacher.user:id,name', 'program']))]);
    }

    /** PATCH /teacher-trainings/{id}/cancel */
    public function cancel(int $id)
    {
        $t = TeacherTraining::findOrFail($id);
        if ($t->status === 'cancelled') throw ValidationException::withMessages(['status' => __('cpd.already_cancelled')]);
        $t->update(['status' => 'cancelled']);
        AuditLog::record('cpd.training_cancelled', $t);
        app(\App\Services\Notifications\OfficeAnnouncer::class)->trainingCancelled($t);   // D365 PUSH.3
        return response()->json(['success' => true, 'message' => __('cpd.cancelled'), 'data' => self::row($t->fresh(['teacher.user:id,name', 'program']))]);
    }

    /** GET /teacher/trainings - the signed-in teacher's own */
    public function mine(Request $request)
    {
        return response()->json(['success' => true, 'data' => self::history($this->me($request))]);
    }

    /** POST /teacher/trainings - an outside training the teacher did (self-reported, completed) */
    public function selfReport(Request $request)
    {
        $teacher = $this->me($request);
        $f = $request->validate(['title' => 'required|string|max:150', 'type' => 'nullable|string|max:50', 'completed_date' => 'required|date_format:Y-m-d|before_or_equal:today',
            'duration_hours' => 'required|integer|min:0|max:2000', 'notes' => 'nullable|string|max:1000'] + self::certificateRule());
        unset($f['certificate']);
        $t = TeacherTraining::create($f + ['teacher_id' => $teacher->id, 'program_id' => null, 'status' => 'completed']);
        self::storeCertificate($request, $t);
        AuditLog::record('cpd.self_reported', $t);
        app(\App\Services\Notifications\OfficeAnnouncer::class)->trainingReported($t);   // D365 PUSH.3
        return response()->json(['success' => true, 'message' => __('cpd.self_reported'), 'data' => self::row($t->fresh(['teacher.user:id,name', 'program']))], 201);
    }

    // ---- helpers ----

    private function me(Request $request): Teacher
    {
        return Teacher::with('user:id,name')->where('user_id', $request->user()->id)->firstOrFail();
    }

    private static function history(Teacher $teacher): array
    {
        $rows = TeacherTraining::with('program')->where('teacher_id', $teacher->id)->orderByDesc('id')->limit(500)->get();
        return ['teacher' => ['id' => $teacher->id, 'name' => $teacher->user?->name, 'employee_id' => $teacher->employee_id],
            'total_hours' => (int) $rows->where('status', 'completed')->sum('duration_hours'), 'completed_count' => $rows->where('status', 'completed')->count(),
            'trainings' => $rows->map(fn ($t) => self::row($t))->values()];
    }

    public static function certificateRule(): array
    {
        return ['certificate' => 'nullable|file|mimes:pdf,jpeg,png,webp|max:5120'];
    }

    public static function storeCertificate(Request $request, TeacherTraining $t): void
    {
        if (!$request->hasFile('certificate')) return;
        $file = $request->file('certificate');
        $old = $t->certificate_path;
        $t->forceFill(['certificate_path' => $file->storeAs("institutions/{$t->institution_id}/cpd", 'certificate-' . $t->id . '-' . Str::uuid() . '.' . $file->extension(), 'private')])->save();
        if ($old) Storage::disk('private')->delete($old);
    }

    public static function row(TeacherTraining $t): array
    {
        return ['id' => $t->id, 'teacher_id' => $t->teacher_id, 'teacher_name' => $t->relationLoaded('teacher') ? $t->teacher?->user?->name : null,
            'program_id' => $t->program_id, 'program_title' => $t->program?->title, 'title' => $t->title ?? $t->program?->title, 'type' => $t->type,
            'self_reported' => $t->program_id === null, 'status' => $t->status, 'completed_date' => $t->completed_date?->toDateString(),
            'duration_hours' => $t->duration_hours, 'notes' => $t->notes, 'has_certificate' => (bool) $t->certificate_path,
            'certificate_url' => $t->certificate_path ? Storage::disk('private')->temporaryUrl($t->certificate_path, now()->addMinutes(10)) : null];
    }
}
