<?php

namespace App\Http\Controllers\Sms;

use App\Http\Controllers\Controller;
use App\Models\SmsTemplate;
use App\Services\Sms\SmsTemplates;
use App\Support\SmsTextCatalog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D374 (4) CPL.1: /admin/sms/templates - the wording of the system SMS and the institution's own texts (admin, or whoever has the page ticked)
class SmsTemplateController extends Controller
{
    public function __construct(private SmsTemplates $templates) {}

    /** GET /sms/templates */
    public function index()
    {
        return response()->json(['success' => true, 'data' => $this->templates->all()]);
    }

    /** POST /sms/templates {name, category, body: {bn, en, ar}} - a text of the institution's own */
    public function store(Request $request)
    {
        return response()->json(['success' => true, 'data' => $this->templates->saveOwn(null, $request->validate($this->ownRules())), 'message' => __('messages.saved')], 201);
    }

    /** PUT /sms/templates/{code} - a system text {body}: an empty language goes back to the text of before; an own one as in store() */
    public function update(Request $request, string $code)
    {
        if (isset(SmsTextCatalog::TEXTS[$code])) $data = $this->templates->saveSystem($code, $request->validate($this->bodyRules())['body']);
        else {
            $row = SmsTemplate::where('code', $code)->where('is_system', false)->firstOrFail();
            $data = $this->templates->saveOwn($row, $request->validate($this->ownRules()));
        }
        return response()->json(['success' => true, 'data' => $data, 'message' => __('messages.saved')]);
    }

    /** POST /sms/templates/preview {code?, locale, text} - nothing is saved or sent */
    public function preview(Request $request)
    {
        $d = $request->validate(['code' => ['nullable', 'string', Rule::in(array_keys(SmsTextCatalog::TEXTS))], 'locale' => ['required', Rule::in($this->templates->locales())], 'text' => 'required|string|max:1000']);
        return response()->json(['success' => true, 'data' => $this->templates->preview($d['code'] ?? null, $d['locale'], $d['text'])]);
    }

    private function bodyRules(): array
    {
        return ['body' => ['required', 'array:' . implode(',', $this->templates->locales())], 'body.*' => ['nullable', 'string', 'max:1000', 'not_regex:/<[a-z\/!]/i']];
    }

    private function ownRules(): array
    {
        return $this->bodyRules() + ['name' => 'required|string|max:100', 'category' => ['required', Rule::in(SmsTextCatalog::OWN_CATEGORIES)], 'is_active' => 'sometimes|boolean'];
    }
}
