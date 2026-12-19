<?php
namespace Tests\Feature\Hr;
use App\Models\{PayrollRun,SalaryAdjustment};
use Illuminate\Validation\ValidationException;

// D283 PRS.1: a supplementary run corrects a month whose regular run is already approved or paid. It carries only approved,
// not-yet-paid non-bonus adjustments (no salary, attendance, PF, tax or advance), never one another live run already holds.
class PayrollSupplementaryRunTest extends PayrollRunTestCase
{
    private function approvedRegular($admin,$accountant): PayrollRun
    {
        $run=$this->draft($accountant);$this->runs()->transition($accountant,$run->id,'review');
        return $this->runs()->transition($admin,$run->id,'approve');
    }

    public function test_the_kind_column_holds_supplementary(): void
    {
        [$i,$admin,$staff,$accountant]=$this->payroll();
        $this->approvedRegular($admin,$accountant);
        $run=$this->draft($accountant,'2026-10',['kind'=>'supplementary','label'=>'fix-1']);
        $this->assertSame('supplementary',PayrollRun::findOrFail($run->id)->kind);
    }

    public function test_it_is_refused_while_the_month_has_no_approved_or_paid_regular_run(): void
    {
        [$i,$admin,$staff,$accountant]=$this->payroll();
        foreach ([false,true] as $withDraft) {
            if ($withDraft) $this->draft($accountant);
            try{$this->draft($accountant,'2026-10',['kind'=>'supplementary']);$this->fail('expected 422');}
            catch(ValidationException $e){$this->assertArrayHasKey('kind',$e->errors());}
        }
        $this->assertSame(0,PayrollRun::where('kind','supplementary')->count());
    }

    public function test_it_carries_only_new_non_bonus_adjustments_and_no_salary(): void
    {
        [$i,$admin,$staff,$accountant]=$this->payroll();
        $regular=$this->approvedRegular($admin,$accountant);
        $arrear=SalaryAdjustment::factory()->create(['payee_id'=>$staff->id,'kind'=>'arrear','direction'=>'earning','amount'=>'1500.00','description'=>'missed','status'=>'approved','approved_by'=>$admin->id]);
        SalaryAdjustment::factory()->create(['payee_id'=>$staff->id,'kind'=>'bonus','amount'=>'9000.00','description'=>'Eid','status'=>'approved','approved_by'=>$admin->id]);
        $run=$this->draft($accountant,'2026-10',['kind'=>'supplementary']);
        $this->assertCount(1,$run->items);
        $item=$run->items->first();
        $this->assertSame(['1500.00','1500.00','0.00','0.00'],[$item->net,$item->total_earnings,$item->total_deductions,$item->tax]);
        $this->assertSame([['adjustment',$arrear->id]],array_map(fn($l)=>[$l['source'],$l['ref_id']],$item->breakdown));
        $this->assertSame('approved',$regular->fresh()->status,'the regular run is untouched');
    }

    public function test_an_adjustment_held_by_another_live_run_is_not_taken_twice(): void
    {
        [$i,$admin,$staff,$accountant]=$this->payroll();
        $this->approvedRegular($admin,$accountant);
        SalaryAdjustment::factory()->create(['payee_id'=>$staff->id,'kind'=>'arrear','direction'=>'earning','amount'=>'700.00','description'=>'a','status'=>'approved','approved_by'=>$admin->id]);
        $first=$this->draft($accountant,'2026-10',['kind'=>'supplementary','label'=>'one']);
        $this->assertCount(1,$first->items);
        $second=$this->draft($accountant,'2026-10',['kind'=>'supplementary','label'=>'two']);
        $this->assertCount(0,$second->items);
    }
}
