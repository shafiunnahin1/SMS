<?php

namespace App\Services\Branches;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, Institution, InstitutionRegistration, User};
use App\Services\ThemeService;
use App\Support\Tenancy;
use Illuminate\Support\Facades\DB;

// D250 multi-branch (extended-features.md section 15): every branch is its own institution (own tenant, data, admins and
// subscription) pointing to its head office through institutions.parent_institution_id; one level only. Links are changed
// here under row locks; reading another tenant's rows always goes through Tenancy::as.
class BranchService
{
    public function row(Institution $i): array
    {
        $pending = $i->status === 'inactive' && Tenancy::as($i, fn () => InstitutionRegistration::where('institution_id', $i->id)
            ->where('source', 'branch')->where('review_status', 'pending')->exists());
        return ['id' => $i->id, 'name' => $i->name, 'branch_name' => $i->branch_name, 'slug' => $i->slug,
            'host' => $i->slug . '.' . config('tenancy.base_domain'), 'institution_type' => $i->institution_type,
            'status' => $i->status, 'pending_activation' => $pending, 'head_office_id' => $i->parent_institution_id,
            'created_at' => $i->created_at ? \Illuminate\Support\Carbon::parse($i->created_at)->toIso8601String() : null];
    }

    /** the branches of a head office, newest first */
    public function branchesOf(Institution $head)
    {
        return Institution::where('parent_institution_id', $head->id)->orderByDesc('id')->get();
    }

    /**
     * D250 MB.2 (3): the head office and its active branches side by side - active students, today's attendance rate
     * (present + late over marked), this month's collection and the open dues (FeeService::dueLines, the counter's numbers).
     * Money is summed in paisa and formatted (never float). Each institution is read inside its own Tenancy::as.
     */
    public function report(Institution $head): array
    {
        $rows = collect([$head])->merge(Institution::where('parent_institution_id', $head->id)->where('status', 'active')->orderBy('id')->get());
        return $rows->map(fn (Institution $i) => Tenancy::as($i, function () use ($i, $head) {
            $today = now()->toDateString();
            $att = \App\Models\Attendance::where('date', $today)->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
            $marked = (int) $att->sum();
            $present = (int) ($att['present'] ?? 0) + (int) ($att['late'] ?? 0);
            $collected = \App\Models\FeePayment::where('paid_at', '>=', now()->startOfMonth())->sum('paid_amount') ?: '0';
            $fees = app(\App\Services\FeeService::class);
            $dues = \App\Models\Student::where('status', 'active')->get()
                ->sum(fn ($s) => $fees->dueLines($s)->sum(fn ($l) => \App\Support\Money::toPaisa($l['amount'])));
            return ['id' => $i->id, 'name' => $i->name, 'branch_name' => $i->branch_name, 'is_head_office' => $i->id === $head->id,
                'students' => \App\Models\Student::where('status', 'active')->count(),
                'attendance_today' => ['present' => $present, 'marked' => $marked, 'rate' => $marked ? round($present * 100 / $marked, 1) : null],
                'collected_this_month' => \App\Support\Money::format(\App\Support\Money::toPaisa((string) $collected)),
                'dues' => \App\Support\Money::format((int) $dues)];
        }))->values()->all();
    }

    /** the Super Admin links an existing institution as a branch of a head office */
    public function link(int $headId, int $branchId, ?string $branchName): Institution
    {
        if ($headId === $branchId) throw $this->refuse('branch_link_invalid');
        $branch = DB::transaction(function () use ($headId, $branchId, $branchName) {
            $rows = Institution::whereIn('id', [$headId, $branchId])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $head = $rows[$headId] ?? throw new BusinessException(__('errors.not_found'), 'not_found', 404);
            $branch = $rows[$branchId] ?? throw new BusinessException(__('errors.not_found'), 'not_found', 404);
            if ($head->parent_institution_id !== null) throw $this->refuse('branch_not_head_office');
            if ($branch->parent_institution_id !== null) throw $this->refuse('branch_already_linked');
            if (Institution::where('parent_institution_id', $branch->id)->exists()) throw $this->refuse('branch_has_branches');
            $branch->forceFill(['parent_institution_id' => $head->id, 'branch_name' => $branchName, 'is_head_office' => false])->save();
            if (!$head->is_head_office) $head->forceFill(['is_head_office' => true])->save();
            $this->audit('branch.linked', $head, ['branch_id' => $branch->id]);
            $this->audit('branch.linked', $branch, ['head_office_id' => $head->id]);
            return $branch;
        });
        $this->flush($branch);
        return $branch;
    }

    /** the Super Admin unlinks a branch; it stays a separate institution with all its data */
    public function unlink(int $branchId): Institution
    {
        $branch = DB::transaction(function () use ($branchId) {
            $branch = Institution::whereKey($branchId)->lockForUpdate()->firstOrFail();
            if ($branch->parent_institution_id === null) throw $this->refuse('branch_not_linked');
            $head = Institution::whereKey($branch->parent_institution_id)->lockForUpdate()->firstOrFail();
            $branch->forceFill(['parent_institution_id' => null, 'branch_name' => null])->save();
            if (!Institution::where('parent_institution_id', $head->id)->exists()) $head->forceFill(['is_head_office' => false])->save();
            $this->audit('branch.unlinked', $head, ['branch_id' => $branch->id]);
            $this->audit('branch.unlinked', $branch, ['head_office_id' => $head->id]);
            return $branch;
        });
        $this->flush($branch);
        return $branch;
    }

    /** the Super Admin's module choice for a branch being activated: exactly the chosen release modules are on */
    public function setModules(Institution $branch, array $modules): void
    {
        $map = collect(config('release.modules'))->mapWithKeys(fn ($m) => [$m => in_array($m, $modules, true)])->all();
        $branch->forceFill(['enabled_modules' => $map])->save();
        $this->audit('institution.updated', $branch, ['enabled_modules' => $map, 'reason' => 'branch_activation']);
    }

    public function flush(Institution $i): void { app(ThemeService::class)->flush($i); }

    private function audit(string $action, Institution $i, array $data): void
    {
        AuditLog::create(['institution_id' => $i->id, 'user_id' => auth()->id(), 'action' => $action, 'model' => 'Institution',
            'model_id' => $i->id, 'new_data' => $data, 'ip_address' => request()?->ip()]);
    }

    private function refuse(string $code): BusinessException { return new BusinessException(__("errors.{$code}"), $code, 409); }
}
