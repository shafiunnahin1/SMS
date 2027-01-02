<?php

namespace Tests\Feature\Academic;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Exams\ExamFixture;
use Tests\TestCase;

// D318 AFL.1: the student list filters by the present address (district > upazila > union > village > area), and each
// level's dropdown lists the values already stored under the levels picked above.
class StudentAddressFilterTest extends TestCase
{
    use RefreshDatabase, ExamFixture;

    public function test_address_filter_and_options(): void
    {
        $s = $this->school('afl');
        $h = $s['host'];
        $add = fn ($name, $addr) => $this->api('POST', $h, 'students', $s['admin'], ['name' => $name, 'gender' => 'male', 'religion' => 'islam',
            'batch_id' => $s['a']->id, 'present_address' => $addr])->assertCreated();
        $add('A', ['district' => 'Brahmanbaria', 'upazila' => 'Bancharampur', 'village' => 'Rupshdi']);
        $add('B', ['district' => 'Brahmanbaria', 'upazila' => 'Nabinagar']);
        $add('C', ['district' => 'Comilla', 'upazila' => 'Homna']);
        $names = fn ($q) => collect($this->api('GET', $h, 'students?' . http_build_query($q), $s['admin'])->assertOk()->json('data'))->pluck('name')->sort()->values()->all();

        $this->assertSame(['A', 'B'], $names(['addr' => ['district' => 'Brahmanbaria']]));
        $this->assertSame(['A'], $names(['addr' => ['district' => 'Brahmanbaria', 'upazila' => 'Bancharampur', 'village' => 'Rupshdi']]));
        $this->assertSame([], $names(['addr' => ['district' => 'Comilla', 'upazila' => 'Bancharampur']]));
        $this->api('GET', $h, 'students?' . http_build_query(['addr' => ['house' => 'x']]), $s['admin'])->assertStatus(422);

        $opt = fn ($q, $u = null) => $this->api('GET', $h, 'students/address-options?' . http_build_query($q), $u ?? $s['admin']);
        $this->assertSame(['Brahmanbaria', 'Comilla'], $opt(['level' => 'district'])->assertOk()->json('data'));
        $this->assertSame(['Bancharampur', 'Nabinagar'], $opt(['level' => 'upazila', 'addr' => ['district' => 'Brahmanbaria']])->json('data'));
        $this->assertSame(['Rupshdi'], $opt(['level' => 'village', 'addr' => ['district' => 'Brahmanbaria']])->json('data'));
        $this->assertSame(['Bancharampur', 'Homna', 'Nabinagar'], $opt(['level' => 'upazila', 'addr' => ['village' => 'ignored-below']])->json('data'));
        $opt(['level' => 'house'])->assertStatus(422);
        $this->assertSame(['Brahmanbaria', 'Comilla'], $opt(['level' => 'district'], $s['karimUser'])->assertOk()->json('data'));   // a teacher lists students too
    }
}
