<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, SiteAchiever, SitePerson, SiteTestimonial, Student};
use App\Services\ConsentService;
use App\Support\PublicImage;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D286 WEB.1: the admin enters founders, committee members and former staff (consent confirmed), successful students (only with the
// guardian's written photo/publishing consent; removable at any time) and approves parent comments. Photos are re-encoded.
class SitePeopleController extends Controller
{
    // ---- people (founder | committee | former_staff) ----

    public function people()
    {
        return response()->json(['success' => true, 'data' => SitePerson::orderBy('kind')->orderBy('sort_order')->orderBy('id')->get()->map(fn ($p) => $this->person($p))->values()]);
    }

    public function storePerson(Request $request)
    {
        $v = $request->validate($this->personRules(true));
        $i = app('currentInstitution');
        $p = SitePerson::create(array_diff_key($v, ['photo' => 1]) + ['created_by' => $request->user()->id, 'is_public' => $v['is_public'] ?? true]);
        if ($request->hasFile('photo')) $p->update(['photo_path' => PublicImage::store($i->id, 'people', $request->file('photo'))]);
        AuditLog::record('site.person_added', $p, ['kind' => $p->kind]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->person($p->fresh())], 201);
    }

    public function updatePerson(Request $request, int $id)
    {
        $p = SitePerson::findOrFail($id);
        $v = $request->validate($this->personRules(false));
        $p->fill(array_diff_key($v, ['photo' => 1, 'remove_photo' => 1]));
        if ($request->hasFile('photo') || ($v['remove_photo'] ?? false)) {
            PublicImage::delete($p->photo_path);
            $p->photo_path = $request->hasFile('photo') ? PublicImage::store(app('currentInstitution')->id, 'people', $request->file('photo')) : null;
        }
        $p->save();
        AuditLog::record('site.person_updated', $p, ['changed' => array_keys($p->getChanges())]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->person($p->fresh())]);
    }

    public function destroyPerson(int $id)
    {
        $p = SitePerson::findOrFail($id);
        PublicImage::delete($p->photo_path);
        AuditLog::record('site.person_removed', $p, ['kind' => $p->kind]);
        $p->delete();
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    // ---- successful students ----

    public function achievers()
    {
        return response()->json(['success' => true, 'data' => SiteAchiever::orderByDesc('year')->orderBy('sort_order')->orderBy('id')->get()->map(fn ($a) => $this->achiever($a))->values()]);
    }

    public function storeAchiever(Request $request, ConsentService $consents)
    {
        $v = $request->validate($this->achieverRules(true));
        $i = app('currentInstitution');
        $student = isset($v['student_id']) ? Student::findOrFail($v['student_id']) : null;
        $a = SiteAchiever::create([
            'student_id' => $student?->id, 'name' => $v['name'], 'achievement' => $v['achievement'] ?? null, 'year' => $v['year'],
            ...self::result($v), 'sort_order' => $v['sort_order'] ?? 0, 'is_public' => $v['is_public'] ?? true,
            'consent_guardian' => $v['consent_guardian'] ?? null, 'recorded_by' => $request->user()->id, 'consent_at' => !empty($v['consent_guardian']) ? now() : null,
        ]);
        // a written consent, when given, is recorded on the student too (consents.type = photo, paper); D318: it is no longer required
        if ($student && !empty($v['consent_guardian'])) $consents->record($student, 'photo', 'paper', ['name' => $v['consent_guardian']], $request->user()->id);
        if ($request->hasFile('photo')) $a->update(['photo_path' => PublicImage::store($i->id, 'achievers', $request->file('photo'))]);
        AuditLog::record('site.achiever_added', $a, ['year' => $a->year]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->achiever($a->fresh())], 201);
    }

    public function updateAchiever(Request $request, int $id)
    {
        $a = SiteAchiever::findOrFail($id);
        $v = $request->validate($this->achieverRules(false));
        $a->fill(array_intersect_key($v, array_flip(['name', 'achievement', 'year', 'sort_order', 'is_public'])));
        if (array_key_exists('exam', $v)) $a->fill(self::result($v));   // D318: a result is replaced as a whole
        if ($a->exam === null && in_array($a->achievement, [null, ''], true)) throw \Illuminate\Validation\ValidationException::withMessages(['achievement' => __('validation.required', ['attribute' => 'achievement'])]);
        if ($request->hasFile('photo') || ($v['remove_photo'] ?? false)) {
            PublicImage::delete($a->photo_path);
            $a->photo_path = $request->hasFile('photo') ? PublicImage::store(app('currentInstitution')->id, 'achievers', $request->file('photo')) : null;
        }
        $a->save();
        AuditLog::record('site.achiever_updated', $a, ['changed' => array_keys($a->getChanges())]);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->achiever($a->fresh())]);
    }

    public function destroyAchiever(int $id)
    {
        $a = SiteAchiever::findOrFail($id);
        PublicImage::delete($a->photo_path);
        AuditLog::record('site.achiever_removed', $a, ['year' => $a->year]);
        $a->delete();
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    // ---- parent comments ----

    public function testimonials(Request $request)
    {
        $f = $request->validate(['status' => 'nullable|in:pending,approved,rejected']);
        $rows = SiteTestimonial::with('parent:id,name')->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))->orderByRaw("status = 'pending' desc")->orderByDesc('id')->limit(300)->get();
        return response()->json(['success' => true, 'data' => $rows->map(fn ($t) => ['id' => $t->id, 'parent_name' => $t->parent?->name, 'class_label' => $t->class_label,
            'comment' => $t->comment, 'status' => $t->status, 'created_at' => $t->created_at?->toIso8601String()])->values()]);
    }

    public function reviewTestimonial(Request $request, int $id)
    {
        $t = SiteTestimonial::findOrFail($id);   // another institution's row is 404 before any validation
        $v = $request->validate(['status' => 'required|in:approved,rejected']);
        $t->update(['status' => $v['status'], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);
        AuditLog::record('site.testimonial_' . $v['status'], $t);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['id' => $t->id, 'status' => $t->status]]);
    }

    public function destroyTestimonial(int $id)
    {
        $t = SiteTestimonial::findOrFail($id);
        AuditLog::record('site.testimonial_removed', $t);
        $t->delete();
        return response()->json(['success' => true, 'message' => __('messages.deleted')]);
    }

    // ---- helpers ----

    private function personRules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';
        return [
            'kind' => [$req, Rule::in(SitePerson::KINDS)], 'name' => [$req, 'string', 'max:100'], 'position' => 'nullable|string|max:100',
            'year_from' => 'nullable|integer|min:1800|max:2100', 'year_to' => 'nullable|integer|min:1800|max:2100|gte:year_from',
            'bio' => 'nullable|string|max:500', 'sort_order' => 'nullable|integer|min:0|max:10000', 'is_public' => 'sometimes|boolean',
            // the admin confirms the person (or family) agreed to be shown
            'consent_confirmed' => $create ? 'required|accepted' : 'sometimes|accepted',
            'photo' => ['nullable', ...PublicImage::RULES], 'remove_photo' => 'sometimes|boolean',
        ];
    }

    public const EXAMS = ['scholarship_class5', 'scholarship_class8', 'ssc', 'hsc'];
    public const GRADES = ['A+', 'A', 'A-', 'B', 'C', 'D', 'F'];

    /** D318: the result columns from a request; a scholarship keeps no GPA, an SSC / HSC result no scholarship kind */
    private static function result(array $v): array
    {
        $exam = $v['exam'] ?? null;
        $public = in_array($exam, ['ssc', 'hsc'], true);
        return ['exam' => $exam, 'scholarship_kind' => $exam && !$public ? trim($v['scholarship_kind']) : null,
            'gpa' => $public ? $v['gpa'] : null, 'grade' => $public ? $v['grade'] : null];
    }

    private function achieverRules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';
        $rules = [
            'name' => [$req, 'string', 'max:100'], 'year' => [$req, 'integer', 'min:1900', 'max:2100'],
            // D318 ACH.1: a free-text achievement, or a result (a scholarship with its kind, or an SSC / HSC GPA and grade)
            'achievement' => [$create ? 'required_without:exam' : 'sometimes', 'nullable', 'string', 'max:200'],
            'exam' => ['nullable', Rule::in(self::EXAMS)],
            'scholarship_kind' => ['nullable', 'required_if:exam,scholarship_class5,scholarship_class8', 'string', 'max:50'],
            'gpa' => ['nullable', 'required_if:exam,ssc,hsc', 'numeric', 'decimal:0,2', 'min:0', 'max:5'],
            'grade' => ['nullable', 'required_if:exam,ssc,hsc', Rule::in(self::GRADES)],
            'sort_order' => 'nullable|integer|min:0|max:10000', 'is_public' => 'sometimes|boolean',
            'photo' => ['nullable', ...PublicImage::RULES], 'remove_photo' => 'sometimes|boolean',
        ];
        if ($create) $rules += [
            'student_id' => ['nullable', 'integer', Rule::exists('students', 'id')->where('institution_id', app('currentInstitution')->id)],
            // D286 (3) as amended by D318: the guardian's written consent is recorded when given, no longer required (owner)
            'consent_confirmed' => 'sometimes|boolean', 'consent_guardian' => 'nullable|string|max:100',
        ];
        return $rules;
    }

    private function person(SitePerson $p): array
    {
        return ['id' => $p->id, 'kind' => $p->kind, 'name' => $p->name, 'position' => $p->position, 'year_from' => $p->year_from, 'year_to' => $p->year_to,
            'bio' => $p->bio, 'sort_order' => $p->sort_order, 'is_public' => $p->is_public, 'consent_confirmed' => $p->consent_confirmed, 'photo_url' => PublicImage::url($p->photo_path)];
    }

    private function achiever(SiteAchiever $a): array
    {
        return ['id' => $a->id, 'student_id' => $a->student_id, 'name' => $a->name, 'achievement' => $a->achievement, 'exam' => $a->exam, 'scholarship_kind' => $a->scholarship_kind,
            'gpa' => $a->gpa, 'grade' => $a->grade, 'year' => $a->year, 'sort_order' => $a->sort_order,
            'is_public' => $a->is_public, 'consent_guardian' => $a->consent_guardian, 'consent_at' => $a->consent_at?->toIso8601String(), 'photo_url' => PublicImage::url($a->photo_path)];
    }
}
