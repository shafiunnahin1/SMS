<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\{AuditLog, Enrollment, SiteTestimonial, Student};
use Illuminate\Http\Request;

// D286 (4) WEB.1: a parent sends a comment about one of their own children's institution; it waits for the admin's approval and
// is shown publicly as "Guardian, <class>" (the class name is taken when it is sent; the child's name is never shown)
class ParentTestimonialController extends Controller
{
    public function index(Request $request)
    {
        $rows = SiteTestimonial::where('parent_user_id', $request->user()->id)->orderByDesc('id')->limit(50)->get();
        return response()->json(['success' => true, 'data' => $rows->map(fn ($t) => ['id' => $t->id, 'class_label' => $t->class_label, 'comment' => $t->comment,
            'status' => $t->status, 'created_at' => $t->created_at?->toIso8601String()])->values()]);
    }

    public function store(Request $request)
    {
        $v = $request->validate(['student_id' => 'required|integer', 'comment' => 'required|string|min:10|max:500']);
        $s = Student::whereKey($v['student_id'])->whereHas('parents', fn ($q) => $q->whereKey($request->user()->id))->firstOrFail();
        $program = Enrollment::with('program:id,name')->where('student_id', $s->id)->where('status', 'active')->orderByDesc('id')->first()?->program?->name;
        $t = SiteTestimonial::create(['parent_user_id' => $request->user()->id, 'student_id' => $s->id, 'class_label' => (string) ($program ?? ''),
            'comment' => strip_tags($v['comment']), 'status' => 'pending']);
        AuditLog::record('site.testimonial_sent', $t);
        app(\App\Services\Notifications\OfficeAnnouncer::class)->testimonialSent($t->id);   // D365 PUSH.3
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => ['id' => $t->id, 'status' => $t->status]], 201);
    }
}
