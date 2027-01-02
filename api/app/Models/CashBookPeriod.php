<?php

namespace App\Models;

use App\Exceptions\BusinessException;
use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

/** D357 CASHC.1: a cash book period close or its undo; append-only (D32) */
class CashBookPeriod extends Model
{
    use BelongsToInstitution;

    public const UPDATED_AT = null;
    protected $fillable = ['institution_id', 'kind', 'reverses_id', 'period_start', 'closed_on', 'income_total', 'expense_total', 'settlement',
        'direction', 'source', 'account_code', 'account_name', 'voucher_id', 'note', 'created_by'];
    protected $casts = ['period_start' => 'date', 'closed_on' => 'date', 'income_total' => 'decimal:2', 'expense_total' => 'decimal:2',
        'settlement' => 'decimal:2', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(function (self $p) {
            // the only change ever made: linking the automatic voucher once it is posted
            if (array_keys($p->getDirty()) === ['voucher_id'] && $p->getOriginal('voucher_id') === null) return;
            throw new BusinessException(__('errors.cashbook_immutable'), 'cashbook_immutable', 409);
        });
        static::deleting(fn () => throw new BusinessException(__('errors.cashbook_immutable'), 'cashbook_immutable', 409));
    }

    /** close rows that no reopen row undoes */
    public static function active()
    {
        return static::query()->where('kind', 'close')->whereNotIn('id', static::query()->where('kind', 'reopen')->select('reverses_id'));
    }
}
