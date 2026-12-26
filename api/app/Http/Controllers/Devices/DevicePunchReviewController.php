<?php

namespace App\Http\Controllers\Devices;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\{AttendanceDevice, AuditLog, DevicePunch, PersonCredential, StaffMember, Student, Teacher};
use App\Services\Devices\{AttendanceDeviceService, DevicePunchProcessor};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// D249 ADV.2 (attendance-devices.md section 5): the admin's punch list. An unknown card is never put on anyone by guess: the admin
// says who it is (`assign` binds the card and reprocesses that card's unmatched punches); `reprocess` retries every unmatched punch
// (e.g. after cards were imported). `matched` = the person is known but the time needs a human (no / several periods, > 60 min late).
class DevicePunchReviewController extends Controller
{
    public function __construct(private DevicePunchProcessor $processor) {}

    /** GET /device-punches?status=unmatched|matched|processed|duplicate|pending&date=YYYY-MM-DD */
    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(['pending', 'matched', 'unmatched', 'duplicate', 'processed', 'ignored'])], 'date' => 'nullable|date_format:Y-m-d']);
        $q = DevicePunch::with('device:id,name')->orderByDesc('punched_at')->orderByDesc('id')->limit(500);
        if (!empty($f['status'])) $q->where('status', $f['status']);
        if (!empty($f['date'])) {
            $from = \Carbon\CarbonImmutable::parse($f['date'], 'Asia/Dhaka')->utc();
            $q->where('punched_at', '>=', $from->format('Y-m-d H:i:s'))->where('punched_at', '<', $from->addDay()->format('Y-m-d H:i:s'));
        }
        $rows = $q->get();
        $names = $this->names($rows);
        $silent = AttendanceDevice::where('status', 'active')->get()->filter(fn ($d) => !$d->last_seen_at || $d->last_seen_at->lt(now()->subMinutes(15)))->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'last_seen_at' => $d->last_seen_at?->toIso8601String()])->values();
        return response()->json(['success' => true, 'data' => $rows->map(fn ($p) => [
            'id' => $p->id, 'device' => $p->device?->name, 'credential' => $p->credential_value,
            'punched_at' => \Carbon\CarbonImmutable::parse($p->getRawOriginal('punched_at'), 'UTC')->setTimezone('Asia/Dhaka')->format('Y-m-d H:i:s'),
            'direction' => $p->direction, 'status' => $p->status, 'person_type' => $p->person_type, 'person_id' => $p->person_id,
            'person_name' => $p->person_type ? ($names[$p->person_type][$p->person_id] ?? null) : null])->values(),
            'meta' => ['silent_devices' => $silent, 'unmatched' => DevicePunch::where('status', 'unmatched')->count()]]);
    }

    /** POST /device-punches/{id}/assign { person_type, person_id, kind? } */
    public function assign(Request $request, int $id)
    {
        $p = DevicePunch::findOrFail($id);
        $f = $request->validate(['person_type' => ['required', Rule::in(PersonCredential::TYPES)], 'person_id' => 'required_without:person_code|nullable|integer', 'person_code' => 'required_without:person_id|nullable|string|max:50', 'kind' => ['nullable', Rule::in(PersonCredential::KINDS)]]);
        $f['person_id'] = $f['person_id'] ?? PersonCredentialController::idFromCode($f['person_type'], $f['person_code']);
        if ($p->status !== 'unmatched') throw new BusinessException('only an unmatched punch is assigned', 'punch_not_unmatched', 422);
        $model = ['student' => Student::class, 'teacher' => Teacher::class, 'staff' => StaffMember::class][$f['person_type']];
        if (!$model::whereKey($f['person_id'])->exists()) throw ValidationException::withMessages(['person_id' => [__('attendance_devices.person_not_allowed')]]);
        $c = DB::transaction(function () use ($p, $f) {
            $old = PersonCredential::where('value', $p->credential_value)->lockForUpdate()->first();
            if ($old && ($old->person_type !== $f['person_type'] || $old->person_id !== (int) $f['person_id'])) throw new BusinessException('this value belongs to someone else', 'credential_taken', 422);
            if ($old) { $old->forceFill(['is_active' => true])->save(); return $old; }
            return PersonCredential::create(['person_type' => $f['person_type'], 'person_id' => (int) $f['person_id'], 'kind' => $f['kind'] ?? 'rfid', 'value' => $p->credential_value, 'is_active' => true]);
        });
        AuditLog::record('device_punch.assigned', $p, ['person_type' => $c->person_type, 'person_id' => $c->person_id, 'credential' => AttendanceDeviceService::mask($c->value)]);
        $done = $this->rerun(DevicePunch::where('status', 'unmatched')->where('credential_value', $p->credential_value));
        return response()->json(['success' => true, 'message' => __('attendance_devices.assigned', ['n' => $done]), 'data' => ['reprocessed' => $done, 'status' => $p->fresh()->status]]);
    }

    /** POST /device-punches/reprocess - every unmatched punch again (after cards were added) */
    public function reprocess()
    {
        $done = $this->rerun(DevicePunch::where('status', 'unmatched'));
        $left = DevicePunch::where('status', 'unmatched')->count();
        return response()->json(['success' => true, 'message' => __('attendance_devices.reprocessed', ['n' => $done - $left]), 'data' => ['reprocessed' => $done, 'unmatched' => $left]]);
    }

    private function rerun($query): int
    {
        $n = 0;
        $query->orderBy('punched_at')->orderBy('id')->limit(2000)->get()->each(function ($p) use (&$n) { $this->processor->process($p); $n++; });
        return $n;
    }

    private function names($rows): array
    {
        $out = [];
        foreach ($rows->whereNotNull('person_type')->groupBy('person_type') as $type => $g) {
            $ids = $g->pluck('person_id')->unique()->all();
            $out[$type] = match ($type) {
                'student' => Student::with('user:id,name')->whereIn('id', $ids)->get()->mapWithKeys(fn ($s) => [$s->id => $s->user?->name]),
                'teacher' => Teacher::with('user:id,name')->whereIn('id', $ids)->get()->mapWithKeys(fn ($t) => [$t->id => $t->user?->name]),
                default => StaffMember::whereIn('id', $ids)->pluck('name', 'id'),
            };
        }
        return $out;
    }
}
