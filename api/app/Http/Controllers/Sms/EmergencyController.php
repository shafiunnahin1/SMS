<?php

namespace App\Http\Controllers\Sms;

use App\Http\Controllers\Controller;
use App\Models\SmsCampaign;
use App\Services\Sms\{SmsAudience, SmsEmergency};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D374 (6) CPL.3: /admin/sms/emergency - a message that goes at once (admin, or whoever has the page ticked)
class EmergencyController extends Controller
{
    private const TEXT = ['template_id' => 'nullable|integer', 'body' => ['required', 'string', 'max:1000', 'not_regex:/<[a-z\/!]/i'], 'audience' => 'required|array:type,ids',
        'audience.ids' => 'nullable|array|max:200', 'audience.ids.*' => 'integer'];

    public function __construct(private SmsEmergency $emergency) {}

    /** GET /sms/emergency: what was sent, newest first, with what the form needs */
    public function index(Request $request)
    {
        $request->validate(['page' => 'nullable|integer|min:1']);
        $page = SmsCampaign::where('kind', 'emergency')->orderByDesc('id')->paginate(20);
        return response()->json(['success' => true, 'data' => ['campaigns' => collect($page->items())->map(fn ($c) => $this->emergency->view($c))->all(), 'options' => $this->emergency->options()],
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    /** POST /sms/emergency/estimate {body, audience}: recipients, parts, cost, balance and how many the balance pays for; nothing is kept */
    public function estimate(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->emergency->estimate($request->validate($this->rules()))]);
    }

    /** POST /sms/emergency {body, audience, template_id?, confirm_word} */
    public function store(Request $request)
    {
        return $this->reply($this->emergency->send($request->validate($this->rules() + ['confirm_word' => 'required|string|max:30']), $request->user()->id));
    }

    /** POST /sms/emergency/{id}/all-clear */
    public function allClear(int $id)
    {
        return $this->reply($this->emergency->allClear($this->find($id)));
    }

    /** GET /sms/emergency/{id}/report?status=sent|failed */
    public function report(Request $request, int $id)
    {
        $c = $this->find($id);
        $f = $request->validate(['status' => 'nullable|in:sent,failed', 'page' => 'nullable|integer|min:1']);
        return response()->json(['success' => true] + $this->emergency->report($c, $f['status'] ?? null, (int) ($f['page'] ?? 1)));
    }

    private function rules(): array { return self::TEXT + ['audience.type' => ['required', Rule::in(SmsAudience::TYPES)]]; }

    private function find(int $id): SmsCampaign { return SmsCampaign::where('kind', 'emergency')->findOrFail($id); }

    private function reply(SmsCampaign $c) { return response()->json(['success' => true, 'data' => $this->emergency->view($c)], 201); }
}
