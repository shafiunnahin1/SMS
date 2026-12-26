<?php

namespace App\Services\Notifications;

use App\Models\{Batch, ImportJob, Institution, InstitutionDomain, InventoryItem, OnlinePayment, Student, TeacherTraining, User};
use App\Support\Tenancy;

// D365 PUSH.3 (part 3): what the office hears - requests that wait, a payment to check, stock, the own domain, a new admin, an import -
// and what a person hears of the own access and the own account. No amount, reason, password, phone or address in the words.
class OfficeAnnouncer
{
    use FindsPeople;

    public function __construct(private Bell $bell) {}

    // ── requests that wait for somebody ─────────────────────────────────────────────────────────────────────────────────────

    public function refundRequested(int $id, int $studentId, int $by): void { $this->request('refund', 'refunds', $id, $this->name(Student::with('user:id,name')->find($studentId)), $by); }

    public function scholarshipApplied(int $id, Student $s, int $by): void { $this->request('scholarship', 'scholarships', $id, $this->name($s), $by); }

    /** a parent's words for the website; the parent is not named */
    public function testimonialSent(int $id): void { $this->request('testimonial', 'website', $id); }

    public function trainingReported(TeacherTraining $t): void { $this->request('training', 'cpd', $t->id, (string) $t->teacher?->user?->name, $t->teacher?->user_id); }

    private function request(string $of, string $page, int $id, string $name = '', ?int $by = null): void
    {
        $this->bell->later($this->deciders($page, $by), 'request_waiting', "bell.request_{$of}", ['name' => $name], ['of' => $of], "request-{$of}:{$id}");
    }

    // ── admins ──────────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function paymentToReview(OnlinePayment $p): void
    {
        $this->bell->later($this->admins(), 'payment_review', 'bell.payment_review', [], ['payment_id' => $p->id], "payment-review:{$p->id}");
    }

    /** once, when the stock falls to the reorder level or under it. @param int $before, $after, $level in hundredths */
    public function stock(InventoryItem $item, int $before, int $after, int $level): void
    {
        if ($before > $level && $after <= $level) $this->bell->later($this->admins(), 'stock_low', 'bell.stock_low', ['item' => $item->name], ['item_id' => $item->id], "stock-low:{$item->id}:" . now()->getTimestamp());
    }

    /** @param 'active'|'failed' $state; the check runs without a bound institution */
    public function domain(InstitutionDomain $d, string $state): void
    {
        if (!$i = Institution::find($d->institution_id)) return;
        Tenancy::as($i, fn () => $this->bell->later($this->admins(), 'domain_state', "bell.domain_{$state}", ['domain' => $d->domain], [], "domain:{$d->id}:{$state}:" . now()->getTimestamp()));
    }

    /** every admin but the new one, so also whoever did it: an account in wrong hands is noticed */
    public function adminAdded(User $new): void
    {
        $this->bell->later($this->admins($new->id), 'admin_new', 'bell.admin_new', ['name' => $new->name], [], "admin-new:{$new->id}");
    }

    /** the person who uploaded the file */
    public function importEnded(ImportJob $job): void
    {
        $done = $job->status === 'done';
        if ($job->created_by) $this->bell->later([(int) $job->created_by], 'import_finished', $done ? 'bell.import_done' : 'bell.import_failed', ['count' => (int) ($job->summary['ok'] ?? 0)], ['import_id' => $job->id], "import:{$job->id}:{$job->status}");
    }

    // ── one person's own access and account ─────────────────────────────────────────────────────────────────────────────────

    public function pagesChanged(User $u): void
    {
        [$slot, $at] = $this->slot();
        $this->bell->later([$u->id], 'access_changed', 'bell.pages_changed', [], [], "pages:{$u->id}:{$slot}", $at);
    }

    public function attendanceRight(int $userId, Batch $b, bool $given): void
    {
        $this->bell->later([$userId], 'access_changed', $given ? 'bell.attendance_given' : 'bell.attendance_taken', ['class' => $b->label()], [], "attendance-" . ($given ? "given" : "taken") . ":{$userId}:{$b->id}:" . now()->getTimestamp());
    }

    public function trainingCancelled(TeacherTraining $t): void
    {
        if ($to = $t->teacher?->user_id) $this->bell->later([(int) $to], 'cpd_cancelled', 'bell.cpd_cancelled', ['title' => $t->title ?: $t->program?->title], [], "cpd-cancelled:{$t->id}");
    }

    /**
     * The owner of the account; people of the platform have no bell of an institution. A lock is told once a day, so somebody who keeps
     * trying passwords cannot fill the bell.
     *
     * @param 'locked'|'password'|'phone'|'email' $what
     */
    public function account(User $u, string $what): void
    {
        $i = Tenancy::current();
        if (!$i || (int) $u->institution_id !== (int) $i->id) return;
        $this->bell->later([$u->id], 'account_security', "bell.account_{$what}", [], [], "account-{$what}:{$u->id}:" . ($what === 'locked' ? today()->toDateString() : now()->getTimestamp()));
    }
}
