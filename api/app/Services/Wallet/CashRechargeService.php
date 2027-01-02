<?php

namespace App\Services\Wallet;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, Expense, Institution, LearnerProfile, QbClassLevel, SmsCreditTransaction, Student, User, UserWallet, UserWalletTransaction};
use App\Notifications\GeneralNotification;
use App\Services\{CashBookService, ExpenseService, SmsService};
use App\Support\{Digits, Money, Tenancy};
use Illuminate\Support\Facades\DB;

// D390 (1) GIFT.1: the Super Admin takes cash by hand and credits a wallet at once. One press is one credit: the page makes a key for
// each recharge and the ledger row carries it (`cash:{key}`). A mistake is put right by one reverse row (`cash-back:{row id}`), never
// more than the wallet still holds. Only the institution's own wallet is written as its expense, method cash (as D380), and reversed with it.
class CashRechargeService
{
    public const LIMIT = 30;                       // people or institutions one search shows
    private const MODEL = 'CashRecharge';          // audit rows of this work; model_id = the ledger row
    private const SELF = ['learners', 'teachers'];   // the platform's institutions of self-registered people (D165, D390 TCH.1): no wallet of their own
    private const PHONES = ['phone', 'guardian_phone', 'father_phone', 'mother_phone'];

    /** every match on the platform: an institution's student by ID, name or mobile; a self-registered student or teacher by mobile; an institution by name */
    /** D401: the section as the student's own institution names it */
    private static function place(Student $s): ?string
    {
        $section = $s->batch && $s->institution ? Tenancy::as($s->institution, fn () => \App\Support\SectionName::applies() ? \App\Support\SectionName::title($s->batch) : null) : null;
        return $section ?? (collect([$s->program?->name, $s->batch?->name])->filter()->unique()->implode(' · ') ?: null);
    }

    public function find(string $q): array
    {
        $q = trim(Digits::english($q));
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $phone = User::normalisePhone($q);
        $phones = preg_match('/^01\d{9}$/', $phone) ? [$phone, "88{$phone}", "+88{$phone}"] : [];
        return Tenancy::withoutTenancy(function () use ($q, $like, $phones) {   // the search spans every institution (D390 (1))
            $students = Student::with(['user:id,name,phone,is_active', 'institution:id,name,institution_type', 'program:id,name', 'batch:id,name'])->whereNull('anonymized_at')
                ->where(function ($w) use ($q, $like, $phones) {
                    $w->where('student_id', $q)->orWhere('name_en', 'like', $like)->orWhereHas('user', fn ($u) => $u->where(fn ($x) => $x->where('name', 'like', $like)->when($phones, fn ($y) => $y->orWhereIn('phone', $phones))));
                    if (!$phones) return;
                    foreach (self::PHONES as $c) $w->orWhereIn($c, $phones);
                    $w->orWhereHas('parents', fn ($p) => $p->whereIn('users.phone', $phones));
                })->orderByRaw('student_id = ? desc', [$q])->orderBy('id')->limit(self::LIMIT + 1)->get();
            $learners = !$phones ? collect() : User::with('institution:id,name')->whereHas('institution', fn ($i) => $i->whereIn('institution_type', self::SELF))
                ->whereIn('role', ['student', 'teacher'])->where('is_active', true)->whereIn('phone', $phones)->get();
            $institutions = Institution::whereNotIn('institution_type', self::SELF)->where('name', 'like', $like)->orderBy('name')->limit(self::LIMIT + 1)->get(['id', 'name', 'slug', 'status', 'sms_balance']);
            $balances = UserWallet::whereIn('user_id', $students->pluck('user_id')->concat($learners->pluck('id'))->filter())->pluck('balance', 'user_id');
            $levels = LearnerProfile::whereIn('user_id', $learners->pluck('id'))->pluck('qb_class_level_id', 'user_id');
            $levelNames = QbClassLevel::whereIn('id', $levels->filter())->get(['id', 'name_bn'])->pluck('name_bn', 'id');
            $rows = $institutions->map(fn ($i) => ['wallet' => 'institution', 'id' => $i->id, 'name' => $i->name, 'host' => $i->slug, 'status' => $i->status, 'balance' => (string) $i->sms_balance, 'open' => true])
                ->concat($students->map(fn ($s) => ['wallet' => 'student', 'id' => $s->user_id, 'name' => $s->user?->name ?? $s->name_en, 'student_id' => $s->student_id, 'institution' => $s->institution?->name,
                    'class' => self::place($s), 'balance' => (string) ($balances[$s->user_id] ?? '0.00'), 'open' => (bool) $s->user?->is_active]))
                ->concat($learners->map(fn ($u) => ['wallet' => 'student', 'id' => $u->id, 'name' => $u->name, 'learner' => true, 'teacher' => $u->role === 'teacher', 'phone' => $u->phone,
                    'class' => $levelNames[$levels[$u->id] ?? 0] ?? null, 'balance' => (string) ($balances[$u->id] ?? '0.00'), 'open' => true]));
            return ['rows' => $rows->take(self::LIMIT)->values()->all(), 'more' => $rows->count() > self::LIMIT];
        });
    }

