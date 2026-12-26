<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\{SmsCampaign, Student};
use App\Services\Fees\{AutoFeeReminders, FeeReminders};
use App\Services\Sms\SmsCampaigns;
use App\Support\{AdminPanel, Tenancy};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D377 DUE.1: /admin/fees/reminders - reminders of unpaid fees (admin, or whoever has the page ticked)
class FeeReminderController extends Controller
{
    private const IDS = ['ids' => 'required|array|min:1|max:10000', 'ids.*' => 'integer'];

    public function __construct(private FeeReminders $reminders) {}

    /** GET /fees/reminders: the runs, newest first, with what the form needs */
    public function index(Request $request)
    {
        $request->validate(['page' => 'nullable|integer|min:1']);
        $page = SmsCampaign::where('kind', 'reminder')->orderByDesc('id')->paginate(20);
        return response()->json(['success' => true, 'data' => ['reminders' => collect($page->items())->map(fn ($c) => $this->reminders->view($c))->all(), 'options' => $this->reminders->options()],
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    /** GET /fees/reminders/students?program_id=|batch_id=&min=: who has something to pay; one class or section at a time */
    public function students(Request $request)
    {
        $own = fn (string $table) => Rule::exists($table, 'id')->where('institution_id', Tenancy::current()->id);
        $f = $request->validate(['program_id' => ['required_without:batch_id', 'integer', $own('programs')], 'batch_id' => ['nullable', 'integer', $own('batches')], 'min' => 'nullable|numeric|min:0|max:99999999']);
        return response()->json(['success' => true, 'data' => $this->reminders->students($f)]);
    }

    /** POST /fees/reminders/estimate {ids}: recipients and the highest cost of the SMS; nothing is kept */
    public function estimate(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->reminders->estimate($request->validate(self::IDS)['ids'])]);
    }

    /** POST /fees/reminders {ids, sms: none|unseen|now, days?, confirm?} */
    public function store(Request $request)
    {
        $d = $request->validate(self::IDS + ['sms' => 'required|in:none,unseen,now', 'days' => 'nullable|integer|min:1|max:' . FeeReminders::MAX_DAYS, 'confirm' => 'nullable|string|max:20']);
        return $this->reply($this->reminders->send($d, $request->user()->id), 201);
    }

    /** GET /fees/reminders/{id}/report?status=sent|failed */
    public function report(Request $request, int $id)
    {
        $c = $this->find($id);
        $f = $request->validate(['status' => 'nullable|in:sent,failed', 'page' => 'nullable|integer|min:1']);
        return response()->json(['success' => true] + $this->reminders->report($c, $f['status'] ?? null, (int) ($f['page'] ?? 1)));
    }

    /** GET /fees/reminders/{id}/people?seen=yes|no */
    public function people(Request $request, int $id)
    {
        $c = $this->find($id);
        $f = $request->validate(['seen' => 'nullable|in:yes,no', 'page' => 'nullable|integer|min:1']);
        return response()->json(['success' => true] + $this->reminders->people($c, $f['seen'] ?? null, (int) ($f['page'] ?? 1)));
    }

    /** POST /fees/reminders/{id}/estimate: the SMS to who has not seen it, as it would be now */
    public function rest(int $id)
    {
        return response()->json(['success' => true, 'data' => $this->reminders->rest($this->find($id))]);
    }

    /** POST /fees/reminders/{id}/sms {confirm?}: that SMS now, without waiting */
    public function sendRest(Request $request, int $id)
    {
        $c = $this->find($id);
        $d = $request->validate(['confirm' => 'nullable|string|max:20']);
        return $this->reply($this->reminders->sendRest($c, $d['confirm'] ?? null));
    }

    /** POST /fees/reminders/{id}/cancel: the SMS that waits, or the rest of them */
    public function cancel(int $id, SmsCampaigns $campaigns)
    {
        return $this->reply($campaigns->cancel($this->find($id)));
    }

    /** GET /fees/reminders/settings: the automatic reminders (D377 (3)), with who is chosen and who is left out */
    public function settings(AutoFeeReminders $auto) { return response()->json(['success' => true, 'data' => $auto->view()]); }

    /** PUT /fees/reminders/settings: the admin only, never by a ticked page (D377 (8)) */
    public function saveSettings(Request $request, AutoFeeReminders $auto)
    {
        abort_unless(AdminPanel::isHead($request->user()), 403);
        $d = $request->validate(['on' => 'required|boolean', 'days' => 'required|array|min:1|max:2', 'days.*' => 'integer|between:1,28|distinct', 'hour' => 'required|integer|between:7,21', 'who' => 'required|in:all,ticked',
            'sms' => 'required|boolean', 'sms_days' => 'required|integer|between:1,' . FeeReminders::MAX_DAYS]);
        $auto->save(['on' => $request->boolean('on'), 'sms' => $request->boolean('sms'), 'hour' => (int) $d['hour'], 'sms_days' => (int) $d['sms_days']] + $d);
        return $this->settings($auto);
    }

    /** PUT /fees/reminders/choice {ids, choice: include|exclude|null}: the admin only */
    public function choose(Request $request, AutoFeeReminders $auto)
    {
        abort_unless(AdminPanel::isHead($request->user()), 403);
        $d = $request->validate(['ids' => 'required|array|min:1|max:10000', 'ids.*' => 'integer', 'choice' => 'nullable|in:include,exclude']);
        $ids = array_values(array_unique($d['ids']));
        abort_unless(Student::whereIn('id', $ids)->count() === count($ids), 404);
        $auto->choose($ids, $d['choice'] ?? null, $request->user()->id);
        return $this->settings($auto);
    }

    /** GET /fees/reminders/next: what the automatic reminder would cost if it went today; the page has just asked for the dues class by class */
    public function next(AutoFeeReminders $auto)
    {
        return response()->json(['success' => true, 'data' => $this->reminders->estimate($auto->students(), fresh: false)]);
    }

    private function find(int $id): SmsCampaign { return SmsCampaign::where('kind', 'reminder')->findOrFail($id); }

    private function reply(SmsCampaign $c, int $status = 200) { return response()->json(['success' => true, 'data' => $this->reminders->view($c)], $status); }
}
