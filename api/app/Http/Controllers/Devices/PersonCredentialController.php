<?php

namespace App\Http\Controllers\Devices;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Imports\SheetReader;
use App\Models\{AuditLog, PersonCredential, StaffMember, Student, Teacher};
use App\Services\Analytics\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// D249 ADV.1 (attendance-devices.md section 2): who a card UID / device user-ID / QR value belongs to. NEVER a fingerprint (D35):
// the device keeps and matches the fingerprint and sends only its own user-ID. Kept until removed.
// Who: the admin (students, teachers, staff); staff with staff.student.store in the selected department (students); a teacher
// (students of their own batches). The same people read the list, each within the same limits.
class PersonCredentialController extends Controller
{
    public function __construct(private AnalyticsService $analytics) {}

    /** GET /person-credentials?person_type=&person_id=&q= */
    public function index(Request $request)
    {
        $f = $request->validate(['person_type' => ['nullable', Rule::in(PersonCredential::TYPES)], 'person_id' => 'nullable|integer', 'q' => 'nullable|string|max:64']);
        $q = PersonCredential::query()->orderByDesc('id')->limit(500);
        if (!$this->isAdmin($request)) {
            $q->where('person_type', 'student');
            if ($t = $this->teacher($request)) $q->whereIn('person_id', $this->ownStudentIds($t) ?: [0]);
        }
        if (!empty($f['person_type'])) $q->where('person_type', $f['person_type']);
        if (!empty($f['person_id'])) $q->where('person_id', $f['person_id']);
        if (!empty($f['q'])) $q->where('value', 'like', '%' . addcslashes($f['q'], '%_\\') . '%');
        return response()->json(['success' => true, 'data' => $this->rows($q->get())]);
    }

