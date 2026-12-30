<?php
namespace Tests\Feature\Hr;

use App\Models\AuditLog;
use Illuminate\Validation\ValidationException;

class LeaveBalanceTest extends LeaveTestCase
{
    public function test_cross_year_cap_override_snapshot_and_cancellation_balance(): void
    {
        [$i,$admin,$staff,$type] = $this->setupHr(); $type->update(['max_days_per_year'=>1]);
        $leave=$this->service()->create($this->input($staff,$type,'2026-12-31','2027-01-01'),$admin);
        $this->service()->transition($leave->id,'approve',[],$admin);
        $this->assertSame(1,$this->service()->consumed(null,$staff->id,$type->id,2026));
        $this->assertSame(1,$this->service()->consumed(null,$staff->id,$type->id,2027));
        $extra=$this->service()->create($this->input($staff,$type,'2027-01-02','2027-01-02')+['override'=>true,'override_reason'=>'Exceptional'],$admin);
        $this->service()->transition($extra->id,'approve',['override'=>true,'override_reason'=>'Exceptional'],$admin);
        $this->assertSame(2,$this->service()->consumed(null,$staff->id,$type->id,2027));
        $this->assertTrue(AuditLog::where('action','leave.approved')->where('model_id',$extra->id)->first()->new_data['override']);
        $this->service()->transition($extra->id,'cancel',['reason'=>'No longer needed'],$admin);
        $this->assertSame(1,$this->service()->consumed(null,$staff->id,$type->id,2027));
    }
    public function test_approval_rechecks_cap_and_rolls_back_when_other_pending_request_was_approved(): void
    {
        [$i,$admin,$staff,$type]=$this->setupHr();$type->update(['max_days_per_year'=>1]);
        $a=$this->service()->create($this->input($staff,$type),$admin);
        $b=$this->service()->create($this->input($staff,$type,'2026-10-21','2026-10-21'),$admin);
        $this->service()->transition($a->id,'approve',[],$admin);
        try { $this->service()->transition($b->id,'approve',[],$admin); $this->fail('Expected cap validation'); }
        catch (ValidationException $e) { $this->assertArrayHasKey('leave_type_id',$e->errors()); }
        $this->assertSame('pending',$b->fresh()->status);
    }

    public function test_the_days_allowed_used_left_and_waiting_are_shown_to_the_approver_and_the_teachers_own(): void
    {
        $this->travelTo('2026-10-01 09:00:00');
        [$i,$admin,$staff,$type]=$this->setupHr();$type->update(['name'=>'Casual','max_days_per_year'=>5]);[$teacher]=$this->teacher($i);$h=$this->hostOf($i);
        $ask=fn(string $from,string $to,array $more=[])=>$this->api('POST',$h,'teacher/leave',$teacher,$more+['leave_type_id'=>$type->id,'from_date'=>$from,'to_date'=>$to])->assertCreated()->json('data.id');
        $used=$ask('2026-10-20','2026-10-21');
        $this->api('PATCH',$h,"hr/leaves/{$used}/approve",$admin)->assertOk();
        $ask('2026-12-31','2027-01-01');                                                       // waits, one day in each year
        $ask('2026-11-10','2026-11-10',['draft'=>true]);                                       // a draft counts nowhere
        $row=fn(int $year,int $u,int $p)=>['leave_type_id'=>$type->id,'name'=>'Casual','year'=>$year,'allowed'=>5,'used'=>$u,'remaining'=>5-$u,'pending'=>$p];
        $this->api('GET',$h,'teacher/leave',$teacher)->assertOk()->assertJsonPath('balance',[$row(2026,2,1)]);
        $this->api('GET',$h,"hr/leaves/balance?type=teacher&id={$teacher->id}",$admin)->assertOk()->assertJsonPath('data',[$row(2026,2,1)]);
        $this->api('GET',$h,"hr/leaves/balance?type=teacher&id={$teacher->id}&year=2027",$admin)->assertOk()->assertJsonPath('data',[$row(2027,0,1)]);
        $this->api('GET',$h,"hr/leaves/balance?type=staff&id={$staff->id}",$admin)->assertOk()->assertJsonPath('data',[$row(2026,0,0)]);
        $this->api('GET',$h,"hr/leaves/balance?type=staff&id={$staff->id}",$teacher)->assertForbidden();   // nobody else's

        // an old approval without a record of its days: the own page opens, without the table
        \App\Support\Tenancy::as($i,fn()=>AuditLog::where('model','LeaveApplication')->where('model_id',$used)->delete());
        $this->api('GET',$h,'teacher/leave',$teacher)->assertOk()->assertJsonPath('balance',null)->assertJsonCount(3,'data');
    }
}
