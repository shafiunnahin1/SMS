<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Http\Resources\Mobile\MobileDeviceResource;
use App\Models\MobileDevice;
use App\Services\Mobile\MobileTokenService;
use Illuminate\Http\Request;

// D273 RM.1 (mobile-app.md sections 3, 16): a user sees and revokes their own phones; an admin does the same for anyone in the
// institution (tenant scope, D25). Tokens and push tokens are never returned (D38).
class DeviceController extends Controller
{
    public function __construct(private MobileTokenService $tokens) {}

    /** GET /devices[?user_id=] - own phones; an admin may name a user of the institution */
    public function index(Request $request)
    {
        $data = $request->validate(['user_id' => 'sometimes|integer']);
        $me = $request->user();
        $userId = (int) ($data['user_id'] ?? $me->id);
        if ($userId !== (int) $me->id && $me->role !== 'admin') {
            return response()->json(['success' => false, 'error' => 'forbidden', 'message' => __('errors.forbidden')], 403);
        }
        $rows = MobileDevice::phones()->where('user_id', $userId)->orderByDesc('last_seen_at')->orderByDesc('id')->get();
        return response()->json(['success' => true, 'data' => MobileDeviceResource::collection($rows)]);
    }

    /** POST /devices/{id}/revoke - the row stays with revoked_at; that phone's next request is 401 device_revoked */
    public function revoke(Request $request, int $id)
    {
        $me = $request->user();
        $device = MobileDevice::phones()->findOrFail($id);   // another institution's phone: 404 (tenant scope)
        if ((int) $device->user_id !== (int) $me->id && $me->role !== 'admin') {
            return response()->json(['success' => false, 'error' => 'forbidden', 'message' => __('errors.forbidden')], 403);
        }
        if (!$device->isRevoked()) $this->tokens->revoke($device, $me);
        return response()->json(['success' => true, 'data' => new MobileDeviceResource($device->fresh())]);
    }

    /** PUT /devices/current/push-token {push_token|null} - notifications.md P.1 */
    public function pushToken(Request $request)
    {
        $data = $request->validate(['push_token' => 'present|nullable|string|max:255']);
        $device = app('mobile.device');
        $device->forceFill(['push_token' => $data['push_token'], 'push_token_updated_at' => now()])->save();
        return response()->json(['success' => true, 'data' => new MobileDeviceResource($device->fresh())]);
    }
}
