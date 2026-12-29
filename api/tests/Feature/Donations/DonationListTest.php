<?php
namespace Tests\Feature\Donations;
use App\Models\Donor;

// the list names the donor as the receipt does: also a removed donor, null for an anonymous gift
class DonationListTest extends DonationTestCase
{
    public function test_the_list_names_the_donor(): void
    {
        $f=$this->fund();$kept=Donor::create(['name'=>'Donor One','phone'=>'01700000001']);$gone=Donor::create(['name'=>'Donor Two','phone'=>'01700000002']);
        $a=$this->give($f,'10.00',['donor_id'=>$kept->id]);$b=$this->give($f,'20.00',['donor_id'=>$gone->id]);$this->give($f,'30.00');
        $gone->delete();
        $rows=$this->api('GET',$this->hostOf($this->i),'donations',$this->admin)->assertOk()->json('data');
        $this->assertSame([null,'Donor Two','Donor One'],array_column($rows,'donor_name'));
        $this->api('GET',$this->hostOf($this->i),"donations/{$b->id}",$this->admin)->assertOk()->assertJsonPath('data.donor_name','Donor Two');
        $this->assertSame($kept->id,$a->donor_id);
    }
}
