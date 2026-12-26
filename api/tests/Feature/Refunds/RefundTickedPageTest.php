<?php

namespace Tests\Feature\Refunds;

use App\Models\{FeePayment, FeeRefund, User};
use App\Support\Tenancy;
use Tests\Feature\Access\PanelRequests;

// D359 PGR.1: the refunds page ticked is the admin's page - approve and reject too - but never for a refund they asked for themselves
class RefundTickedPageTest extends RefundTestCase
{
    use PanelRequests;

    public function test_a_ticked_person_approves_others_refunds_and_never_their_own(): void
    {
        [$i, $admin] = $this->tenant();
        $h = $this->hostOf($i);
        $line = $this->fee($i, '100.00');
        foreach (['teacher', 'accountant', 'institution_staff'] as $role) {
            $u = $this->tick($this->makeUser($i, $role), ['refunds' => 'edit']);
            $own = $this->panel('POST', $h, 'fee-refunds', $u, $this->payload($line, '10.00'))->assertCreated()->json('data.id');
            $this->panel('POST', $h, "fee-refunds/{$own}/approve", $u)->assertForbidden();   // one admin in the school: the exception is the admin's
            $theirs = $this->requestRefund($i, $admin, $this->payload($line, '10.00'));
            $this->panel('POST', $h, "fee-refunds/{$theirs}/approve", $u)->assertOk()->assertJsonPath('data.status', 'approved');
            $this->panel('POST', $h, "fee-refunds/{$theirs}/process", $u)->assertOk()->assertJsonPath('data.status', 'processed');
            $this->move($i, $admin, $own, 'reject')->assertOk();
            Tenancy::as($i, fn () => $this->assertSame($u->id, (int) FeeRefund::whereNotNull('approved_by')->where('status', 'processed')->orderByDesc('id')->value('approved_by')));
            $this->tick($u, ['refunds' => 'view']);
            $this->panel('GET', $h, 'fee-refunds', $u)->assertOk();
            $this->panel('POST', $h, "fee-refunds/{$own}/approve", $u)->assertForbidden();
            $this->tick($u, []);
            $this->panel('POST', $h, "fee-refunds/{$own}/approve", $u)->assertForbidden();
            $this->assertSame($role, User::find($u->id)->role);
        }
        Tenancy::as($i, fn () => $this->assertSame(3, FeePayment::whereNotNull('reverses_id')->count()));
        // the sole admin's own exception is as it was
        $mine = $this->requestRefund($i, $admin, $this->payload($line, '10.00'));
        $this->move($i, $admin, $mine, 'approve')->assertOk();
    }
}
