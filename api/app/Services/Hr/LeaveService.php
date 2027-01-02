<?php

namespace App\Services\Hr;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, LeaveApplication, LeaveType, StaffMember, Teacher, User};
use App\Support\Tenancy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LeaveService
{
    public function __construct(private HrCalendar $calendar, private \App\Services\Substitution\LeaveCoverService $cover) {}

    private function actor(User $actor): User
    {
        $fresh = \App\Support\DepartmentMode::asStaff(User::whereKey($actor->id)->where('institution_id', Tenancy::current()->id)->where('is_active', true)->first());   // D206 TDM.2
        $fresh = \App\Support\AdminPanel::asAdmin($fresh);   // D359 PGR.1: the leave page ticked
        if (!$fresh || !in_array($fresh->role, ['admin','teacher'], true)) throw new AuthorizationException();
        if (request()->attributes->get('impersonator_id')) throw new AuthorizationException();
        return $fresh;
    }

    public function payee(?int $userId, ?int $staffId): Teacher|StaffMember
    {
        if (($userId !== null) === ($staffId !== null)) $this->invalid('user_id');
        if ($staffId !== null) return StaffMember::findOrFail($staffId);
        $user = User::whereKey($userId)->where('institution_id', Tenancy::current()->id)->where('role', 'teacher')->where('is_active', true)->firstOrFail();
        return Teacher::where('user_id', $user->id)->firstOrFail();
    }

    private function invalid(string $field): never
    {
        throw ValidationException::withMessages([$field => __('hr.invalid')]);
    }

    private function dates(array $input): array
    {
        $dates = $this->calendar->dates($input['from_date'], $input['to_date']);
        if (!$dates) $this->invalid('from_date');
        return $dates;
    }

    private function query(?int $userId, ?int $staffId)
    {
        return LeaveApplication::where('user_id', $userId)->where('staff_id', $staffId);
    }

    public function snapshot(LeaveApplication $leave): array
    {
        $audit = AuditLog::where('model', 'LeaveApplication')->where('model_id', $leave->id)
            ->where('action', 'leave.approved')->orderByDesc('id')->first();
        $data = $audit?->new_data;
        if (!is_array($data) || !isset($data['dates'], $data['is_paid'])) {
            throw new BusinessException(__('hr.snapshot_missing'), 'leave_snapshot_missing', 409);
        }
        return $data;
    }

    public function consumed(?int $userId, ?int $staffId, int $type, int $year): int
    {
        $count = 0;
        foreach ($this->query($userId, $staffId)->where('leave_type_id', $type)->where('status', 'approved')
            ->where('from_date', '<=', $year.'-12-31')->where('to_date', '>=', $year.'-01-01')->get() as $leave) {
            $count += count(array_filter($this->snapshot($leave)['dates'], fn ($date) => (int) substr($date, 0, 4) === $year));
        }
        return $count;
    }

    /** D393 (1) LVF.1: per leave type the days allowed, used (approved) and left in a calendar year; those waiting for a decision stand apart */
    public function balance(?int $userId, ?int $staffId, int $year): array
    {
        $waiting = [];
        foreach ($this->query($userId, $staffId)->where('status', 'pending')->where('from_date', '<=', $year.'-12-31')->where('to_date', '>=', $year.'-01-01')->get() as $leave) {
            $days = array_filter($this->calendar->dates($leave->from_date->toDateString(), $leave->to_date->toDateString()), fn ($date) => (int) substr($date, 0, 4) === $year);
            $waiting[$leave->leave_type_id] = ($waiting[$leave->leave_type_id] ?? 0) + count($days);
        }
        return LeaveType::orderBy('id')->get()->map(function ($type) use ($userId, $staffId, $year, $waiting) {
            $used = $this->consumed($userId, $staffId, $type->id, $year);
            return ['leave_type_id' => $type->id, 'name' => $type->name, 'year' => $year, 'allowed' => $type->max_days_per_year, 'used' => $used,
                'remaining' => max(0, $type->max_days_per_year - $used), 'pending' => $waiting[$type->id] ?? 0];
        })->all();
    }

    /** the teacher's own, this year; null when an old approval has no record of its days - their page opens all the same */
    public function ownBalance(int $userId): ?array
    {
        try { return $this->balance($userId, null, now()->year); }
        catch (BusinessException) { return null; }
    }

    private function check(array $input, array $dates, LeaveType $type, User $actor, ?int $exclude = null): void
    {
        $overlap = $this->query($input['user_id'] ?? null, $input['staff_id'] ?? null)
            ->whereIn('status', ['pending','approved'])->where('from_date', '<=', $input['to_date'])
            ->where('to_date', '>=', $input['from_date'])->when($exclude, fn ($q) => $q->where('id', '!=', $exclude))->exists();
        if ($overlap) $this->invalid('from_date');
        $override = $input['override'] ?? false;
        if ($override && ($actor->role !== 'admin' || !trim($input['override_reason'] ?? ''))) $this->invalid('override_reason');
        foreach (array_count_values(array_map(fn ($d) => (int) substr($d, 0, 4), $dates)) as $year => $count) {
            if ($this->consumed($input['user_id'] ?? null, $input['staff_id'] ?? null, $type->id, $year) + $count > (int) $type->max_days_per_year && !$override) {
                $this->invalid('leave_type_id');
            }
        }
    }

    /** D366 (1) LCR.1: with `draft` the applicant's own leave waits, unseen by the approvers, while they ask for substitutes */
    public function create(array $input, User $actor): LeaveApplication
    {
        return DB::transaction(function () use ($input, $actor) {
            Tenancy::current()->newQuery()->whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $actor = $this->actor($actor);
            if ($actor->role === 'teacher' && ((int) ($input['user_id'] ?? 0) !== $actor->id || isset($input['staff_id']))) throw new AuthorizationException();
            $draft = (bool) ($input['draft'] ?? false);
            $entered = (bool) ($input['entered'] ?? false);
            if ($entered && $this->ownLeave($actor, isset($input['user_id']) ? (int) $input['user_id'] : null, isset($input['staff_id']) ? (int) $input['staff_id'] : null)) throw new AuthorizationException();
            if ($draft && (int) ($input['user_id'] ?? 0) !== $actor->id) throw new AuthorizationException();
            $this->payee($input['user_id'] ?? null, $input['staff_id'] ?? null);
            // D200 SUBL.3: a Teacher's leave owns cover slots; a repeated request with the same Idempotency-Key replays the first result
            $teacher = $this->cover->teacherOf($input['user_id'] ?? null);
            if ($teacher) {
                [$key, $digest, $prior] = $this->cover->begin($actor, 'leave_create', ['type' => 'leave_application_collection', 'id' => null],
                    array_intersect_key($input, array_flip(['user_id', 'leave_type_id', 'from_date', 'to_date', 'reason', 'leave_address', 'override', 'override_reason'])) + ($draft ? ['draft' => true] : []) + ($entered ? ['approve' => true, 'cover_choices' => $input['cover_choices'] ?? null] : []), null);
                if ($prior) return LeaveApplication::findOrFail($prior->leave_application_id);
            }
            $type = LeaveType::findOrFail($input['leave_type_id']);
            $dates = $this->dates($input);
            $this->check($input, $dates, $type, $actor);
            if ($draft && $this->query($actor->id, null)->where('status', 'draft')->where('from_date', '<=', $input['to_date'])->where('to_date', '>=', $input['from_date'])->exists()) $this->invalid('from_date');
            $row = LeaveApplication::create(array_intersect_key($input, array_flip(['user_id','staff_id','leave_type_id','from_date','to_date','reason','leave_address'])) +
                ['total_days' => count($dates), 'status' => $draft ? 'draft' : 'pending']);
            if (!$draft) $this->audit('leave.requested', $row, ['actor_id' => $actor->id, 'override' => $input['override'] ?? false,
                'override_reason' => $input['override_reason'] ?? null] + ($entered ? ['entered' => true] : []));
            if ($teacher) $this->cover->created($row, $teacher, $dates, $actor, $key, $digest);
            if (!$draft && !$entered) $this->notify($row, 'requested');
            return $row;
        });
    }

    /** D366 (8) LCR.2: a leave asked for by phone, entered with its substitutes and approved in one step - all of it or nothing */
    public function enter(array $input, User $actor): LeaveApplication
    {
        return DB::transaction(function () use ($input, $actor) {
            $row = $this->create($input + ['entered' => true], $actor);
            if ($row->status !== 'pending') return $row;   // the same request again
            return $this->transition($row->id, 'approve', array_intersect_key($input, array_flip(['override', 'override_reason', 'cover_choices'])) + ['entered' => true], $actor);
        });
    }

    /** nobody enters or approves their own leave (D366 (7)) */
    private function ownLeave(User $actor, ?int $userId, ?int $staffId): bool
    {
        return $userId === $actor->id || ($staffId !== null && StaffMember::withTrashed()->whereKey($staffId)->where('user_id', $actor->id)->exists());
    }

    /** D366 (4): the applicant hands the draft in, with every, some or no period covered; only now the approvers see and hear of it */
    public function submit(int $id, User $actor): LeaveApplication
    {
        return DB::transaction(function () use ($id, $actor) {
            Tenancy::current()->newQuery()->whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $actor = $this->actor($actor);
            $row = LeaveApplication::where('user_id', $actor->id)->findOrFail($id);
            $teacher = $this->cover->teacherOf($row->user_id);
            if ($teacher) {
                [$key, $digest, $prior] = $this->cover->begin($actor, 'leave_submit', ['type' => 'leave_application', 'id' => (string) $row->id], [], null);
                if ($prior) return $row;
            }
            if ($row->status !== 'draft') throw new BusinessException(__('hr.conflict'), 'leave_conflict', 409);
            $input = ['user_id' => $row->user_id, 'from_date' => $row->from_date->toDateString(), 'to_date' => $row->to_date->toDateString()];
            $dates = $this->dates($input);
            $this->check($input, $dates, LeaveType::findOrFail($row->leave_type_id), $actor, $row->id);
            $row->forceFill(['status' => 'pending', 'total_days' => count($dates)])->save();
            if ($teacher) $this->cover->submitted($row, $teacher, $dates, $actor, $key, $digest);
            $this->audit('leave.requested', $row, ['actor_id' => $actor->id, 'override' => false, 'override_reason' => null]);
            $this->notify($row, 'requested');
            return $row;
        });
    }

    /** a draft is thrown away: those who were asked are told, the approvers never learn of it */
    private function discard(LeaveApplication $row, User $actor): LeaveApplication
    {
        if ($this->cover->teacherOf($row->user_id)) {
            [$key, $digest] = $this->cover->begin($actor, 'leave_cancel', ['type' => 'leave_application', 'id' => (string) $row->id], [], null);
            $this->cover->closed($row, 'cancelled', $actor, $key, $digest);   // while it still is a draft: the notices follow the draft's rules
        }
        $row->forceFill(['status' => 'cancelled'])->save();
        $this->audit('leave.draft_discarded', $row, ['actor_id' => $actor->id]);
        return $row;
    }

    public function transition(int $id, string $action, array $input, User $actor): LeaveApplication
    {
        return DB::transaction(function () use ($id, $action, $input, $actor) {
            Tenancy::current()->newQuery()->whereKey(Tenancy::current()->id)->lockForUpdate()->firstOrFail();
            $actor = $this->actor($actor);
            $own = LeaveApplication::where('user_id', $actor->id)->where('status', 'draft')->find($id);
            if ($own && $action === 'cancel') return $this->discard($own, $actor);
            $row = $actor->role === 'teacher' ? LeaveApplication::findOrFail($id) : LeaveApplication::forReviewers()->findOrFail($id);
            if ($actor->role === 'teacher') {
                if ((int) $row->user_id !== $actor->id) abort(404);
                if ($action !== 'cancel') throw new AuthorizationException();
            }
            $state = ['approve' => 'approved', 'reject' => 'rejected', 'cancel' => 'cancelled'][$action] ?? null;
            if (!$state) $this->invalid('action');
            if ($state === 'approved' && $this->ownLeave($actor, $row->user_id === null ? null : (int) $row->user_id, $row->staff_id === null ? null : (int) $row->staff_id)) throw new AuthorizationException();
            $reason = trim($input['reason'] ?? '');
            // D200 SUBL.3: replay by Idempotency-Key comes before every state check; a stale occurrence_scope is refused before any write
            $teacher = $this->cover->teacherOf($row->user_id);
            if ($teacher) {
                $scope = $input['expected_versions']['occurrence_scope'] ?? null;
                [$key, $digest, $prior] = $this->cover->begin($actor, 'leave_' . $action, ['type' => 'leave_application', 'id' => (string) $row->id],
                    ['reason' => $reason, 'override' => (bool) ($input['override'] ?? false), 'override_reason' => $input['override_reason'] ?? '', 'cover_choices' => $input['cover_choices'] ?? null], $scope, !($input['entered'] ?? false));
                if ($prior) return $row;
                if ($scope !== null) {
                    $current = $row->status === 'approved' ? $this->snapshot($row)['dates'] : $this->calendar->dates($row->from_date->toDateString(), $row->to_date->toDateString());
                    if (!hash_equals($this->cover->scope($row, $teacher, $current), $scope)) throw new BusinessException('stale scope', 'substitution_version_conflict', 409);
                }
            }
            if ($row->status === $state) {
                $audit = AuditLog::where('model', 'LeaveApplication')->where('model_id', $row->id)->where('action', 'leave.'.$state)->orderByDesc('id')->first();
                if (($audit?->new_data['actor_id'] ?? null) === $actor->id &&
                    ($audit?->new_data['reason'] ?? '') === $reason &&
                    ($audit?->new_data['override'] ?? false) === ($input['override'] ?? false) &&
                    ($audit?->new_data['override_reason'] ?? '') === ($input['override_reason'] ?? '')) return $row;
                throw new BusinessException(__('hr.conflict'), 'leave_conflict', 409);
            }
            if ($row->status !== 'pending' && !($state === 'cancelled' && $row->status === 'approved' && $actor->role === 'admin' && now()->toDateString() < $row->from_date->toDateString())) {
                throw new BusinessException(__('hr.conflict'), 'leave_conflict', 409);
            }
            if ($state === 'cancelled' && !$reason) $this->invalid('reason');
            $data = ['actor_id' => $actor->id, 'reason' => $reason, 'override' => $input['override'] ?? false,
                'override_reason' => $input['override_reason'] ?? ''];
            if ($state === 'approved') {
                $type = LeaveType::findOrFail($row->leave_type_id);
                $candidate = ['user_id' => $row->user_id, 'staff_id' => $row->staff_id, 'from_date' => $row->from_date->toDateString(),
                    'to_date' => $row->to_date->toDateString()] + $input;
                $dates = $this->dates($candidate);
                $this->check($candidate, $dates, $type, $actor, $row->id);
                $row->total_days = count($dates); $row->approved_by = $actor->id;
                $data += ['dates' => $dates, 'is_paid' => (bool) $type->is_paid] + (($input['entered'] ?? false) ? ['entered' => true] : []);
            }
            $row->status = $state; $row->save();
            if ($teacher) {
                if ($state === 'approved') $this->cover->approved($row, $teacher, $dates, $input['cover_choices'] ?? null, $actor, $key, $digest);
                else $this->cover->closed($row, $state, $actor, $key, $digest);
            }
            $this->audit('leave.'.$state, $row, $data);
            $this->notify($row, $state);
            return $row;
        });
    }

    private function audit(string $action, LeaveApplication $row, array $data): void
    {
        AuditLog::create(['institution_id' => $row->institution_id, 'user_id' => $data['actor_id'],
            'action' => $action, 'model' => 'LeaveApplication', 'model_id' => $row->id, 'new_data' => $data]);
    }

    /** D365 BELL.1 / D366 (7): a request goes to everyone who may approve leave (the admins and whoever has the leave page to edit),
     *  never to the applicant; a decision goes to the person whose leave it is, when they have an account */
    private function bell(LeaveApplication $row, string $state): void
    {
        $staff = $row->staff_id ? StaffMember::find($row->staff_id) : null;
        $applicant = $row->user_id ?? $staff?->user_id;
        $to = $state !== 'requested' ? array_filter([$applicant]) : User::inTenant()->where('is_active', true)->when($applicant, fn ($q) => $q->whereKeyNot($applicant))
            ->where(fn ($q) => $q->where('role', 'admin')->orWhere(fn ($w) => $w->whereIn('role', \App\Support\AdminPanel::ROLES)
                ->whereIn('id', \App\Models\AdminPageGrant::where('page_key', 'leave')->where('access', 'edit')->select('user_id'))))->pluck('id')->all();
        app(\App\Services\Notifications\Bell::class)->later($to, 'staff_leave', "bell.leave_{$state}", ['name' => $staff?->name ?? User::inTenant()->whereKey($row->user_id)->value('name'),
            'from' => $row->from_date->format('d/m/Y'), 'to' => $row->to_date->format('d/m/Y'), 'days' => $row->total_days], ['leave_id' => $row->id, 'status' => $state], "leave:{$row->id}:{$state}");
    }

    private function notify(LeaveApplication $row, string $state): void
    {
        $this->bell($row, $state);
        $people = $state === 'requested' ? User::where('institution_id', Tenancy::current()->id)->where('role', 'admin')->where('is_active', true)->get() :
            ($row->user_id ? User::where('institution_id', Tenancy::current()->id)->whereKey($row->user_id)->get() : collect([StaffMember::find($row->staff_id)]));
        foreach ($people->filter() as $person) {
            $recipient = $person instanceof StaffMember && $person->user_id
                ? User::where('institution_id', Tenancy::current()->id)->whereKey($person->user_id)->first() : $person;
            if (!$person->phone || !(($recipient?->notification_preferences ?? [])['sms'] ?? true)) continue;
            app(\App\Services\Sms\SmsEventPolicy::class)->dispatch('staff_leave', $person->phone, app(\App\Services\Sms\SmsTemplates::class)->text('staff_leave_'.$state, [], $recipient?->locale ?? Tenancy::current()->default_language ?? 'bn'), null, true);   // D208
        }
    }
}
