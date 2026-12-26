<?php

namespace App\Http\Controllers\Profile;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Services\Profile\OwnProfileService;
use Illuminate\Http\Request;

// D287 (3) / D292 PRF.1: GET/PUT /profile, POST /profile/contact, POST /profile/contact/verify (admin, teacher, institution_staff)
class OwnProfileController extends Controller
{
    private const EDITABLE = ['avatar', 'address', 'qualification', 'bio', 'public_fields'];

    public function __construct(private OwnProfileService $profiles) {}

    public function show(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->profiles->show($this->actor($request))]);
    }

    public function update(Request $request)
    {
        $user = $this->actor($request);
        // anything else (designation, salary, joining date, employee ID, phone, email, name ...) is refused, not ignored
        if (array_diff(array_keys($request->except('_method')), self::EDITABLE)) throw new BusinessException(__('errors.forbidden'), 'forbidden', 403);
        $data = $request->validate([
            'avatar' => 'sometimes|required|image|mimes:jpeg,png|max:' . \App\Support\ProfilePhoto::RULE_MAX,
            'address' => 'sometimes|nullable|string|max:500',
            'qualification' => 'sometimes|nullable|string|max:1000',
            'bio' => 'sometimes|nullable|string|max:2000',
            'public_fields' => 'sometimes|array',
            'public_fields.*' => 'string|in:' . implode(',', OwnProfileService::PUBLIC_FIELDS),
        ]);
        if ($request->has('public_fields') && $request->input('public_fields') === null) $data['public_fields'] = [];
        unset($data['avatar']);
        return response()->json(['success' => true, 'data' => $this->profiles->update($user, $data, $request->file('avatar'))]);
    }

    public function requestContact(Request $request)
    {
        $user = $this->actor($request);
        $v = $request->validate(['kind' => 'required|in:phone,email', 'value' => 'required|string|max:100']);
        if ($v['kind'] === 'email') $request->validate(['value' => 'email:rfc']);
        return response()->json(['success' => true, 'data' => $this->profiles->requestContact($user, $v['kind'], $v['value'])]);
    }

    public function confirmContact(Request $request)
    {
        $user = $this->actor($request);
        $v = $request->validate(['otp' => 'required|string|max:12']);
        return response()->json(['success' => true, 'data' => $this->profiles->confirmContact($user, $v['otp'])]);
    }

    private function actor(Request $request)
    {
        $user = $request->user();
        // a Super Admin looking in as someone (impersonation) never edits that person's profile
        if (!in_array($user->role, OwnProfileService::ROLES, true) || in_array('impersonated', $user->currentAccessToken()?->abilities ?? [], true)) {
            throw new BusinessException(__('errors.forbidden'), 'forbidden', 403);
        }
        return $user;
    }
}
