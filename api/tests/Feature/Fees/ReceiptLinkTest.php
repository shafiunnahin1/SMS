<?php

namespace Tests\Feature\Fees;

use App\Models\{Batch, FeeCategory, FeePayment, FeeReceiptLink, Program, Student};
use App\Services\EnrollmentService;
use App\Support\Tenancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// D324 FEE.4: the receipt's QR opens the same receipt, view only, without login, at /r/{long random code} (never the receipt no),
// never indexed; a wrong code, another institution's code or a switched-off page is a 404; old receipts are unchanged. Synthetic data.
class ReceiptLinkTest extends TestCase
{
    use RefreshDatabase;

    private function school(string $slug): array
    {
        Queue::fake();
        $i = $this->makeInstitution($slug, 'school');
        $student = Tenancy::as($i, function () use ($slug) {
            FeeCategory::create(['name' => 'সেশন ফি', 'amount' => 1500, 'frequency' => 'once']);
            $b = Batch::create(['program_id' => Program::create(['name' => '৬ষ্ঠ'])->id, 'name' => 'ক']);
            $s = Student::create(['student_id' => 'S-' . strtoupper($slug), 'guardian_phone' => '01700000000', 'gender' => 'male']);
            app(EnrollmentService::class)->enroll($s, $b, ['enrolled_at' => '2026-01-05']);
            return $s;
        });
        $admin = $this->makeUser($i, 'admin');
        $host = $this->hostOf($i);
        $key = $this->api('GET', $host, "fees/dues?student_id={$student->id}", $admin)->json('data.lines.0.key');
        $r = $this->api('POST', $host, 'fees/collect', $admin, ['student_id' => $student->id, 'payment_method' => 'cash', 'keys' => [$key], 'paid' => '500', 'discount' => '200'])
            ->assertCreated()->json('data');
        return [$i, $admin, $host, $r];
    }

    public function test_the_qr_link_opens_only_its_own_receipt_and_can_be_switched_off(): void
    {
        $this->travelTo('2026-03-10 10:00:00');
        [$i, $admin, $host, $r] = $this->school('fee4a');
        [$j, $adminB, $hostB, $rB] = $this->school('fee4b');

        $json = $this->api('GET', $host, "fees/receipt/{$r['id']}?format=json", $admin)->assertOk()->json('data');
        $this->assertMatchesRegularExpression('#^https?://[^/]+/r/[A-Za-z0-9]{48}$#', $json['qr_url']);
        $this->assertStringNotContainsString($r['receipt_no'], $json['qr_url']);
        $this->assertArrayHasKey('logo', $json['institution']);
        $code = substr($json['qr_url'], -48);
        // the same code every time (one per receipt)
        $this->assertSame($json['qr_url'], $this->api('GET', $host, "fees/receipt/{$r['id']}?format=json", $admin)->json('data.qr_url'));
        Tenancy::as($i, fn () => $this->assertSame(1, FeeReceiptLink::count()));

        // no login: the same receipt, view only, never indexed; no internal ids
        $page = $this->api('GET', $host, "public/fee-receipts/{$code}")->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');
        $this->assertSame([$r['receipt_no'], '1500.00', '200.00', '500.00', '800.00'], [$page->json('data.receipt_no'), $page->json('data.dues_total'), $page->json('data.discount_total'),
            $page->json('data.total'), $page->json('data.balance')]);
        $this->assertNull($page->json('data.id'));
        $this->assertNull($page->json('data.student.id'));

        // a wrong code, the code on another institution's host, a receipt no in place of the code: 404
        $this->api('GET', $host, 'public/fee-receipts/' . str_repeat('a', 48))->assertNotFound();
        $this->api('GET', $hostB, "public/fee-receipts/{$code}")->assertNotFound();
        $this->api('GET', $host, "public/fee-receipts/{$r['receipt_no']}")->assertNotFound();

        // switched off: 404, and the QR goes back to the parent's fee page; switched on again: the same link works
        $general = $this->api('GET', $host, 'admin/settings/general', $admin)->assertOk()->json('data');
        $this->assertTrue($general['fees']['receipt_page']);
        $fees = $general['fees'];
        $this->api('PUT', $host, 'admin/settings/general', $admin, ['fees' => ['receipt_page' => false] + $fees])->assertOk()->assertJsonPath('data.fees.receipt_page', false);
        $this->api('GET', $host, "public/fee-receipts/{$code}")->assertNotFound();
        $this->assertStringContainsString('/parent/fees?receipt=', $this->api('GET', $host, "fees/receipt/{$r['id']}?format=json", $admin)->json('data.qr_url'));
        $this->api('PUT', $host, 'admin/settings/general', $admin, ['fees' => ['receipt_page' => true] + $fees])->assertOk();
        $this->api('GET', $host, "public/fee-receipts/{$code}")->assertOk();

        // D325 RCT.1: the receipt's footer line, set in general settings (at most 200 characters), comes with the receipt
        $this->api('PUT', $host, 'admin/settings/general', $admin, ['fees' => ['receipt_footer' => str_repeat('x', 201)] + $fees])->assertStatus(422);
        $this->api('PUT', $host, 'admin/settings/general', $admin, ['fees' => ['receipt_footer' => 'Fixture slogan'] + $fees])->assertOk()->assertJsonPath('data.fees.receipt_footer', 'Fixture slogan');
        $this->assertSame('Fixture slogan', $this->api('GET', $host, "fees/receipt/{$r['id']}?format=json", $admin)->json('data.footer'));

        // the receipt's own rows are never touched by a link (D32); the other institution keeps its own
        Tenancy::as($i, fn () => $this->assertSame([['500.00', 'partial']], FeePayment::where('receipt_no', $r['receipt_no'])->get(['paid_amount', 'status'])->map(fn ($p) => [(string) $p->paid_amount, $p->status])->all()));
        Tenancy::as($j, fn () => $this->assertSame(0, FeeReceiptLink::count()));
    }
}
