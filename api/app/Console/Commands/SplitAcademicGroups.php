<?php

namespace App\Console\Commands;

use App\Models\{AcademicGroup, Batch, Program};
use App\Services\Academic\AcademicGroupService;
use App\Support\Tenancy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

// D296 (6): sections named after a group ("বিজ্ঞান", "Science A") get that group and keep only the rest of the name.
// Dry-run by default (prints the list); --apply changes batches only - enrollments, rolls and fees are never touched.
// A section of an old per-group class ("Class 10 বিজ্ঞান", programs.group_name) gets the class's group too.
class SplitAcademicGroups extends Command
{
    protected $signature = 'academic:split-groups {--apply : change the rows (default: only list them)} {--institution= : one institution id}';
    protected $description = 'D296: move group words out of section names into the section group (dry-run unless --apply)';

    public function handle(AcademicGroupService $groups): int
    {
        $apply = (bool) $this->option('apply');
        $only = $this->option('institution');
        $rows = [];
        Tenancy::each(function ($inst) use ($groups, $apply, $only, &$rows) {
            if ($only && (int) $only !== $inst->id) return;
            $plan = $this->plan($groups);
            foreach ($plan as $p) $rows[] = [$inst->id, $p['batch']->id, $p['from'], $p['group'], $p['to'] === '' ? '(ফাঁকা)' : $p['to'], $p['clash'] ? 'থামানো: একই নাম আগে আছে' : ''];
            if ($apply && $plan) DB::transaction(function () use ($plan) {
                foreach ($plan as $p) {
                    if ($p['clash']) continue;
                    $p['batch']->forceFill(['group_id' => $p['group_id'], 'name' => $p['to']])->save();
                    if (!$p['program']->has_groups) $p['program']->forceFill(['has_groups' => true])->save();
                }
            });
        });
        $this->table(['প্রতিষ্ঠান', 'শাখা id', 'আগের নাম', 'গ্রুপ', 'নতুন নাম', 'মন্তব্য'], $rows);
        $this->info(($apply ? 'প্রয়োগ হয়েছে: ' : 'শুধু তালিকা (কিছু বদলায়নি): ') . count(array_filter($rows, fn ($r) => $r[5] === '')) . 'টি শাখা');
        if (!$apply && $rows) $this->line('ঠিক থাকলে আবার চালান --apply দিয়ে।');
        return self::SUCCESS;
    }

    /** @return array<int, array{batch:Batch, program:Program, from:string, group:string, group_id:int, to:string, clash:bool}> */
    private function plan(AcademicGroupService $groups): array
    {
        $byCode = null;
        $out = [];
        $taken = [];
        $batches = Batch::with('program')->whereNull('group_id')->orderBy('id')->get();
        foreach ($batches as $b) {
            $code = null; $rest = $b->name;
            if ($split = AcademicGroupService::splitName($b->name)) [$code, $rest] = $split;
            elseif (in_array($b->program?->group_name, ['science', 'business', 'humanities'], true)) $code = $b->program->group_name;
            if (!$code) continue;
            $byCode ??= (function () use ($groups) { $groups->ensureDefaults(); return AcademicGroup::whereNotNull('code')->get()->keyBy('code'); })();
            $g = $byCode[$code] ?? null;
            if (!$g) continue;
            $key = $b->program_id . '|' . $g->id . '|' . $rest;
            $clash = isset($taken[$key]) || Batch::where('program_id', $b->program_id)->where('group_id', $g->id)->where('name', $rest)->exists();
            $taken[$key] = true;
            $out[] = ['batch' => $b, 'program' => $b->program, 'from' => $b->name, 'group' => $g->name, 'group_id' => $g->id, 'to' => $rest, 'clash' => $clash];
        }
        return $out;
    }
}
