<?php

namespace App\Http\Controllers\Sms;

use App\Http\Controllers\Controller;
use App\Models\SmsCampaign;
use App\Services\Sms\{SmsAudience, SmsCampaigns};
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

// D374 (5) CPL.2: /admin/sms/campaigns - one SMS for many people (admin, or whoever has the page ticked)
class SmsCampaignController extends Controller
{
    public function __construct(private SmsCampaigns $campaigns) {}

    /** GET /sms/campaigns: newest first, with what the form needs */
    public function index(Request $request)
    {
        $request->validate(['page' => 'nullable|integer|min:1']);
        $page = SmsCampaign::where('kind', 'campaign')->orderByDesc('id')->paginate(20);
        return response()->json(['success' => true, 'data' => ['campaigns' => collect($page->items())->map(fn ($c) => $this->campaigns->view($c))->all(), 'options' => $this->campaigns->options()],
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    /** POST /sms/campaigns {id?, title, template_id?, body, audience: {type, ids?}} - a draft (id: the same draft again); nothing is sent */
    public function store(Request $request)
    {
        $d = $request->validate(['id' => 'nullable|integer', 'title' => 'required|string|max:120', 'template_id' => 'nullable|integer', 'body' => ['required', 'string', 'max:1000', 'not_regex:/<[a-z\/!]/i'],
            'audience' => 'required|array:type,ids', 'audience.type' => ['required', Rule::in(SmsAudience::TYPES)], 'audience.ids' => 'nullable|array|max:200', 'audience.ids.*' => 'integer']);
        $draft = empty($d['id']) ? null : SmsCampaign::where('kind', 'campaign')->where('status', 'draft')->findOrFail($d['id']);
        return $this->reply($this->campaigns->save($draft, $d, $request->user()->id), $draft ? 200 : 201);
    }

    /** POST /sms/campaigns/{id}/estimate: recipients, parts, cost and balance of this moment */
    public function estimate(int $id)
    {
        return response()->json(['success' => true, 'data' => $this->campaigns->estimate($this->find($id))]);
    }

    /** POST /sms/campaigns/{id}/send {confirm?}: `confirm` = the number of recipients, asked from 500 on */
    public function send(Request $request, int $id)
    {
        $c = $this->find($id);
        $d = $request->validate(['confirm' => 'nullable|string|max:20']);
        return $this->reply($this->campaigns->launch($c, $d['confirm'] ?? null));
    }

    /** POST /sms/campaigns/{id}/schedule {scheduled_at, confirm?}: a date and time in Bangladesh, at least two minutes ahead */
    public function schedule(Request $request, int $id)
    {
        $c = $this->find($id);
        $d = $request->validate(['confirm' => 'nullable|string|max:20', 'scheduled_at' => ['required', 'date_format:Y-m-d\TH:i']]);
        $at = Carbon::createFromFormat('Y-m-d\TH:i', $d['scheduled_at'], 'Asia/Dhaka')->startOfMinute();
        if ($at->gt(now()->addYear())) throw \Illuminate\Validation\ValidationException::withMessages(['scheduled_at' => __('sms_campaigns.too_far')]);
        return $this->reply($this->campaigns->launch($c, $d['confirm'] ?? null, $at));
    }

    /** POST /sms/campaigns/{id}/cancel */
    public function cancel(int $id)
    {
        return $this->reply($this->campaigns->cancel($this->find($id)));
    }

    /** GET /sms/campaigns/{id}/report?status=sent|failed */
    public function report(Request $request, int $id)
    {
        $c = $this->find($id);
        $f = $request->validate(['status' => 'nullable|in:sent,failed', 'page' => 'nullable|integer|min:1']);
        return response()->json(['success' => true] + $this->campaigns->report($c, $f['status'] ?? null, (int) ($f['page'] ?? 1)));
    }

    private function find(int $id): SmsCampaign { return SmsCampaign::where('kind', 'campaign')->findOrFail($id); }

    private function reply(SmsCampaign $c, int $status = 200)
    {
        return response()->json(['success' => true, 'data' => $this->campaigns->view($c)], $status);
    }
}
