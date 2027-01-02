<?php

namespace App\Services\Hr;

use App\Exceptions\BusinessException;
use App\Models\{PayrollItem, PayrollRun, SalaryComponent, SalaryPayAccount, SalaryRevision, SalaryStructure, SalaryStructureLine, StaffMember, Teacher, User};
use App\Support\{AdminPanel, DepartmentMode, Tenancy};
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * D400 (1) PRL.1: the first salary of many people at once. Every row becomes an ordinary `initial` revision through SalaryRevisionService,
 * so the calculation, the maker-checker rule (D33) and the audit are those of any other revision. One wrong row never stops the others.
 */
class SalarySetupService
{
    private const PEOPLE = ['teacher' => Teacher::class, 'staff' => StaffMember::class];
    private const WAITING = ['proposed', 'approved'];   // approved = agreed, its date has not come yet

    private const NUMBERED = ['bank', 'bkash', 'nagad', 'rocket'];   // D400 (2): without a number the money cannot be sent

    public function __construct(private SalaryAccess $access, private SalaryRevisionService $revisions, private SalaryComponentService $components, private PayAccountService $accounts) {}

    public function index(User $actor): array
    {
        $this->access->actor($actor);
        $this->defaults();
        $waiting = SalaryRevision::where('kind', 'initial')->whereIn('status', self::WAITING)->orderBy('id')->get()->keyBy(fn ($r) => $r->payee_type.':'.$r->payee_id);
        $structures = SalaryStructure::orderBy('effective_from')->get()->keyBy(fn ($s) => $s->payee_type.':'.$s->payee_id);   // the latest wins
        $lines = SalaryStructureLine::whereIn('structure_id', $structures->pluck('id'))->get()->groupBy('structure_id');
        $self = $this->self($actor);
        $accounts = SalaryPayAccount::orderByDesc('is_default')->orderBy('id')->get()->groupBy(fn ($a) => $a->payee_type.':'.$a->payee_id);
        $held = PayrollItem::where('status', 'held')->whereIn('run_id', PayrollRun::whereIn('status', ['draft', 'reviewed', 'approved'])->select('id'))->get(['payee_type', 'payee_id'])->groupBy('payee_type');
        $rows = [];
        foreach (self::PEOPLE as $type => $model) {
            foreach ($model::when($type === 'teacher', fn ($q) => $q->with('user:id,name'))->where(fn ($q) => $q->whereIn('status', ['active', 'on_leave'])
                ->orWhereIn('id', ($held[$type] ?? collect())->pluck('payee_id')))->orderBy('id')->get() as $p) {   // who left can still have a last pay held
                $has = $structures[$type.':'.$p->id] ?? null;
                $asked = $has ? null : ($waiting[$type.':'.$p->id] ?? null);
                $here = in_array($p->status, ['active', 'on_leave'], true);
                if (!$here && !$has) continue;
                $rows[] = ['payee_type' => $type, 'payee_id' => $p->id, 'name' => $type === 'teacher' ? $p->user?->name : $p->name, 'designation' => $p->designation,
                    'joining_date' => $p->joining_date?->toDateString(), 'own' => $self !== null && (int) $p->user_id === $self,
                    'state' => $has ? 'set' : ($asked?->status ?? 'none'), 'revision_id' => $asked?->id, 'mine' => $asked !== null && (int) $asked->proposed_by === (int) $actor->id,
                    'basic' => $has?->basic ?? $asked?->new_basic, 'gross' => $has?->gross ?? $asked?->new_gross,
                    'effective_from' => ($has ?? $asked)?->effective_from->toDateString(),
                    'lines' => $has ? ($lines[$has->id] ?? collect())->map(fn ($l) => $l->only(['component_id', 'mode', 'value']))->values()->all()
                        : array_map(fn ($l) => array_intersect_key($l, array_flip(['component_id', 'mode', 'value'])), $asked?->calculation_snapshot['result']['lines'] ?? []),
                    // D400 (2): the one used for the pay first; a number only as its last four digits
                    'accounts' => ($accounts[$type.':'.$p->id] ?? collect())->map(fn ($a) => $a->only(['method', 'account_name', 'bank_name', 'branch_name', 'routing_number', 'is_default']) + ['masked_number' => $a->maskedNumber()])->values()->all()];
            }
        }
        $order = ['none' => 0, 'proposed' => 1, 'approved' => 2, 'set' => 3];
        usort($rows, fn ($a, $b) => $order[$a['state']] <=> $order[$b['state']]);   // stable: teachers first, then staff, by id

        return ['components' => SalaryComponent::where('is_active', true)->orderBy('sort_order')->orderBy('id')->get()->map(fn ($c) => $c->only(['id', 'code', 'name', 'type', 'calc']))->all(),
            'rows' => $rows, 'approver' => $this->access->actor($actor)->role === 'admin'];
    }

