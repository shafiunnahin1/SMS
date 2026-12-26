<?php

namespace App\Http\Controllers\Documents;

use App\Http\Controllers\Controller;
use App\Services\Documents\PromotionService;
use App\Support\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D210 PTC.1: POST /students/promote { student_ids[], to_batch_id, from_program_id?, fee_overrides? (D324 FEE.3) } (admin) - docs/API.md "বাল্ক প্রমোশন"
class PromotionController extends Controller
{
    public function promote(Request $request, PromotionService $promotions)
    {
        $t = Tenancy::current()->id;
        $d = $request->validate([
            'student_ids' => 'required|array|min:1|max:1000', 'student_ids.*' => 'integer|distinct',
            'to_batch_id' => ['required', 'integer', Rule::exists('batches', 'id')->where('institution_id', $t)],
            'from_program_id' => ['nullable', 'integer', Rule::exists('programs', 'id')->where('institution_id', $t)],
            // D324 FEE.3: a student's own monthly fee in the new section {student_id: amount}; left out = the class amount
            'fee_overrides' => 'nullable|array|max:1000', 'fee_overrides.*' => ['nullable', 'numeric', 'min:0', 'max:9999999', 'regex:/^\d+(\.\d{1,2})?$/'],
        ]);
        return response()->json(['success' => true, 'message' => __('messages.saved'),
            'data' => $promotions->promote($d['student_ids'], (int) $d['to_batch_id'], isset($d['from_program_id']) ? (int) $d['from_program_id'] : null, $d['fee_overrides'] ?? [])]);
    }
}
