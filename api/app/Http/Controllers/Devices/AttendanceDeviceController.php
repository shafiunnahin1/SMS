<?php

namespace App\Http\Controllers\Devices;

use App\Http\Controllers\Controller;
use App\Models\{AttendanceDevice, AuditLog};
use App\Services\Devices\AttendanceDeviceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D249 ADV.1 (attendance-devices.md section 2): the admin registers devices. The secret is shown ONCE (create, rotate) and never
// returned again; rotating it makes the old signature fail at once. Disabling a device refuses its punches (401). Audited.
class AttendanceDeviceController extends Controller
{
    public const KINDS = ['generic', 'rfid', 'fingerprint', 'face', 'qr'];

    public function __construct(private AttendanceDeviceService $svc) {}

    public function index()
    {
        return response()->json(['success' => true, 'data' => AttendanceDevice::orderBy('name')->get()->map(fn ($d) => self::row($d))->values()]);
    }

    public function store(Request $request)
    {
        $f = $this->validated($request, true);
        [$key, $secret] = $this->svc->newKeys();
        $d = AttendanceDevice::create($f + ['key_id' => $key, 'secret' => $secret, 'status' => 'active']);
        AuditLog::record('attendance_device.created', $d, ['name' => $d->name, 'kind' => $d->kind]);
        return response()->json(['success' => true, 'message' => __('attendance_devices.created'), 'data' => self::row($d->fresh()) + $this->connect($d, $secret)], 201);
    }

    public function update(Request $request, int $id)
    {
        $d = AttendanceDevice::findOrFail($id);
        $f = $this->validated($request, false);
        $d->update($f);
        AuditLog::record('attendance_device.updated', $d, ['fields' => array_keys($f)]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::row($d->fresh())]);
    }

    /** POST /attendance-devices/{id}/rotate-secret - a new secret, shown once; also re-enables a disabled device */
    public function rotate(int $id)
    {
        $d = AttendanceDevice::findOrFail($id);
        $secret = $this->svc->newKeys()[1];
        $d->forceFill(['secret' => $secret, 'status' => 'active'])->save();
        AuditLog::record('attendance_device.secret_rotated', $d);
        return response()->json(['success' => true, 'message' => __('attendance_devices.rotated'), 'data' => self::row($d->fresh()) + $this->connect($d, $secret)]);
    }

    public function disable(int $id)
    {
        $d = AttendanceDevice::findOrFail($id);
        $d->forceFill(['status' => 'disabled'])->save();
        AuditLog::record('attendance_device.disabled', $d);
        return response()->json(['success' => true, 'message' => __('attendance_devices.disabled'), 'data' => self::row($d->fresh())]);
    }

    private function validated(Request $request, bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';
        $f = $request->validate([
            'name' => [$req, 'string', 'max:100'],
            'kind' => ['sometimes', 'nullable', Rule::in(self::KINDS)],
            'location' => ['sometimes', 'nullable', 'string', 'max:100'],
            'utc_offset_minutes' => ['sometimes', 'nullable', 'integer', 'between:-720,840'],
        ]);
        foreach (['kind', 'utc_offset_minutes'] as $k) if (array_key_exists($k, $f) && $f[$k] === null) unset($f[$k]);   // an empty value keeps the default
        return $f + ($create ? ['kind' => 'generic', 'utc_offset_minutes' => 360] : []);
    }

    /** what the device needs, shown once: key, secret, URL and how to sign */
    private function connect(AttendanceDevice $d, string $secret): array
    {
        return ['secret' => $secret, 'endpoint' => url('/api/v1/device/punches'),
            'signing' => 'X-Signature = hex(HMAC_SHA256(secret, "<X-Timestamp>.<raw body>"))'];
    }

    public static function row(AttendanceDevice $d): array
    {
        return ['id' => $d->id, 'name' => $d->name, 'kind' => $d->kind, 'location' => $d->location, 'key_id' => $d->key_id,
            'utc_offset_minutes' => $d->utc_offset_minutes, 'status' => $d->status, 'last_seen_at' => $d->last_seen_at?->toIso8601String(), 'created_at' => $d->created_at?->toIso8601String()];
    }
}
