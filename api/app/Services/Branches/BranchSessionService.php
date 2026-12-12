<?php

namespace App\Services\Branches;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, Institution, User};
use App\Services\ModuleGate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

// D250 MB.2 (4): the head office admin enters an active branch and works there as that branch's admin.
// - The head office host gives a one-time entry code (60 s, single use); the branch host exchanges it for a token named
//   `branch` with the single ability `branch:{id}` that lives at most TOKEN_MINUTES and works on that branch's host only.
// - While it is used, `tenant.user` treats the person as an admin of the branch in memory only (User::$headOfficeId); the
//   person is never added to the branch's users and their own user row is never written from the branch.
// - Entry, every write and exit are in the branch's audit log, marked with the head office and the person.
class BranchSessionService
{
    public const TOKEN_NAME = 'branch';
    public const TOKEN_MINUTES = 120;
    public const CODE_SECONDS = 60;

    /** may this head office user act in this branch right now? */
    public function allowed(User $u, Institution $branch): bool
    {
        if ($u->role !== 'admin' || !$u->is_active || $u->institution_id === null) return false;
        if ((int) $branch->parent_institution_id !== (int) $u->institution_id || $branch->status !== 'active') return false;
        $head = Institution::find($u->institution_id);
        return $head && $head->parent_institution_id === null && app(ModuleGate::class)->allows($head, 'multi_branch');
    }

    /** the branch a token is limited to, or null for an ordinary token */
    public static function branchOf(?object $token): ?int
    {
        if (!$token instanceof PersonalAccessToken || $token->name !== self::TOKEN_NAME) return null;
        foreach ((array) $token->abilities as $a) if (preg_match('/^branch:(\d+)$/', (string) $a, $m)) return (int) $m[1];
        return 0;   // a branch token without a valid ability matches no branch
    }

    /** on the head office host: a one-time entry code for the branch */
    public function code(User $u, Institution $head, int $branchId): array
    {
        $branch = Institution::whereKey($branchId)->where('parent_institution_id', $head->id)->first()
            ?? throw new BusinessException(__('errors.not_found'), 'not_found', 404);
        if (!$this->allowed($u, $branch)) throw new BusinessException(__('errors.branch_entry_refused'), 'branch_entry_refused', 409);
        $code = Str::random(48);
        Cache::put($this->key($code), ['user_id' => $u->id, 'branch_id' => $branch->id], self::CODE_SECONDS);
        $this->audit($head->id, $u, 'branch.entry_requested', ['branch_id' => $branch->id]);
        return ['code' => $code, 'host' => $branch->slug . '.' . config('tenancy.base_domain'), 'expires_in' => self::CODE_SECONDS,
            'branch' => ['id' => $branch->id, 'name' => $branch->name, 'branch_name' => $branch->branch_name]];
    }

    /** on the branch host: the code (once) becomes a branch token */
    public function start(string $code, Institution $branch): array
    {
        $data = Cache::pull($this->key($code));
        $u = $data && (int) $data['branch_id'] === (int) $branch->id ? User::whereKey($data['user_id'])->first() : null;
        if (!$u || !$this->allowed($u, $branch)) throw new BusinessException(__('errors.branch_entry_invalid'), 'branch_entry_invalid', 422);
        $token = $u->createToken(self::TOKEN_NAME, ["branch:{$branch->id}"], now()->addMinutes(self::TOKEN_MINUTES));
        $this->audit($branch->id, $u, 'branch.head_office_entered', ['token_id' => $token->accessToken->id]);
        return [$u, $token->plainTextToken, $token->accessToken];
    }

    /** `tenant.user`: act as an admin of this branch for this request only (memory) */
    public function actAs(User $u, Institution $branch): void
    {
        $u->headOfficeId = (int) $u->institution_id;
        $u->setAttribute('institution_id', $branch->id);
        $u->syncOriginalAttribute('institution_id');
        app()->instance('branch.actor', ['head_office_id' => $u->headOfficeId, 'head_office' => Institution::whereKey($u->headOfficeId)->value('name'),
            'user_id' => $u->id, 'name' => $u->name]);
    }

    public function state(User $u): array
    {
        $token = $u->currentAccessToken();
        if ($u->headOfficeId === null || self::branchOf($token) === null) return ['active' => false];
        $branch = Institution::find($u->institution_id);
        return ['active' => true, 'expires_at' => $token->expires_at?->toIso8601String(),
            'head_office' => ['id' => $u->headOfficeId, 'name' => app('branch.actor')['head_office'],
                'host' => Institution::whereKey($u->headOfficeId)->value('slug') . '.' . config('tenancy.base_domain')],
            'branch' => ['id' => $branch->id, 'name' => $branch->name, 'branch_name' => $branch->branch_name]];
    }

    public function leave(User $u): void
    {
        $token = $u->currentAccessToken();
        if ($u->headOfficeId === null || self::branchOf($token) === null) throw new BusinessException(__('errors.branch_entry_invalid'), 'branch_entry_invalid', 409);
        $this->audit((int) $u->institution_id, $u, 'branch.head_office_left', ['token_id' => $token->id]);
        $token->delete();
    }

    /** every write made from the head office in a branch */
    public function recordWrite(User $u, string $method, string $uri, int $status): void
    {
        $this->audit((int) $u->institution_id, $u, 'branch.head_office_action', ['method' => $method, 'route' => $uri, 'status' => $status]);
    }

    private function audit(int $institutionId, User $u, string $action, array $data): void
    {
        AuditLog::create(['institution_id' => $institutionId, 'user_id' => $u->id, 'action' => $action, 'model' => 'Institution',
            'model_id' => $institutionId, 'new_data' => $data, 'ip_address' => request()?->ip()]);
    }

    private function key(string $code): string { return 'branch-entry:' . hash('sha256', $code); }
}
