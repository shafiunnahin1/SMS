<?php

namespace App\Http\Requests\CashBook;

use Illuminate\Foundation\Http\FormRequest;

// D356 CASH.1: GET /cashbook/ledger - a date range (at most one year, never in the future) and optional income / expense heads
class CashBookLedgerRequest extends FormRequest
{
    public function authorize(): bool { return true; }
    protected function prepareForValidation(): void
    {
        $today = now()->toDateString();
        $this->merge(['from' => $this->input('from', $today), 'to' => $this->input('to', $this->input('from', $today))]);
    }
    public function rules(): array
    {
        return ['from' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:today', function ($attribute, $value, $fail) {
                if (strtotime((string) $this->input('from') . ' +1 year') < strtotime((string) $value)) $fail(__('errors.cashbook_range'));
            }],
            'heads' => ['sometimes', 'array', 'max:200'], 'heads.*' => ['string', 'max:110']];
    }
}
