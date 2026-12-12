<?php

namespace App\Http\Controllers\OnlineQuiz;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, PlatformSetting};
use App\Services\OnlineQuiz\OnlineExamService;
use App\Support\Money;
use Illuminate\Http\Request;

// D247 OQZ.1: the Super Admin sets the one-off fee for publishing an online exam with the camera (photo / video); 0 = free
class SuperOnlineQuizFeeController extends Controller
{
    /** GET /super/online-quiz-fees */
    public function show()
    {
        return response()->json(['success' => true, 'data' => self::fees()]);
    }

    /** PUT /super/online-quiz-fees {photo, video} */
    public function update(Request $request)
    {
        $f = $request->validate(['photo' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'], 'video' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/']]);
        foreach (OnlineExamService::FEE_KEYS as $mode => $key) PlatformSetting::write($key, Money::format(Money::toPaisa($f[$mode])), $request->user()->id);
        AuditLog::record('online_quiz.fees_set', $request->user(), self::fees());
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => self::fees()]);
    }

    public static function fees(): array
    {
        return array_map(fn ($key) => Money::format(Money::toPaisa((string) (PlatformSetting::read($key, '0') ?? '0'))), OnlineExamService::FEE_KEYS);
    }
}
