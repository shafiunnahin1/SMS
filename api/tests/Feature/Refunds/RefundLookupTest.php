<?php

namespace Tests\Feature\Refunds;

use App\Models\{FeeCategory, Student};
use App\Support\Tenancy;

// the request form shows whose receipt it is and which fee each line paid; nothing of another institution
class RefundLookupTest extends RefundTestCase
{
    public function test_the_lines_of_a_receipt_name_the_student_and_the_fee(): void
    {
        [$i, $admin] = $this->tenant('refund-a'); [$other, $otherAdmin] = $this->tenant('refund-b');
        $line = $this->fee($i, '100.00');
        $u = $this->makeUser($i, 'student');
        [$name, $category] = Tenancy::as($i, function () use ($line, $u) {
            Student::whereKey($line->student_id)->update(['user_id' => $u->id]);
            return [$u->name, FeeCategory::findOrFail($line->fee_category_id)->name];
        });
        $this->api('GET', $this->hostOf($i), 'fee-refunds/refundable?receipt_no=' . $line->receipt_no, $admin)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.student_name', $name)->assertJsonPath('data.0.category', $category)
            ->assertJsonPath('data.0.online', false)->assertJsonPath('data.0.refundable_amount', '100.00');
        $this->api('GET', $this->hostOf($other), 'fee-refunds/refundable?receipt_no=NO-SUCH', $otherAdmin)->assertNotFound();
    }
}
