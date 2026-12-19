<?php

namespace App\Http\Controllers\Academic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Academic\AcademicGroupRequest;
use App\Models\AcademicGroup;
use App\Services\Academic\AcademicGroupService;
use Illuminate\Http\Request;

// D296 (1): GET /academic-groups (anyone signed in who picks a section), POST / PUT (admin) - nothing is deleted, a group is switched off
class AcademicGroupController extends Controller
{
    public function __construct(private AcademicGroupService $groups) {}

    public function index(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->groups->list($request->boolean('active'))->map(fn ($g) => $this->row($g))->values()]);
    }

    public function store(AcademicGroupRequest $request)
    {
        $this->groups->ensureDefaults();
        $g = AcademicGroup::create($request->validated() + ['sort_order' => (int) AcademicGroup::max('sort_order') + 1]);
        return response()->json(['success' => true, 'data' => $this->row($g), 'message' => __('messages.saved')], 201);
    }

    public function update(AcademicGroupRequest $request, int $id)
    {
        $g = AcademicGroup::findOrFail($id);
        $g->update($request->validated());
        return response()->json(['success' => true, 'data' => $this->row($g), 'message' => __('messages.saved')]);
    }

    private function row(AcademicGroup $g): array
    {
        return ['id' => $g->id, 'name' => $g->name, 'code' => $g->code, 'sort_order' => $g->sort_order, 'is_active' => $g->is_active];
    }
}
