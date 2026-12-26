<?php

namespace App\Services\Messages;

use App\Exceptions\BusinessException;
use App\Models\{AuditLog, Batch, BatchTeacher, Enrollment, Message, ParentStudent, PortalPageSetting, Student, Teacher, User};
use App\Services\Notifications\Bell;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

// D374 (3) MSG.1: messages between a parent and a teacher who teaches a child of theirs now (a subject of the child's class, or in charge
// of it). The conversation is the pair; once nobody links the two it can be read but not answered. D375: after a complaint the admin
// may open one conversation, read only; every opening is in the audit log with its reason.
class MessageService
{
    public const MAX = 1000;
    private const PAGE = 50;
    private const COMPLAINT_ROWS = 2000;

    /** on unless the admin set the page "off" in the parent portal settings; off closes it for the teachers too */
    public static function isOn(): bool
    {
        return PortalPageSetting::where('portal', 'parent')->where('page_key', 'messages')->value('mode') !== 'off';
    }

    /** who this person may write to now: the other side's user id => the names of the children between them */
    public function contacts(User $me, ?int $only = null): array
    {
        if (!in_array($me->role, ['parent', 'teacher'], true)) return [];
        $teacherId = $me->role === 'teacher' ? Teacher::where('user_id', $me->id)->where('status', 'active')->value('id') : null;
        if ($me->role === 'teacher' && !$teacherId) return [];
        $enrolled = Enrollment::where('status', 'active')->whereHas('student', fn ($q) => $q->where('status', 'active'));
        if ($me->role === 'parent') $enrolled->whereIn('student_id', ParentStudent::where('parent_user_id', $me->id)->select('student_id'));
        else $enrolled->whereIn('batch_id', $this->batchesOf($teacherId));
        $rows = $enrolled->get(['student_id', 'batch_id']);
        if ($rows->isEmpty()) return [];
        $names = Student::with('user:id,name')->whereIn('id', $rows->pluck('student_id')->unique())->get()->mapWithKeys(fn ($s) => [$s->id => $s->user?->name ?? '']);

        $links = [];   // [other user id, child id]
        if ($me->role === 'teacher') {
            foreach (ParentStudent::whereIn('student_id', $names->keys())->get(['parent_user_id', 'student_id']) as $p) $links[] = [(int) $p->parent_user_id, $p->student_id];
        } else {
            $children = $rows->groupBy('batch_id');
            $pairs = BatchTeacher::whereIn('batch_id', $children->keys())->get(['batch_id', 'teacher_id'])->map(fn ($r) => [$r->batch_id, $r->teacher_id])
                ->concat(Batch::whereIn('id', $children->keys())->whereNotNull('teacher_id')->get(['id', 'teacher_id'])->map(fn ($b) => [$b->id, $b->teacher_id]));
            $users = Teacher::whereIn('id', $pairs->pluck(1)->unique())->where('status', 'active')->pluck('user_id', 'id');
            foreach ($pairs as [$batch, $teacher]) if ($users->has($teacher)) foreach ($children[$batch] as $e) $links[] = [(int) $users[$teacher], $e->student_id];
        }
        $active = User::inTenant()->whereIn('id', array_unique(array_column($links, 0)))->where('is_active', true)->where('role', $me->role === 'parent' ? 'teacher' : 'parent')
            ->when($only, fn ($q) => $q->whereKey($only))->pluck('id')->flip();
        $out = [];
        foreach ($links as [$user, $child]) if ($active->has($user)) $out[$user][$child] = $names[$child];
        return array_map('array_values', $out);
    }

    /** everybody to write to now and every old conversation, the newest first */
    public function people(User $me): array
    {
        $contacts = $this->contacts($me);
        $last = Message::where('from_user_id', $me->id)->groupBy('to_user_id')->selectRaw('to_user_id as other, max(id) as last_id')->toBase()->get()
            ->concat(Message::where('to_user_id', $me->id)->groupBy('from_user_id')->selectRaw('from_user_id as other, max(id) as last_id')->toBase()->get())
            ->groupBy('other')->map(fn ($r) => (int) $r->max('last_id'));
        $at = Message::whereIn('id', $last->values())->pluck('created_at', 'id');
        $unread = Message::where('to_user_id', $me->id)->where('is_read', false)->groupBy('from_user_id')->selectRaw('from_user_id, count(*) as n')->toBase()->pluck('n', 'from_user_id');
        return User::inTenant()->whereIn('id', array_unique([...array_keys($contacts), ...$last->keys()->all()]))->get(['id', 'name'])
            ->map(fn ($u) => ['user_id' => $u->id, 'name' => $u->name, 'children' => $contacts[$u->id] ?? [], 'can_write' => isset($contacts[$u->id]),
                'unread' => (int) ($unread[$u->id] ?? 0), 'last_at' => isset($last[$u->id]) ? $at[$last[$u->id]]?->toIso8601String() : null, 'order' => $last[$u->id] ?? 0])
            ->sortBy([['order', 'desc'], ['name', 'asc']])->map(fn ($r) => collect($r)->except('order')->all())->values()->all();
    }

