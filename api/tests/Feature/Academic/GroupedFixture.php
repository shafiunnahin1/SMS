<?php

namespace Tests\Feature\Academic;

use App\Models\AcademicGroup;
use App\Support\Tenancy;

// D296: the exam fixture's Class 10 with groups - section A = science, B = humanities, Physics = a science subject
trait GroupedFixture
{
    /** Class 10 with groups: section A = science, B = humanities; Physics = a science subject */
    protected function grouped(string $slug): array
    {
        $s = $this->school($slug);
        Tenancy::as($s['i'], function () use (&$s) {
            app(\App\Services\Academic\AcademicGroupService::class)->ensureDefaults();
            $g = AcademicGroup::pluck('id', 'code');
            $s['sci'] = $g['science']; $s['hum'] = $g['humanities'];
            $s['p']->forceFill(['has_groups' => true])->save();
            $s['a']->forceFill(['group_id' => $s['sci']])->save();
            $s['b']->forceFill(['group_id' => $s['hum']])->save();
            $s['physics']->forceFill(['group_id' => $s['sci']])->save();
        });
        return $s;
    }

}
