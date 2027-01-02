<?php

namespace App\Http\Requests\Hr;

use Illuminate\Foundation\Http\FormRequest;

// D400 (1): only the shape is checked here; an amount or a date that is wrong belongs to its own row (SalarySetupService)
class SalarySetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        app(\App\Services\Hr\SalaryAccess::class)->actor($this->user());

        return true;
    }

    public function rules(): array
    {
        if ($this->route()->getActionMethod() === 'payMethods') {
            $text = fn (int $max) => 'sometimes|nullable|string|max:'.$max;

            return ['rows' => 'required|array|list|min:1|max:300', 'rows.*' => 'array:payee_type,payee_id,method,account_name,account_number,bank_name,branch_name,routing_number',
                'rows.*.payee_type' => 'required|in:teacher,staff', 'rows.*.payee_id' => 'required|integer|min:1', 'rows.*.method' => 'required|in:cash,bank,bkash,nagad,rocket,cheque',
                'rows.*.account_name' => $text(120), 'rows.*.account_number' => $text(64), 'rows.*.bank_name' => $text(100), 'rows.*.branch_name' => $text(100), 'rows.*.routing_number' => $text(20)];
        }
        if ($this->route()->getActionMethod() !== 'store') return ['ids' => 'required|array|list|min:1|max:300', 'ids.*' => 'required|integer|min:1|distinct'];

        return ['rows' => 'required|array|list|min:1|max:300', 'rows.*' => 'array:payee_type,payee_id,basic,lines,effective_from',
            'rows.*.payee_type' => 'required|in:teacher,staff', 'rows.*.payee_id' => 'required|integer|min:1', 'rows.*.basic' => 'present',
            'rows.*.lines' => 'sometimes|array|list|max:50', 'rows.*.lines.*' => 'array:component_id,mode,value', 'rows.*.effective_from' => 'present'];
    }
}