    /** one conversation, the newest messages first in time order; what the other side wrote is read from now on */
    public function conversation(User $me, int $otherId, ?int $before): array
    {
        $contact = $this->contacts($me, $otherId)[$otherId] ?? null;
        $other = User::inTenant()->whereKey($otherId)->first(['id', 'name']);
        abort_unless($other && ($contact !== null || Message::between($me->id, $otherId)->exists()), 404);
        $rows = Message::between($me->id, $otherId)->when($before, fn ($q) => $q->where('id', '<', $before))->orderByDesc('id')->limit(self::PAGE + 1)->get();
        if (!$before) Message::where('from_user_id', $otherId)->where('to_user_id', $me->id)->where('is_read', false)->update(['is_read' => true]);
        [$parent, $teacher] = $me->role === 'parent' ? [$me->id, $otherId] : [$otherId, $me->id];
        return ['person' => ['user_id' => $other->id, 'name' => $other->name, 'children' => $contact ?? []], 'can_write' => $contact !== null,
            'messages' => $this->rows($rows->take(self::PAGE)->reverse(), $me->id), 'more' => $rows->count() > self::PAGE, 'opened_by_admin' => $this->openings($parent, $teacher)];
    }

    public function send(User $me, int $toId, string $body): array
    {
        if (!isset($this->contacts($me, $toId)[$toId])) throw new BusinessException(__('errors.message_not_allowed'), 'message_not_allowed', 403);
        $m = DB::transaction(function () use ($me, $toId, $body) {
            // a row of quick messages rings once: the earlier one is still unread
            $rang = Message::where('from_user_id', $me->id)->where('to_user_id', $toId)->where('is_read', false)->where('created_at', '>', now()->subMinutes(10))->exists();
            $m = Message::create(['from_user_id' => $me->id, 'to_user_id' => $toId, 'body' => $body, 'is_read' => false]);
            if (!$rang) app(Bell::class)->later([$toId], 'message_new', 'bell.message_new', ['name' => $me->name], ['from' => $me->id], "message:{$m->id}");
            return $m;
        });
        return $this->rows(collect([$m]), $me->id)[0];
    }

    /** D375 (1): what the admin picks from; it never says who wrote to whom */
    public function complaintPeople(string $search): array
    {
        $like = '%' . addcslashes($search, '%_\\') . '%';
        $parents = User::inTenant()->where('role', 'parent')->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('phone', 'like', $like)
            ->orWhereIn('id', ParentStudent::whereIn('student_id', Student::where('student_id', 'like', $like)->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like))->select('id'))->select('parent_user_id')))
            ->orderBy('name')->limit(30)->get(['id', 'name']);
        $children = ParentStudent::with('student.user:id,name')->whereIn('parent_user_id', $parents->modelKeys())->get()->groupBy('parent_user_id');
        $teachers = User::inTenant()->where('role', 'teacher')->where('name', 'like', $like)->orderBy('name')->limit(30)->get(['id', 'name']);
        return ['parents' => $parents->map(fn ($p) => ['user_id' => $p->id, 'name' => $p->name,
            'children' => ($children[$p->id] ?? collect())->map(fn ($l) => $l->student?->user?->name)->filter()->values()->all()])->all(),
            'teachers' => $teachers->map(fn ($t) => ['user_id' => $t->id, 'name' => $t->name])->all()];
    }

    /** D375 (1)-(3): the audit row is written first, in the same transaction, so no conversation is ever seen without it */
    public function openForComplaint(User $parent, User $teacher, string $reason): array
    {
        return DB::transaction(function () use ($parent, $teacher, $reason) {
            AuditLog::record('messages.opened', $parent, ['parent_user_id' => $parent->id, 'teacher_user_id' => $teacher->id, 'reason' => $reason]);
            $rows = Message::between($parent->id, $teacher->id)->orderByDesc('id')->limit(self::COMPLAINT_ROWS + 1)->get();
            return ['parent' => $parent->only(['id', 'name']), 'teacher' => $teacher->only(['id', 'name']), 'opened_at' => now()->toIso8601String(),
                'messages' => $rows->take(self::COMPLAINT_ROWS)->reverse()->map(fn ($m) => ['id' => $m->id, 'from' => (int) $m->from_user_id === $parent->id ? 'parent' : 'teacher',
                    'body' => $m->body, 'at' => $m->created_at?->toIso8601String()])->values()->all(), 'cut' => $rows->count() > self::COMPLAINT_ROWS];
        });
    }

    /** the days on which the admin opened this conversation, without the reason */
    private function openings(int $parent, int $teacher): array
    {
        return AuditLog::where('institution_id', app('currentInstitution')->id)->where('action', 'messages.opened')->where('model', 'User')->where('model_id', $parent)
            ->orderBy('id')->get(['new_data', 'created_at'])->filter(fn ($l) => (int) ($l->new_data['teacher_user_id'] ?? 0) === $teacher)
            ->map(fn ($l) => $l->created_at->toDateString())->unique()->values()->all();
    }

    private function batchesOf(int $teacherId): array
    {
        return BatchTeacher::where('teacher_id', $teacherId)->pluck('batch_id')->concat(Batch::where('teacher_id', $teacherId)->pluck('id'))->unique()->values()->all();
    }

    private function rows(Collection $rows, int $me): array
    {
        return $rows->map(fn ($m) => ['id' => $m->id, 'mine' => (int) $m->from_user_id === $me, 'body' => $m->body, 'read' => (bool) $m->is_read, 'at' => $m->created_at?->toIso8601String()])->values()->all();
    }
}
