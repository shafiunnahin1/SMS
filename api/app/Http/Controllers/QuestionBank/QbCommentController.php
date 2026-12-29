<?php

namespace App\Http\Controllers\QuestionBank;

use App\Http\Controllers\Controller;
use App\Services\Learner\QuestionComments;
use Illuminate\Http\Request;

// D387 (3) QBL.3: comments on a question (student/qb/… for a student, question-bank/… for a teacher or the head teacher). QuestionComments
// decides who may read and write, and what a reader learns about a writer.
class QbCommentController extends Controller
{
    public function __construct(private QuestionComments $comments) {}

    /** GET …/questions/{id}/comments?page= */
    public function index(Request $request, int $id)
    {
        $f = $request->validate(['page' => 'nullable|integer|min:1|max:1000']);
        return response()->json(['success' => true] + $this->comments->page($request->user(), $this->comments->question($request->user(), $id), (int) ($f['page'] ?? 1)));
    }

    /** POST …/questions/{id}/comments {body, parent_id?} */
    public function store(Request $request, int $id)
    {
        $q = $this->comments->question($request->user(), $id);
        $f = $request->validate(['body' => 'required|string|max:' . QuestionComments::LENGTH, 'parent_id' => 'nullable|integer']);
        return response()->json(['success' => true, 'data' => $this->comments->write($request->user(), $q, $f['body'], $f['parent_id'] ?? null)], 201);
    }

    /** DELETE …/comments/{id}: an own comment */
    public function destroy(Request $request, int $id)
    {
        $this->comments->delete($request->user(), $id);
        return response()->json(['success' => true]);
    }

    /** POST …/comments/{id}/report */
    public function report(Request $request, int $id)
    {
        $this->comments->report($request->user(), $id);
        return response()->json(['success' => true]);
    }
}
