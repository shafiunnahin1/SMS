<?php

namespace App\Http\Controllers\QuestionBank;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\InstitutionSettings;
use App\Services\Learner\QuestionComments;
use App\Support\Tenancy;
use Illuminate\Http\Request;

// D387 (3) QBL.3: the reported comments. The institution's admin decides about those written in the institution and may turn comments off
// for it; the Super Admin (central host) decides about any.
class QbCommentReviewController extends Controller
{
    public function __construct(private QuestionComments $comments) {}

    /** GET /question-bank/comment-reviews */
    public function index()
    {
        return response()->json(['success' => true, 'data' => $this->comments->toReview(false), 'meta' => ['enabled' => QuestionComments::on(), 'hide_after' => QuestionComments::REPORTS]]);
    }

    /** PUT /question-bank/comment-reviews/{id} {hidden} */
    public function update(Request $request, int $id)
    {
        \App\Models\QbQuestionComment::findOrFail($id);                                    // another institution's comment: 404 before anything else
        $this->comments->decide($id, (bool) $request->validate(['hidden' => 'required|boolean'])['hidden'], $request->user(), false);
        return response()->json(['success' => true]);
    }

    /** PUT /question-bank/comment-settings {enabled} */
    public function settings(Request $request, InstitutionSettings $settings)
    {
        $on = (bool) $request->validate(['enabled' => 'required|boolean'])['enabled'];
        $i = Tenancy::current();
        if ($on !== QuestionComments::on($i)) {
            $settings->merge($i, ['qb_comments' => $on]);
            AuditLog::record('qb_comments.' . ($on ? 'on' : 'off'), $i);
        }
        return response()->json(['success' => true, 'data' => ['enabled' => $on]]);
    }

    /** GET /super/qb/comment-reviews */
    public function all()
    {
        return response()->json(['success' => true, 'data' => $this->comments->toReview(true), 'meta' => ['hide_after' => QuestionComments::REPORTS]]);
    }

    /** PUT /super/qb/comment-reviews/{id} {hidden} */
    public function decide(Request $request, int $id)
    {
        $this->comments->decide($id, (bool) $request->validate(['hidden' => 'required|boolean'])['hidden'], $request->user(), true);
        return response()->json(['success' => true]);
    }
}
