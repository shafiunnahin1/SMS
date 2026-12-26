<?php

namespace App\Http\Requests\Fees;

use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// POST /fees/collect { student_id, lines:[{key, paid_amount?}], payment_method } (docs/API.md "Fee collection").
// The amounts are checked against the server's own dues in FeeService::collect - the client never sets what is owed.
class CollectFeeRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'student_id'          => ['required', 'integer', Rule::exists('students', 'id')->where('institution_id', Tenancy::current()->id)->whereNull('deleted_at')],
            // D324 FEE.2: either per-line dues (`lines`, as before) or ticked dues with ONE paid and ONE discount amount (`keys`)
            'lines'               => 'required_without:keys|prohibits:keys|array|min:1|max:50',
            'keys'                => 'required_without:lines|array|min:1|max:60',
            'keys.*'              => ['required', 'string', 'distinct', 'max:60'],
            'paid'                => 'required_with:keys|numeric|min:0|max:9999999|regex:/^\d+(\.\d{1,2})?$/',
            'discount'            => 'nullable|numeric|min:0|max:9999999|regex:/^\d+(\.\d{1,2})?$/',
            'lines.*.key'         => ['required', 'string', 'distinct', 'regex:/^(?:y?\d+|new):\d+:(?:\d{4}-\d{2}|\d{4}|once)$/'],
            'lines.*.paid_amount' => 'nullable|numeric|min:0.01|max:9999999',
            'lines.*.discount'    => 'nullable|numeric|min:0|max:999999',   // D275 ADF.3: the principal (admin) only (FeeController::collect)
            'paid_on'             => 'nullable|date_format:Y-m-d',   // D325 RCT.4: the payment date (FeeService::paidAt checks future / closed days)
            'next_due_date'       => 'nullable|date_format:Y-m-d',   // D325 RCT.4: only with a balance, after the payment date
            'corrects'            => 'nullable|string|max:50',   // D325 RCT.3: the cancelled receipt this new one corrects
            // D347 YE.1: admission into the next academic year on this receipt ("new:" keys are that class's admission lines)
            'next_year'           => 'nullable|array|prohibits:corrects',
            'next_year.program_id' => ['required_with:next_year', 'integer', Rule::exists('programs', 'id')->where('institution_id', Tenancy::current()->id)],
            'next_year.group_id'  => ['nullable', 'integer', Rule::exists('academic_groups', 'id')->where('institution_id', Tenancy::current()->id)],
            'payment_method'      => 'required|in:cash,bkash,nagad,card,bank_transfer,cheque',   // fees-advanced.md list; online gateways use their own flow
        ];
    }
}
