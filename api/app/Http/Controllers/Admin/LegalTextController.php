<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\BusinessException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveLegalTextRequest;
use App\Services\LegalTexts;
use App\Support\AdminPanel;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

// D379 LGL.1: the institution's own privacy policy and terms of service - its real admin only, never a person working by a page tick
class LegalTextController extends Controller
{
    public function __construct(private LegalTexts $texts) {}

    public function show(Request $request)
    {
        $this->head($request);
        return response()->json(['success' => true, 'data' => $this->texts->forAdmin()]);
    }

    public function update(SaveLegalTextRequest $request, string $doc) { return $this->store($request, $doc, false); }

    public function publish(SaveLegalTextRequest $request, string $doc) { return $this->store($request, $doc, true); }

    private function store(SaveLegalTextRequest $request, string $doc, bool $publish)
    {
        $this->head($request);
        if ($publish && LegalTexts::clean($request->validated('bn')) === null) throw ValidationException::withMessages(['bn' => __('validation.required', ['attribute' => 'bn'])]);
        $this->texts->save($doc, $request->validated(), $request->user(), $publish);
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->texts->forAdmin()]);
    }

    private function head(Request $request): void
    {
        if (!AdminPanel::isHead($request->user())) throw new BusinessException('only the admin writes the legal texts', 'forbidden', 403);
    }
}
