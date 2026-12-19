<?php

namespace App\Http\Controllers\Devices;

use App\Http\Controllers\Controller;
use App\Services\Devices\AttendanceDeviceService;
use Illuminate\Http\Request;

// D249 ADV.1: POST /device/punches - a signed batch from a device (no login; `device.auth` checked the signature).
// Body {"punches":[{"c":"<card or device user-ID>","t":"<device local time>","d":"in|out"}]}, at most 500.
class DevicePunchIngestController extends Controller
{
    public function __construct(private AttendanceDeviceService $svc) {}

    public function store(Request $request)
    {
        $data = json_decode($request->getContent(), true);
        $punches = is_array($data) ? ($data['punches'] ?? null) : null;
        if (!is_array($punches) || !array_is_list($punches) || count($punches) === 0 || count($punches) > AttendanceDeviceService::MAX_PUNCHES) {
            return response()->json(['success' => false, 'error' => 'validation_failed', 'message' => __('errors.validation_failed'), 'errors' => ['punches' => [__('attendance_devices.punches_shape', ['max' => AttendanceDeviceService::MAX_PUNCHES])]]], 422);
        }
        return response()->json(['success' => true, 'results' => $this->svc->ingest($request->attributes->get('device'), $punches)]);
    }
}
