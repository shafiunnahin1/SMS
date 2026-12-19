<?php

namespace Tests\Feature\Fees;

use App\Models\FeeCategory;
use App\Support\{AdminPages, Tenancy};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D325 RCT.2: the receipts page - every receipt, searched by receipt no, the student's ID or name, and by date; a person the admin
// gave the "receipts" page can list and open receipts; without it, 403. Synthetic data only.
class ReceiptsPageTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_receipts_are_searched_and_opened_with_the_receipts_grant(): void
    {
        Queue::fake();
        $s = $this->school('rctpage');
        $h = $s['host'];
        $this->assertContains('receipts', AdminPages::keys());
        $student = $s['mine'];
        Tenancy::as($s['i'], fn () => FeeCategory::create(['name' => 'Fixture fee', 'amount' => 300, 'frequency' => 'once']));
        $keys = array_column($this->api('GET', $h, "fees/dues?student_id={$student->id}", $s['admin'])->json('data.lines'), 'key');
        $r = $this->api('POST', $h, 'fees/collect', $s['admin'], ['student_id' => $student->id, 'payment_method' => 'cash', 'lines' => [['key' => $keys[0]]]])->assertCreated()->json('data');

        $find = fn ($q, $who = null) => $this->api('GET', $h, 'fees/payments?q=' . rawurlencode($q), $who ?? $s['admin']);
        $this->assertSame([$r['receipt_no']], array_column($find($r['receipt_no'])->assertOk()->json('data'), 'receipt_no'));
        $this->assertSame([$r['receipt_no']], array_column($find($student->student_id)->json('data'), 'receipt_no'));
        $this->assertSame([$r['receipt_no']], array_column($find($r['student']['name'])->json('data'), 'receipt_no'));
        $this->assertSame([], $find('no-such-receipt-xyz')->json('data'));
        $this->assertSame([], $find('%')->json('data'), 'a wildcard is searched as text');

        // a teacher: nothing without the page; with "receipts" the list and a receipt open
        $karim = $s['karimUser'];
        $panel = function ($path) use ($h, $karim) {
            $this->app['auth']->forgetGuards();
            return $this->json('GET', "http://{$h}/api/v1/{$path}", [], ['Authorization' => 'Bearer ' . $karim->createToken('t')->plainTextToken, 'X-Admin-Panel' => '1']);
        };
        $panel('fees/payments?q=' . rawurlencode($r['receipt_no']))->assertForbidden();
        $this->api('PUT', $h, "admin/users/{$karim->id}/page-grants", $s['admin'], ['pages' => ['receipts']])->assertOk();
        $this->assertSame([$r['receipt_no']], array_column($panel('fees/payments?q=' . rawurlencode($r['receipt_no']))->assertOk()->json('data'), 'receipt_no'));
        $panel("fees/receipt/{$r['id']}?format=json")->assertOk()->assertJsonPath('data.receipt_no', $r['receipt_no']);
        $panel('fees/dues?student_id=' . $student->id)->assertForbidden();   // the receipts page opens no other fee page
    }
}
