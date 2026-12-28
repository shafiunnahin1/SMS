<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\Learner\StudentSourceService;
use App\Support\QbSource;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

// D382 / D384 QBSRC.1: the Super Admin sets from which sources students see and buy questions of the bank
class QbStudentSourceController extends Controller
{
    public function __construct(private StudentSourceService $sources) {}

    /** GET /super/qb/student-sources: every source type and the names found in the published questions, with counts and switches */
    public function show()
    {
        return response()->json(['success' => true, 'data' => $this->sources->page()]);
    }

    /** PUT /super/qb/student-sources {whole: [type], open: [{type, name}]}: the whole page at once; every change is audited */
    public function update(Request $request)
    {
        $f = $request->validate([
            'whole' => 'present|array|max:8', 'whole.*' => ['string', 'distinct', Rule::in(QbSource::TYPES)],
            'open' => 'present|array|max:5000', 'open.*' => 'array:type,name', 'open.*.type' => ['required', 'string', Rule::in(QbSource::TYPES)], 'open.*.name' => 'nullable|string|max:200',
        ]);
        $this->sources->save($f['whole'], $f['open'], $request->user());
        return response()->json(['success' => true, 'message' => __('messages.saved'), 'data' => $this->sources->page()]);
    }
}
