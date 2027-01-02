<?php

namespace App\Http\Middleware;

use App\Models\AttendanceDevice;
use App\Services\Devices\AttendanceDeviceService;
use Closure;
use Illuminate\Http\Request;

// D249 ADV.1 `device.auth` (attendance-devices.md section 3): runs after `tenant`. X-Device-Key must name an ACTIVE device of THIS
// institution, X-Timestamp within 300 s, X-Signature = hex HMAC-SHA256(secret, "<timestamp>.<raw body>") compared in constant time.
// Every failure is the same 401: another institution's key does not reveal that it exists.
class DeviceAuth
{
    public function __construct(private AttendanceDeviceService $svc) {}

    public function handle(Request $request, Closure $next)
    {
        $body = $request->getContent();
        if (strlen($body) > AttendanceDeviceService::MAX_BYTES) {
            return response()->json(['success' => false, 'error' => 'payload_too_large', 'message' => __('errors.payload_too_large')], 413);
        }
        $key = (string) $request->header('X-Device-Key', '');
        $device = $key === '' ? null : AttendanceDevice::where('key_id', $key)->where('status', 'active')->first();
        if (!$device || !$this->svc->verify($device, $request->header('X-Timestamp'), $request->header('X-Signature'), $body)) {
            return response()->json(['success' => false, 'error' => 'unauthenticated', 'message' => __('errors.unauthenticated')], 401);
        }
        $request->attributes->set('device', $device);
        return $next($request);
    }
}