    /** POST /person-credentials { person_type, person_id, kind, value } */
    public function store(Request $request)
    {
        $f = $request->validate([
            'person_type' => ['required', Rule::in(PersonCredential::TYPES)],
            'person_id' => 'required_without:person_code|nullable|integer',
            'person_code' => 'required_without:person_id|nullable|string|max:50',   // ADV.3: the student ID / employee ID people know
            'kind' => ['required', Rule::in(PersonCredential::KINDS)],
            'value' => 'required|string|max:64',
        ]);
        $f['value'] = trim($f['value']);
        $f['person_id'] = $f['person_id'] ?? self::idFromCode($f['person_type'], $f['person_code']);
        unset($f['person_code']);
        $this->checkPerson($request, $f['person_type'], (int) $f['person_id'], 'person_id');
        $c = DB::transaction(fn () => $this->bind($f));
        AuditLog::record('person_credential.created', $c, ['person_type' => $c->person_type, 'person_id' => $c->person_id, 'kind' => $c->kind]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->rows(collect([$c]))[0]], 201);
    }

    /** POST /person-credentials/import (file: CSV / XLSX with columns student_id, value and optional kind) - all rows or none */
    public function import(Request $request)
    {
        $request->validate(['file' => 'required|file|max:2048|mimes:csv,txt,xlsx']);
        $file = $request->file('file');
        $sheet = SheetReader::read($file->getRealPath(), strtolower($file->getClientOriginalExtension()));
        if (!in_array('student_id', $sheet['headers'], true) || !in_array('value', $sheet['headers'], true)) {
            throw ValidationException::withMessages(['file' => [__('attendance_devices.import_headers')]]);
        }
        if (count($sheet['rows']) === 0 || count($sheet['rows']) > 2000) throw ValidationException::withMessages(['file' => [__('attendance_devices.import_rows')]]);
        $errors = []; $todo = []; $seen = [];
        $ids = Student::whereIn('student_id', array_column($sheet['rows'], 'student_id'))->pluck('id', 'student_id');
        $teacher = $this->teacher($request);
        $own = $teacher ? array_flip($this->ownStudentIds($teacher)) : null;
        foreach ($sheet['rows'] as $line => $r) {
            $kind = ($r['kind'] ?? '') !== '' ? $r['kind'] : 'rfid';
            $value = $r['value'];
            $sid = $ids[$r['student_id']] ?? null;
            if (!$sid || ($own !== null && !isset($own[$sid]))) $errors[] = ['row' => $line, 'error' => __('attendance_devices.import_no_student')];
            elseif ($value === '' || mb_strlen($value) > 64 || !in_array($kind, PersonCredential::KINDS, true)) $errors[] = ['row' => $line, 'error' => __('attendance_devices.import_bad_value')];
            elseif (isset($seen[$kind . '|' . $value])) $errors[] = ['row' => $line, 'error' => __('attendance_devices.import_repeated')];
            else { $seen[$kind . '|' . $value] = true; $todo[$line] = ['person_type' => 'student', 'person_id' => (int) $sid, 'kind' => $kind, 'value' => $value]; }
        }
        if (!$errors) {
            try {
                DB::transaction(function () use ($todo) { foreach ($todo as $line => $f) $this->bind($f, $line); });
            } catch (BusinessException $e) {
                $errors[] = ['row' => $e->params['row'] ?? null, 'error' => __('errors.credential_taken')];
            }
        }
        if ($errors) return response()->json(['success' => false, 'error' => 'import_failed', 'message' => __('attendance_devices.import_failed'), 'errors' => $errors], 422);
        AuditLog::record('person_credential.imported', $request->user(), ['rows' => count($todo)]);
        return response()->json(['success' => true, 'message' => __('attendance_devices.imported', ['n' => count($todo)]), 'data' => ['imported' => count($todo)]]);
    }

    /** one card, one person: a value already bound to someone else is refused; the same person's old row is switched back on */
    private function bind(array $f, ?int $line = null): PersonCredential
    {
        $old = PersonCredential::where('kind', $f['kind'])->where('value', $f['value'])->lockForUpdate()->first();
        if ($old && ($old->person_type !== $f['person_type'] || $old->person_id !== (int) $f['person_id'])) {
            throw new BusinessException('this value belongs to someone else', 'credential_taken', 422, ['row' => $line]);
        }
        if ($old) { $old->forceFill(['is_active' => true])->save(); return $old; }
        return PersonCredential::create($f + ['is_active' => true]);
    }

    /** ADV.3: a student ID (students.student_id) or an employee ID -> the row id; 0 when there is none (then refused as not found) */
    public static function idFromCode(string $type, string $code): int
    {
        $code = trim($code);
        return (int) match ($type) {
            'student' => Student::where('student_id', $code)->value('id'),
            'teacher' => Teacher::where('employee_id', $code)->value('id'),
            default => StaffMember::where('employee_id', $code)->value('id'),
        };
    }

    private function checkPerson(Request $request, string $type, int $id, string $field): void
    {
        $ok = match ($type) {
            'student' => Student::whereKey($id)->exists(),
            'teacher' => Teacher::whereKey($id)->exists(),
            'staff' => StaffMember::whereKey($id)->exists(),
        };
        if ($ok && !$this->isAdmin($request)) {
            $ok = $type === 'student' && (!($t = $this->teacher($request)) || $this->analytics->teacherHasStudent($t, $id));
        }
        if (!$ok) throw ValidationException::withMessages([$field => [__('attendance_devices.person_not_allowed')]]);
    }

    private function rows($items): array
    {
        $names = [];
        foreach ($items->groupBy('person_type') as $type => $group) {
            $ids = $group->pluck('person_id')->unique()->all();
            $names[$type] = match ($type) {
                'student' => Student::with('user:id,name')->whereIn('id', $ids)->get()->mapWithKeys(fn ($s) => [$s->id => ['name' => $s->user?->name, 'code' => $s->student_id]]),
                'teacher' => Teacher::with('user:id,name')->whereIn('id', $ids)->get()->mapWithKeys(fn ($t) => [$t->id => ['name' => $t->user?->name, 'code' => $t->employee_id]]),
                default => StaffMember::whereIn('id', $ids)->get()->mapWithKeys(fn ($m) => [$m->id => ['name' => $m->name, 'code' => $m->employee_id]]),
            };
        }
        return $items->map(fn ($c) => ['id' => $c->id, 'person_type' => $c->person_type, 'person_id' => $c->person_id,
            'person_name' => $names[$c->person_type][$c->person_id]['name'] ?? null, 'person_code' => $names[$c->person_type][$c->person_id]['code'] ?? null,
            'kind' => $c->kind, 'value' => $c->value, 'is_active' => $c->is_active, 'created_at' => $c->created_at?->toIso8601String()])->values()->all();
    }

    private function ownStudentIds(Teacher $t): array
    {
        return \App\Models\Enrollment::where('status', 'active')->whereIn('batch_id', $this->analytics->teacherBatchIds($t) ?: [0])->pluck('student_id')->unique()->values()->all();
    }

    private function isAdmin(Request $request): bool
    {
        return $request->user()->role === 'admin';
    }

    private function teacher(Request $request): ?Teacher
    {
        return $request->user()->role === 'teacher' ? Teacher::where('user_id', $request->user()->id)->firstOrFail() : null;
    }
}
