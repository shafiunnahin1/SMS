<?php

namespace App\Http\Controllers\Messages;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Messages\MessageService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D374 (3), D375 MSG.1: messages between a parent and a teacher; the admin opens one conversation after a complaint, read only
class MessageController extends Controller
{
    public function __construct(private MessageService $messages) {}

    /** GET /messages - the people to write to and the old conversations */
    public function index(Request $request)
    {
        $this->on();
        return response()->json(['success' => true, 'data' => $this->messages->people($request->user())]);
    }

    /** GET /messages/{id}?before= - one conversation; id = the other person */
    public function show(Request $request, int $id)
    {
        $this->on();
        $v = $request->validate(['before' => 'nullable|integer|min:1']);
        return response()->json(['success' => true, 'data' => $this->messages->conversation($request->user(), $id, isset($v['before']) ? (int) $v['before'] : null)]);
    }

    /** POST /messages {to_user_id, body} */
    public function store(Request $request)
    {
        $this->on();
        $v = $request->validate(['to_user_id' => 'required|integer', 'body' => 'required|string|max:' . MessageService::MAX]);
        return response()->json(['success' => true, 'data' => $this->messages->send($request->user(), (int) $v['to_user_id'], trim($v['body']))], 201);
    }

    /** GET /admin/messages/people?search= - parents and teachers to choose from (D375); nothing about who wrote to whom */
    public function complaintPeople(Request $request)
    {
        $this->ownAdmin($request);
        $v = $request->validate(['search' => 'required|string|min:2|max:60']);
        return response()->json(['success' => true, 'data' => $this->messages->complaintPeople(trim($v['search']))]);
    }

    /** POST /admin/messages/open {parent_user_id, teacher_user_id, reason} - a complaint: this one conversation, once (D375) */
    public function openForComplaint(Request $request)
    {
        $this->ownAdmin($request);
        $is = fn (string $role) => Rule::exists('users', 'id')->where('institution_id', app('currentInstitution')->id)->where('role', $role);
        $v = $request->validate(['parent_user_id' => ['required', 'integer', $is('parent')], 'teacher_user_id' => ['required', 'integer', $is('teacher')], 'reason' => 'required|string|max:255']);
        return response()->json(['success' => true, 'data' => $this->messages->openForComplaint(
            User::inTenant()->findOrFail($v['parent_user_id']), User::inTenant()->findOrFail($v['teacher_user_id']), trim($v['reason']))]);
    }

    private function on(): void
    {
        if (!MessageService::isOn()) throw new BusinessException(__('errors.portal_page_off'), 'portal_page_off', 403);
    }

    /** D375 (4): the institution's own admin only. A page tick never reaches here (AdminPageRoutes); a head office admin working in a branch is another institution's */
    private function ownAdmin(Request $request): void
    {
        abort_if($request->user()->headOfficeId !== null || app()->bound('branch.actor'), 403);
    }
}
