<?php

namespace Tests\Feature\Notifications;

use App\Jobs\SendCentralBellJob;
use App\Models\{AuditLog, QbChapter, QbConcept, QbSubject, QbTopic, QbWriterWallet, User};
use App\Services\Notifications\CentralAnnouncer;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D365 BELL.3: the bell of the central host. Only the platform's own people, each the own rows; no amount, account or reason in the words;
// a repeat adds nothing; an institution's people never see any of it.
class CentralBellTest extends TestCase
{
    use RefreshDatabase;

    private string $central;
    private User $super;
    private User $super2;
    private User $writer;
    private User $other;
    private User $moderator;
    private int $topic;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-15 10:00:00');
        Queue::fake();
        $this->central = 'admin.' . config('tenancy.base_domain');
        [$this->super, $this->super2, $this->writer, $this->other, $this->moderator] = array_map(fn ($r) => User::create(['institution_id' => null, 'name' => "N{$r[1]}", 'role' => $r[0],
            'phone' => "0170000009{$r[1]}", 'password' => 'Platform-pass-26', 'is_active' => true]), [['super_admin', 1], ['super_admin', 2], ['content_writer', 3], ['content_writer', 4], ['content_moderator', 5]]);
        $subject = QbSubject::create(['name_bn' => 'পদার্থ', 'name_en' => 'Physics']);
        $chapter = QbChapter::create(['qb_subject_id' => $subject->id, 'name_bn' => 'গতি', 'name_en' => 'Motion']);
        $this->topic = QbTopic::create(['qb_chapter_id' => $chapter->id, 'name_bn' => 'বেগ', 'name_en' => 'Velocity'])->id;
    }

    /** every queued job, twice: a repeat must add nothing */
    private function work(): void
    {
        foreach ([1, 2] as $_) foreach (Queue::pushed(SendCentralBellJob::class) as $job) $this->app->call([$job, 'handle']);
    }

    /** @return string[] "type | body" */
    private function bell(User $u): array
    {
        return $u->fresh()->notifications()->get()->map(fn ($n) => $n->data['type'] . ' | ' . $n->data['body'])->sort()->values()->all();
    }

    private function concept(): int
    {
        return $this->api('POST', $this->central, 'writer/concepts', $this->writer, ['qb_topic_id' => $this->topic, 'title_bn' => 'বেগ কী', 'body_text' => 'বেগ'])->assertCreated()->json('data.id');
    }

    public function test_content_waiting_goes_to_moderators_together_and_the_decision_to_its_writer(): void
    {
        [$a, $b, $c] = [$this->concept(), $this->concept(), $this->concept()];
        foreach ([$a, $b, $c] as $id) $this->api('POST', $this->central, "writer/concepts/{$id}/submit", $this->writer)->assertOk();
        Queue::assertPushed(SendCentralBellJob::class, 1);
        $this->assertEquals(intdiv(now()->timestamp, 14400) * 14400 + 14400, Queue::pushed(SendCentralBellJob::class)[0]->delay->getTimestamp());
        foreach ([$a, $b] as $id) $this->api('POST', $this->central, "writer/concepts/{$id}/publish", $this->moderator)->assertOk();
        $this->api('POST', $this->central, "writer/concepts/{$c}/reject", $this->moderator, ['reason' => 'SECRET-REASON'])->assertOk();
        $this->work();
        $this->assertSame(['qb_waiting | যাচাইয়ের জন্য নতুন কনসেপ্ট জমা হয়েছে।'], $this->bell($this->moderator));
        $this->assertSame(['qb_reviewed | আপনার পাঠানো কনসেপ্ট প্রকাশিত হয়েছে।', 'qb_reviewed | আপনার পাঠানো কনসেপ্ট ফেরত এসেছে। কারণ দেখে ঠিক করে আবার পাঠান।'], $this->bell($this->writer));
        $this->assertSame([[], [], []], array_map(fn ($u) => $this->bell($u), [$this->other, $this->super, $this->super2]));
        // hours later it is new again
        $this->travel(5)->hours();
        $this->api('POST', $this->central, "writer/concepts/{$c}/submit", $this->writer)->assertOk();
        $this->work();
        $this->assertCount(2, $this->bell($this->moderator));
        // one's own item, published by oneself, is no news
        $own = QbConcept::create(['qb_topic_id' => $this->topic, 'title_bn' => 'x', 'body_text' => 'x', 'status' => 'review', 'created_by' => $this->super->id]);
        $this->api('POST', $this->central, "writer/concepts/{$own->id}/publish", $this->super)->assertOk();
        $this->work();
        $this->assertSame([], $this->bell($this->super));
    }

    public function test_an_import_of_many_questions_is_one_message(): void
    {
        foreach (range(1, 30) as $n) AuditLog::create(['institution_id' => null, 'user_id' => $this->writer->id, 'action' => 'qb.import.submitted', 'model' => 'QbQuestion', 'model_id' => $n]);
        Queue::assertPushed(SendCentralBellJob::class, 1);
        $this->work();
        $this->assertSame(['qb_waiting | যাচাইয়ের জন্য নতুন প্রশ্ন জমা হয়েছে।'], $this->bell($this->moderator));
    }

    public function test_withdrawals_rates_and_the_account_of_a_writer(): void
    {
        QbWriterWallet::create(['writer_user_id' => $this->writer->id, 'balance' => '900.00', 'held' => '0.00']);
        $ids = array_map(fn ($amount) => $this->api('POST', $this->central, 'writer/withdrawals', $this->writer, ['amount' => $amount, 'payout_method' => 'bkash', 'payout_account' => '01812345678'])->assertCreated()->json('data.id'), ['321', '123']);
        $this->api('POST', $this->central, "super/qb/withdrawals/{$ids[0]}/pay", $this->super, ['bank_transaction_id' => 'TRX-77'])->assertOk();
        $this->api('POST', $this->central, "super/qb/withdrawals/{$ids[1]}/reject", $this->super, ['note' => 'SECRET-REASON'])->assertOk();
        $this->api('PUT', $this->central, 'super/qb/writer-settings', $this->super, ['share_percent' => '41', 'min_withdrawal' => '50'])->assertOk();
        $this->api('PATCH', $this->central, "super/qb/writers/{$this->writer->id}", $this->super, ['name' => 'New'])->assertOk();
        $this->work();
        $mine = ['qb_account | আপনার অ্যাকাউন্টের তথ্য বদলানো হয়েছে।', 'qb_rates | লেখকের ভাগ বা টাকা তোলার সর্বনিম্ন সীমা বদলেছে।',
            'qb_withdrawal | আপনার টাকা তোলার আবেদন নামঞ্জুর হয়েছে।', 'qb_withdrawal | আপনার টাকা তোলার আবেদনের টাকা পাঠানো হয়েছে।'];
        $this->assertEqualsCanonicalizing($mine, $this->bell($this->writer));
        $this->assertSame([$mine[1]], $this->bell($this->other));
        $this->assertSame(array_fill(0, 2, 'qb_withdrawal_new | N3 টাকা তোলার আবেদন করেছেন।'), $this->bell($this->super));
        $this->assertSame([], $this->bell($this->moderator));
        $all = \DB::table('notifications')->pluck('data')->implode(' ');
        foreach (['321', '123', '01812345678', 'TRX-77', 'SECRET-REASON'] as $never) $this->assertStringNotContainsString($never, $all);
    }

    public function test_what_the_super_admin_hears_of_the_institutions(): void
    {
        $i = $this->makeInstitution('bell-c');
        $admin = $this->makeUser($i, 'admin');
        Tenancy::as($i, function () use ($i, $admin) {
            foreach (['institution.created', 'wallet.recharge_requested', 'online_payment.needs_review', 'admin.handover.created'] as $n => $action) {
                AuditLog::create(['institution_id' => $i->id, 'user_id' => $n ? $admin->id : $this->super->id, 'action' => $action, 'model' => 'X', 'model_id' => $i->id, 'new_data' => ['reason' => 'SECRET-REASON']]);
            }
        });
        $this->api('POST', $this->hostOf($i), 'support/tickets', $admin, ['subject' => 'PRIVATE-SUBJECT', 'category' => 'sms', 'priority' => 'low', 'body' => 'Nothing went out'])->assertCreated();
        $this->work();
        $types = fn (User $u) => array_map(fn ($r) => explode(' | ', $r)[0], $this->bell($u));
        $this->assertSame(['admin_changed', 'institution_new', 'payment_review', 'support_new', 'wallet_request'], $types($this->super2));
        $this->assertSame(['admin_changed', 'payment_review', 'support_new', 'wallet_request'], $types($this->super), 'not the institution they made');
        foreach ($this->bell($this->super2) as $row) $this->assertStringContainsString($i->name, $row);
        $this->assertStringNotContainsString('SECRET-REASON', implode($this->bell($this->super2)));
        $this->assertStringNotContainsString('PRIVATE-SUBJECT', implode($this->bell($this->super2)));
        $this->assertSame([[], [], []], array_map(fn ($u) => $this->bell($u), [$this->writer, $this->moderator, $admin]));
    }

    public function test_only_active_people_of_the_platform_and_a_failure_never_stops_the_work(): void
    {
        $admin = $this->makeUser($this->makeInstitution('bell-d'), 'admin');
        $this->other->forceFill(['is_active' => false])->save();
        app(CentralAnnouncer::class)->tell([$admin->id, $this->other->id, $this->writer->id], 'qb_rates', 'bell.central_rates', [], [], 'k');
        $this->assertSame([0, 0, 1], array_map(fn ($u) => $u->fresh()->notifications()->count(), [$admin, $this->other, $this->writer]));
        \Illuminate\Support\Facades\Cache::partialMock()->shouldReceive('add')->andThrow(new \RuntimeException('cache is down'));
        $id = QbConcept::create(['qb_topic_id' => $this->topic, 'title_bn' => 'x', 'body_text' => 'x', 'status' => 'review', 'created_by' => $this->writer->id])->id;
        AuditLog::create(['institution_id' => null, 'user_id' => $this->moderator->id, 'action' => 'qb.concept.published', 'model' => 'QbConcept', 'model_id' => $id]);
        $this->assertSame(1, AuditLog::anyInstitution()->where('action', 'qb.concept.published')->count());   // guard:allow(tenant-scope) a platform row
    }

    public function test_the_address_shows_only_ones_own_rows_and_only_on_the_central_host(): void
    {
        $tell = fn (User $u, string $k) => app(CentralAnnouncer::class)->tell([$u->id], 'qb_rates', 'bell.central_rates', [], [], $k);
        $tell($this->writer, 'a'); $tell($this->writer, 'b'); $tell($this->super, 'c');
        $rows = $this->api('GET', $this->central, 'writer/notifications', $this->writer)->assertOk()->assertJsonPath('meta.unread', 2)->json('data');
        $this->assertCount(2, $rows);
        $foreign = $this->super->notifications()->first()->id;
        $this->api('PATCH', $this->central, "writer/notifications/{$foreign}/read", $this->writer)->assertNotFound();
        $this->api('PATCH', $this->central, "writer/notifications/{$rows[0]['id']}/read", $this->writer)->assertOk();
        $this->api('PATCH', $this->central, 'writer/notifications/read-all', $this->writer)->assertOk();
        $this->assertSame([0, 1], [$this->writer->fresh()->unreadNotifications()->count(), $this->super->fresh()->unreadNotifications()->count()]);
        $this->api('GET', $this->central, 'writer/notifications', $this->super)->assertOk()->assertJsonPath('meta.unread', 1);
        $i = $this->makeInstitution('bell-e');
        $this->assertContains($this->api('GET', $this->hostOf($i), 'writer/notifications', $this->makeUser($i, 'admin'))->status(), [401, 403, 404]);
    }

    public function test_every_text_exists_in_both_languages(): void
    {
        foreach (['bn', 'en'] as $loc) {
            $keys = array_filter(array_keys(require lang_path("{$loc}/bell.php")), fn ($k) => str_starts_with($k, 'central_'));
            $of[$loc] = array_values($keys);
            foreach ($keys as $k) if (str_ends_with($k, '_title')) $this->assertContains(substr($k, 0, -5) . 'body', $keys);
        }
        $this->assertSame($of['bn'], $of['en']);
        $this->assertCount(38, $of['bn']);
    }
}