    /** the cash is added once for one key; the same press again gives the same answer, another amount or wallet under it is refused */
    public function credit(User $by, string $key, string $wallet, int $id, string $amount, ?string $note): array
    {
        $paisa = Money::toPaisa($amount);
        app(WalletRechargeService::class)->checkRange($paisa);
        $reference = "cash:{$key}";
        return $this->in($wallet, $id, function (Institution $i, ?User $owner) use ($by, $wallet, $id, $paisa, $reference, $note) {
            if ($old = $this->written($wallet, $id, $reference)) {
                if (Money::toPaisa((string) $old->amount) !== $paisa) throw new BusinessException('this recharge is already written', 'cash_already_written', 409, ['amount' => (string) $old->amount]);
                return ['id' => $old->id, 'amount' => (string) $old->amount, 'balance' => (string) $old->balance_after];
            }
            $row = $this->write($i, $owner, $owner ? 'recharge' : 'purchase', $paisa, $reference, $by);
            if (!$owner) app(ExpenseService::class)->recordWalletCash($paisa, $reference, $by->id);
            AuditLog::create(['action' => 'wallet.cash_recharged'] + $this->audit($i, $by, $row->id, ['wallet' => $wallet, 'note' => $note]));
            $this->tell($i, $owner, 'wallet.cash', ['amount' => Money::format($paisa), 'balance' => (string) $row->balance_after]);
            return ['id' => $row->id, 'amount' => (string) $row->amount, 'balance' => (string) $row->balance_after];
        });
    }

    /** one reverse row for a cash recharge: at most what was given, never more than the wallet holds now */
    public function reverse(User $by, string $wallet, int $rowId, string $amount, string $reason): array
    {
        $first = Tenancy::withoutTenancy(fn () => $this->ledger($wallet)->whereKey($rowId)->where('reference', 'like', 'cash:%')->first()) ?? abort(404);   // which wallet the row belongs to
        return $this->in($wallet, $wallet === 'student' ? $first->user_id : $first->institution_id, function (Institution $i, ?User $owner) use ($by, $wallet, $first, $amount, $reason) {
            $reference = "cash-back:{$first->id}";
            if ($this->written($wallet, $owner?->id ?? $i->id, $reference)) throw new BusinessException('already reversed', 'cash_reversed', 409);
            $paisa = Money::toPaisa($amount);
            if ($paisa < 1 || $paisa > Money::toPaisa((string) $first->amount)) throw new BusinessException('at most the amount given', 'cash_reverse_range', 422, ['max' => (string) $first->amount]);
            $held = Money::toPaisa($owner ? (string) app(StudentWalletService::class)->wallet($owner)->balance : (string) $i->sms_balance);
            if ($paisa > $held) throw new BusinessException('the wallet holds less', 'cash_reverse_balance', 422, ['balance' => Money::format($held)]);
            $row = $this->write($i, $owner, 'adjustment', -$paisa, $reference, $by);
            if (!$owner) app(ExpenseService::class)->recordWalletCash(-$paisa, $reference, $by->id, Expense::where('source', 'wallet')->where('note', $first->reference)->firstOrFail());
            AuditLog::create(['action' => 'wallet.cash_reversed'] + $this->audit($i, $by, $first->id, ['wallet' => $wallet, 'note' => $reason]));
            $this->tell($i, $owner, 'wallet.cash_back', ['amount' => Money::format($paisa), 'balance' => (string) $row->balance_after, 'reason' => $reason]);
            return ['id' => $row->id, 'amount' => (string) $row->amount, 'balance' => (string) $row->balance_after];
        });
    }

