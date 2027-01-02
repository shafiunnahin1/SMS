<?php

namespace App\Http\Requests\CashBook;

use Illuminate\Foundation\Http\FormRequest;

// D357 CASHC.1: GET /cashbook/periods (optional date to preview), POST /cashbook/periods (close), POST /cashbook/periods/{id}/reopen
class CashBookPeriodRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    protected function prepareForValidation(): void
    {
        // another institution's (or a missing) period is 404 before any field check
        if ($this->route('id') !== null) \App\Models\CashBookPeriod::where('kind', 'close')->findOrFail((int) $this->route('id'));
    }
    public function rules(): array
    {
        if ($this->route('id') !== null) return ['reason' => ['required', 'string', 'min:3', 'max:255']];
        if ($this->isMethod('get')) return ['date' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today']];
        return ['date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'source' => ['nullable', 'in:bank,other'],
            'account_code' => ['nullable', 'string', 'max:20'], 'account_name' => ['nullable', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:255']];
    }
}
