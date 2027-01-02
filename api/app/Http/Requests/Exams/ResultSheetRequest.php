<?php

namespace App\Http\Requests\Exams;

use App\Models\Exam;
use App\Support\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// D197 AAD.2 (academics-advanced.md section 1.2, the closed `rule` schema): weights add up to exactly 100; every exam is of the
// sheet's program (and its batch or the whole program); best_of <= the number of exams; no exam twice. A published sheet is
// never edited (the controller refuses before this runs).
// D343 FRR.1: a part may be an exam group (the class's exam in it) or several continuous groups (mean, or best n; weight 0 allowed);
// max_fail_subjects 0-5; tie_rule shared | last_main_then_roll.
class ResultSheetRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        $t = Tenancy::current()->id;
        $program = (int) $this->input('program_id');
        return [
            'program_id' => ['required', 'integer', Rule::exists('programs', 'id')->where('institution_id', $t)],
            'batch_id' => ['nullable', 'integer', Rule::exists('batches', 'id')->where('institution_id', $t)->where('program_id', $program)],
            'academic_year_id' => ['nullable', 'integer', Rule::exists('academic_years', 'id')->where('institution_id', $t)],
            'name' => 'required|string|max:100',
            'rule' => 'required|array:components,absent_policy,missing_subject_policy,pass_rule,pass_percent,use_gpa,optional_subject,max_fail_subjects,tie_rule',
            'rule.components' => 'required|array|min:1|max:12',
            'rule.components.*' => 'required|array:exam_id,best_of,of,weight,exam_group_id,groups',
            'rule.components.*.weight' => 'required|numeric|min:0|max:100',   // D343: 0 only for an exam-group part (checked below)
            'rule.components.*.exam_id' => 'nullable|required_without_all:rule.components.*.of,rule.components.*.exam_group_id,rule.components.*.groups|integer',
            'rule.components.*.of' => 'nullable|array|min:2|max:10',
            'rule.components.*.exam_group_id' => ['nullable', 'integer', Rule::exists('exam_groups', 'id')->where('institution_id', $t)],
            'rule.components.*.groups' => 'nullable|array|min:1|max:10',
            'rule.components.*.groups.*' => ['integer', Rule::exists('exam_groups', 'id')->where('institution_id', $t)],
            'rule.components.*.of.*' => 'integer',
            'rule.components.*.best_of' => 'nullable|required_with:rule.components.*.of|integer|min:1',
            'rule.max_fail_subjects' => 'nullable|integer|min:0|max:5',          // D343 FRR.1
            'rule.tie_rule' => ['nullable', Rule::in(['shared', 'last_main_then_roll'])],
            'rule.absent_policy' => ['required', Rule::in(['zero', 'exclude'])],
            'rule.missing_subject_policy' => ['required', Rule::in(['error', 'skip_redistribute'])],
            'rule.pass_rule' => ['required', Rule::in(['total_only', 'every_subject', 'every_subject_every_exam'])],
            'rule.pass_percent' => 'required|numeric|min:0|max:100',
            'rule.use_gpa' => 'nullable|boolean',
            'rule.optional_subject' => 'nullable|in:college_rule',
            'status' => 'prohibited', 'version' => 'prohibited', 'published_at' => 'prohibited', 'created_by' => 'prohibited',
        ];
    }

    public function withValidator(Validator $v): void
    {
        $v->after(function (Validator $v) {
            if ($v->errors()->isNotEmpty()) return;
            $components = $this->input('rule.components', []);
            $sum = array_sum(array_map(fn ($c) => (float) $c['weight'], $components));
            if (abs($sum - 100) > 0.001) $v->errors()->add('rule.components', __('errors.result_sheet_weights', ['sum' => $sum]));
            $ids = [];
            $program = (int) $this->input('program_id');
            $batchId = $this->input('batch_id') ? (int) $this->input('batch_id') : null;
            foreach ($components as $i => $c) {
                $kinds = count(array_filter([isset($c['exam_id']), isset($c['of']), isset($c['exam_group_id']), isset($c['groups'])]));
                if ($kinds !== 1) { $v->errors()->add("rule.components.$i", __('errors.result_sheet_part_kind')); continue; }
                if (isset($c['exam_group_id']) || isset($c['groups'])) {             // D343 FRR.1: the class's exam in each group
                    $groups = isset($c['groups']) ? array_map('intval', $c['groups']) : [(int) $c['exam_group_id']];
                    if (isset($c['groups']) && ($c['best_of'] ?? 0) > count($groups)) $v->errors()->add("rule.components.$i.best_of", __('errors.result_sheet_best_of'));
                    foreach ($groups as $g) {
                        $e = \App\Services\Exams\FinalResultService::groupExam($g, $program, $batchId, $this->input('academic_year_id') ? (int) $this->input('academic_year_id') : null);
                        if ($e === null) $v->errors()->add("rule.components.$i", __('errors.result_sheet_group_exam'));
                        else $ids[] = $e;
                    }
                    continue;
                }
                if ((float) $c['weight'] < 1) $v->errors()->add("rule.components.$i.weight", __('errors.result_sheet_zero_weight'));
                if (isset($c['of'])) {
                    if (($c['best_of'] ?? 0) > count($c['of'])) $v->errors()->add("rule.components.$i.best_of", __('errors.result_sheet_best_of'));
                    array_push($ids, ...array_map('intval', $c['of']));
                } else {
                    $ids[] = (int) $c['exam_id'];
                }
            }
            if ($v->errors()->isNotEmpty()) return;
            if (count($ids) !== count(array_unique($ids))) { $v->errors()->add('rule.components', __('errors.result_sheet_exam_twice')); return; }
            $batch = $this->input('batch_id');
            $ok = Exam::whereIn('id', $ids)->where('program_id', (int) $this->input('program_id'))
                ->where(fn ($q) => $q->whereNull('batch_id')->when($batch, fn ($w) => $w->orWhere('batch_id', $batch)))->count();
            if ($ok !== count($ids)) $v->errors()->add('rule.components', __('errors.result_sheet_exam_scope'));
        });
    }
}