    /** the last 50 cash recharges of the platform, newest first, with what was taken back of each */
    public function recent(): array
    {
        return Tenancy::withoutTenancy(function () {   // the Super Admin's own list over every institution
            $audits = AuditLog::with('user:id,name')->where('model', self::MODEL)->where('action', 'wallet.cash_recharged')->orderByDesc('id')->limit(50)->get();
            $ids = fn (string $w) => $audits->filter(fn ($a) => ($a->new_data['wallet'] ?? '') === $w)->pluck('model_id');
            $rows = ['student' => UserWalletTransaction::whereIn('id', $ids('student'))->get()->keyBy('id'), 'institution' => SmsCreditTransaction::with('institution:id,name,sms_balance')->whereIn('id', $ids('institution'))->get()->keyBy('id')];
            $people = User::with('institution:id,name,institution_type')->whereIn('id', $rows['student']->pluck('user_id'))->get()->keyBy('id');
            $codes = Student::withTrashed()->whereIn('user_id', $people->keys())->pluck('student_id', 'user_id');
            $balances = UserWallet::whereIn('user_id', $people->keys())->pluck('balance', 'user_id');
            $refs = fn ($set) => $set->keys()->map(fn ($id) => "cash-back:{$id}");
            $back = ['student' => UserWalletTransaction::whereIn('user_id', $people->keys())->whereIn('reference', $refs($rows['student']))->pluck('amount', 'reference'),
                'institution' => SmsCreditTransaction::whereIn('institution_id', $rows['institution']->pluck('institution_id'))->whereIn('reference', $refs($rows['institution']))->pluck('amount', 'reference')];
            return $audits->map(function ($a) use ($rows, $people, $codes, $balances, $back) {
                $w = $a->new_data['wallet'] ?? '';
                if (!$r = $rows[$w][$a->model_id] ?? null) return null;
                $u = $w === 'student' ? $people->get($r->user_id) : null;
                $taken = $back[$w]["cash-back:{$r->id}"] ?? null;
                return ['wallet' => $w, 'id' => $r->id, 'name' => $u ? $u->name : $r->institution?->name, 'student_id' => $u ? ($codes[$u->id] ?? null) : null,
                    'institution' => $u && !in_array($u->institution?->institution_type, self::SELF, true) ? $u->institution?->name : null, 'learner' => in_array($u?->institution?->institution_type, self::SELF, true), 'teacher' => $u?->role === 'teacher',
                    'amount' => (string) $r->amount, 'balance' => (string) ($u ? ($balances[$u->id] ?? '0.00') : $r->institution?->sms_balance), 'reversed' => $taken === null ? null : ltrim((string) $taken, '-'),
                    'note' => $a->new_data['note'] ?? null, 'by' => $a->user?->name, 'created_at' => $r->created_at?->toIso8601String()];
            })->filter()->values()->all();
        });
    }

    private function ledger(string $wallet) { return $wallet === 'student' ? UserWalletTransaction::query() : SmsCreditTransaction::query(); }

    private function written(string $wallet, int $id, string $reference)
    {
        return $this->ledger($wallet)->when($wallet === 'student', fn ($q) => $q->where('user_id', $id))->where('reference', $reference)->first();
    }

    /** inside the wallet's own institution, its row (and a student's wallet row) locked, so two presses wait for each other */
    private function in(string $wallet, int $id, \Closure $work): array
    {
        $owner = $wallet === 'student' ? (User::whereKey($id)->where(fn ($q) => $q->where('role', 'student')->orWhere(fn ($t) => $t->where('role', 'teacher')->whereHas('institution', fn ($i) => $i->where('institution_type', 'teachers'))))->whereNotNull('institution_id')->first() ?? abort(404)) : null;
        $institution = Institution::when(!$owner, fn ($q) => $q->whereNotIn('institution_type', self::SELF))->findOrFail($owner?->institution_id ?? $id);
        return Tenancy::as($institution, fn () => DB::transaction(function () use ($institution, $owner, $work) {
            if ($owner) {
                app(StudentWalletService::class)->wallet($owner);
                UserWallet::where('user_id', $owner->id)->lockForUpdate()->firstOrFail();
                return $work($institution, $owner);
            }
            return $work(Institution::whereKey($institution->id)->lockForUpdate()->firstOrFail(), null);
        }));
    }

    private function write(Institution $i, ?User $owner, string $type, int $paisa, string $reference, User $by)
    {
        if ($owner) return app(StudentWalletService::class)->move($owner, $type, $paisa, $reference, $by->id);
        $balance = Money::format(Money::toPaisa((string) $i->sms_balance) + $paisa);
        $i->forceFill(['sms_balance' => $balance])->save();
        return SmsCreditTransaction::create(['type' => $type, 'amount' => Money::format($paisa), 'balance_after' => $balance, 'reference' => $reference, 'created_by' => $by->id]);
    }

    private function audit(Institution $i, User $by, int $rowId, array $data): array
    {
        return ['institution_id' => $i->id, 'user_id' => $by->id, 'model' => self::MODEL, 'model_id' => $rowId, 'new_data' => $data, 'ip_address' => request()->ip()];
    }

    /** the student, or the active admins of the institution, in their own language */
    private function tell(Institution $i, ?User $owner, string $text, array $vars): void
    {
        foreach ($owner ? [$owner] : User::inTenant()->where('role', 'admin')->where('is_active', true)->get() as $u) {
            $loc = app(SmsService::class)->localeFor($u, $i);
            $u->notify(new GeneralNotification(__("{$text}_title", [], $loc), __("{$text}_body", $vars, $loc), 'wallet_recharge'));
        }
    }
}
