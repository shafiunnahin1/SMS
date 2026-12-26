<?php

namespace App\Services\PublicSite;

use App\Models\{Institution, SiteAchiever, SitePerson, SiteTestimonial, Subject, Teacher};
use App\Services\Profile\OwnProfileService;
use App\Support\{PublicImage, UserAvatar};

// D286 / D292 (3): what the public site shows about people. Every row is an allow-list - no phone, address, ID, salary, roll or
// marks reach a public response except a teacher's phone the teacher turned on (D292 (3)); successful students show only name,
// achievement, year and photo (the one D286 (3) exception to "no student data on public pages"); parent comments show only
// "Guardian, <class>".
class SitePeopleService
{
    public function teachers(Institution $i): array
    {
        $contact = (string) ((($i->settings ?? [])['public_site'] ?? [])['contact']['email'] ?? '') ?: ($i->email ?? null);
        $rows = Teacher::with('user:id,name,email,phone,avatar,bio,institution_id')->where('show_public', true)->where('status', 'active')
            ->orderBy('employee_id')->get()->filter(fn ($t) => $t->user);
        $subjects = Subject::whereIn('teacher_id', $rows->pluck('id'))->orderBy('name')->get(['teacher_id', 'name'])->groupBy('teacher_id');
        return $rows->map(function (Teacher $t) use ($contact, $subjects) {
            $on = array_values(array_intersect(OwnProfileService::PUBLIC_FIELDS, $t->public_fields ?? []));
            return [
                'id' => $t->id, 'name' => $t->user->name, 'designation' => $t->designation,
                'subjects' => $subjects->get($t->id, collect())->pluck('name')->unique()->values()->all(),
                'email' => $t->user->email ?: $contact,
                'photo_url' => UserAvatar::url($t->user), 'gender' => $t->gender,
                'qualification' => in_array('qualification', $on, true) ? $t->qualification : null,
                'bio' => in_array('bio', $on, true) && $t->user->bio ? $t->user->bio : $t->public_bio,
                'phone' => in_array('phone', $on, true) ? $t->user->phone : null,
            ];
        })->values()->all();
    }

    public function people(?string $kind = null): array
    {
        return SitePerson::where('is_public', true)->where('consent_confirmed', true)->when($kind, fn ($q, $k) => $q->where('kind', $k))
            ->orderBy('kind')->orderBy('sort_order')->orderBy('id')->get()->map(fn ($p) => [
                'id' => $p->id, 'kind' => $p->kind, 'name' => $p->name, 'position' => $p->position, 'year_from' => $p->year_from, 'year_to' => $p->year_to,
                'bio' => $p->bio, 'photo_url' => PublicImage::url($p->photo_path),
            ])->values()->all();
    }

    public function achievers(): array
    {
        return SiteAchiever::where('is_public', true)->orderByDesc('year')->orderBy('sort_order')->orderBy('id')->limit(500)->get()
            ->map(fn ($a) => ['id' => $a->id, 'name' => $a->name, 'achievement' => $a->achievement, 'exam' => $a->exam,   // D318: results, never roll / phone / address
                'scholarship_kind' => $a->scholarship_kind, 'gpa' => $a->gpa, 'grade' => $a->grade, 'year' => $a->year, 'photo_url' => PublicImage::url($a->photo_path)])
            ->values()->all();
    }

    public function testimonials(): array
    {
        return SiteTestimonial::where('status', 'approved')->orderByDesc('reviewed_at')->orderByDesc('id')->limit(100)->get()
            ->map(fn ($t) => ['id' => $t->id, 'class_label' => $t->class_label, 'comment' => $t->comment])->values()->all();
    }
}