    /** @return array{saved:int,failed:list<array{payee_type:string,payee_id:int,message:string}>} */
    public function propose(User $actor, array $rows): array
    {
        $this->access->actor($actor);
        $batch = ['id' => (string) Str::uuid()];
        $self = $this->self($actor);

        return $this->each($rows, fn ($row) => DB::transaction(function () use ($actor, $row, $batch, $self) {
            Tenancy::current()->newQuery()->whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $payee = $this->access->payee($actor, $row['payee_type'], (int) $row['payee_id']);
            if ($self !== null && (int) $payee->user_id === $self) throw new BusinessException(__('salary.setup_own'), 'own_matter', 403);
            if (!in_array($payee->status, ['active', 'on_leave'], true)) throw ValidationException::withMessages(['payee_id' => __('salary.invalid')]);
            if (SalaryStructure::where('payee_type', $row['payee_type'])->where('payee_id', $payee->id)->exists()
                || SalaryRevision::where('payee_type', $row['payee_type'])->where('payee_id', $payee->id)->where('kind', 'initial')->whereIn('status', self::WAITING)->exists()) {
                throw new BusinessException(__('salary.setup_exists'), 'salary_exists', 409);
            }
            // nobody was paid by the system before the first salary, so nothing is owed for earlier months
            $this->revisions->propose($actor, ['kind' => 'initial', 'arrears_policy' => 'none'] + $row, $batch);
        }), fn ($row) => ['payee_type' => $row['payee_type'], 'payee_id' => (int) $row['payee_id']]);
    }

    /** approve or cancel many proposals; a row somebody else decided meanwhile is reported, the others go on */
    public function decide(User $actor, string $action, array $ids): array
    {
        $role = $this->access->actor($actor)->role;
        if ($action === 'approve' && $role !== 'admin') throw new AuthorizationException();
        $self = $this->self($actor);

        return $this->each($ids, function ($id) use ($actor, $action, $self) {
            $row = SalaryRevision::where('kind', 'initial')->findOrFail($id);
            if ($self !== null && (int) $this->access->payee($actor, $row->payee_type, (int) $row->payee_id)->user_id === $self) throw new BusinessException(__('salary.setup_own'), 'own_matter', 403);
            $this->revisions->transition($actor, (int) $id, $action);
        }, fn ($id) => ['revision_id' => (int) $id]);
    }

    /** D400 (2) PRL.2: how each person is paid. A number left empty keeps the one stored for that method. */
    public function payMethods(User $actor, array $rows): array
    {
        $this->access->actor($actor);
        $self = $this->self($actor);

        return $this->each($rows, function ($row) use ($actor, $self) {
            $payee = $this->access->payee($actor, $row['payee_type'], (int) $row['payee_id']);
            if ($self !== null && (int) $payee->user_id === $self) throw new BusinessException(__('salary.setup_own'), 'own_matter', 403);
            $method = $row['method'];
            $data = array_filter(array_intersect_key($row, array_flip(['account_name', 'account_number', 'bank_name', 'branch_name', 'routing_number'])), fn ($v) => $v !== null && $v !== '');
            if (!in_array($method, self::NUMBERED, true)) $data = [];
            elseif (!isset($data['account_number']) && SalaryPayAccount::where('payee_type', $row['payee_type'])->where('payee_id', $payee->id)->where('method', $method)->first()?->account_number === null) {
                throw ValidationException::withMessages(['account_number' => __('salary.setup_number')]);
            } elseif ($method !== 'bank' && isset($data['account_number']) && !preg_match($method === 'rocket' ? '/^01\d{9,10}$/D' : '/^01\d{9}$/D', $data['account_number'])) {
                throw ValidationException::withMessages(['mobile' => __('salary.setup_mobile')]);
            }
            $this->accounts->update($actor, $row['payee_type'], (int) $payee->id, [['method' => $method] + $data], $method);
        }, fn ($row) => ['payee_type' => $row['payee_type'], 'payee_id' => (int) $row['payee_id']]);
    }

    private function each(array $rows, \Closure $step, \Closure $name): array
    {
        $saved = 0; $failed = [];
        foreach ($rows as $row) {
            try {
                $step($row);
                $saved++;
            } catch (ValidationException $e) {
                $failed[] = $name($row) + ['message' => $this->reason($e)];
            } catch (BusinessException $e) {
                $failed[] = $name($row) + ['message' => $e->getMessage()];
            } catch (ModelNotFoundException) {
                $failed[] = $name($row) + ['message' => __('salary.invalid')];
            } catch (AuthorizationException) {
                $failed[] = $name($row) + ['message' => __('salary.setup_second_person')];
            }
        }

        return ['saved' => $saved, 'failed' => $failed];
    }

    private function reason(ValidationException $e): string
    {
        $field = (string) array_key_first($e->errors());

        return match (str_ends_with($field, 'account_number') ? 'number' : explode('.', $field)[0]) {
            'basic' => __('salary.setup_basic'), 'lines' => __('salary.setup_lines'), 'effective_from' => __('salary.setup_date'),
            'number' => __('salary.setup_number'), 'mobile' => __('salary.setup_mobile'), default => __('salary.invalid'),
        };
    }

    /** D206 / D353 (4): a person working by a page tick or in department mode never acts on their own pay */
    private function self(User $actor): ?int
    {
        return AdminPanel::active($actor) || DepartmentMode::active($actor) ? (int) $actor->id : null;
    }

    /** house rent, medical and transport exist from the first use on; a switched-off or renamed one is left alone */
    private function defaults(): void
    {
        $codes = array_keys(SalaryComponentService::SYSTEM);
        if (SalaryComponent::whereIn('code', $codes)->count() === count($codes)) return;
        DB::transaction(function () {
            Tenancy::current()->newQuery()->whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $this->components->seedDefaults();
        });
    }
}
