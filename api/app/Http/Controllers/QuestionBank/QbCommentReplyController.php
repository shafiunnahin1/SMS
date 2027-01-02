<?php

namespace App\Http\Controllers\QuestionBank;

use App\Http\Controllers\Controller;
use App\Services\Learner\QuestionComments;
use Illuminate\Http\Request;

// D389 QBL.4: the platform's people answer comments on questions (central host). A content writer sees and answers only those on the own questions.
class QbCommentReplyController extends Controller
{
    public function __construct(private QuestionComments $comments) {}

    /** GET /writer/comments ?waiting=&page= */
    public function index(Request $request)
    {
        $f = $request->validate(['waiting' => 'nullable|boolean', 'page' => 'nullable|integer|min:1']);
        return response()->json(['success' => true] + $this->comments->forTeam($request->user(), $request->boolean('waiting'), (int) ($f['page'] ?? 1)));
    }

    /** POST /writer/comments/{id}/reply {body} */
    public function store(Request $request, int $id)
    {
        $this->comments->answer($request->user(), $id, $request->validate(['body' => 'required|string|max:' . QuestionComments::LENGTH])['body']);
        return response()->json(['success' => true], 201);
    }

    /** DELETE /writer/comments/{id}: an own answer */
    public function destroy(Request $request, int $id)
    {
        $this->comments->withdraw($request->user(), $id);
        return response()->json(['success' => true]);
    }
}
