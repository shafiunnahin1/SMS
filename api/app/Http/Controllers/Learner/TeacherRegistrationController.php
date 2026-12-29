<?php

namespace App\Http\Controllers\Learner;

use App\Http\Controllers\Controller;
use App\Http\Requests\Learner\TeacherSignupRequest;
use App\Services\Learner\TeacherRegistrationService;
use Illuminate\Http\Request;

// D390 (4) TCH.1: the central host's public teacher registration - register, verify the code, resend it
class TeacherRegistrationController extends Controller
{
    public function __construct(private TeacherRegistrationService $service) {}

    public function store(TeacherSignupRequest $request)
    {
        return response()->json(['success' => true, 'data' => $this->service->register($request->validated())], 201);
    }

    public function verify(Request $request, int $id)
    {
        $code = $request->validate(['code' => 'required|string|max:10'])['code'];
        return response()->json(['success' => true, 'data' => $this->service->verify($id, $code)]);
    }

    public function resend(int $id)
    {
        $this->service->resend($id);
        return response()->json(['success' => true, 'message' => __('messages.activation_resent')], 202);
    }
}
