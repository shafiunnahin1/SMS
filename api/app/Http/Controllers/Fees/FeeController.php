<?php

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Http\Requests\Fees\{CollectFeeRequest, FeeCategoryRequest};
use App\Http\Resources\FeeCategoryResource;
use App\Models\{Batch, FeeCategory, FeePayment, ParentStudent, Student};
use App\Services\{DomainService, FeeService, PdfService};
use App\Support\Tenancy;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\Writer\SvgWriter;
use App\Support\Money;
use Illuminate\Http\Request;

// Step 4.4 routes; the walking-skeleton slice (Spike S4/S6) builds dues, collect, receipt, studentPayments and /parent/fees.
// A parent only ever reaches a student linked to them in parent_student; another child is 403 (walking-skeleton.md S6).
class FeeController extends Controller
{
    public function __construct(private FeeService $fees) {}

    /** GET /fees/dues?student_id= (admin, accountant) and GET /parent/fees?student_id= (parent: own child only) */
    public function dues(Request $request)
    {
        $request->validate(['student_id' => 'required|integer']);
        $student = $this->reachableStudent($request, (int) $request->input('student_id'));
        $lines = $this->fees->dueLines($student);

        return response()->json(['success' => true, 'data' => [
            'student' => ['id' => $student->id, 'student_id' => $student->student_id, 'name' => $student->user?->name],
            'lines'   => $lines->values(),
            'batches' => Batch::whereIn('id', $lines->pluck('batch_id')->unique())->pluck('id', 'id')->map(fn ($b) => \App\Support\SectionName::title($b)),   // names for the batch column
            'total'   => Money::format($lines->sum(fn ($l) => Money::toPaisa($l['amount']))),
        ]]);
    }

    /** POST /fees/collect: several dues -> one receipt */
    public function collect(CollectFeeRequest $request)
    {
        $data = $request->validated();
        if (empty($data['corrects'])) return $this->collectNow($request, $data);
        // D325 RCT.3: correct = the cancelled receipt's new receipt, linked once ("corrected: new receipt no ...")
        return \Illuminate\Support\Facades\DB::transaction(function () use ($request, $data) {
            $svc = app(\App\Services\FeeReceiptCancelService::class);
            $row = $svc->correctable($data['corrects'], (int) $data['student_id']);
            $no = $this->collectNow($request, $data)->getData(true)['data']['receipt_no'];
            $svc->link($row, $no);
            return response()->json(['success' => true, 'message' => __('messages.fee_collected'), 'data' => $this->receiptData($no)], 201);
        });
    }

    private function collectNow(CollectFeeRequest $request, array $data)
    {
        if (!empty($data['next_year'])) {   // D347 YE.1: the next-year place and this receipt together (only today's receipts)
            if (($data['paid_on'] ?? null) && $data['paid_on'] !== now()->toDateString()) throw new \App\Exceptions\BusinessException('next-year admission on a past receipt', 'next_year_past_date', 422);
            $next = $data['next_year']; unset($data['next_year']);
            $student = Student::findOrFail($data['student_id']);
            $field = isset($data['keys']) ? 'keys' : 'lines';
            $keys = $field === 'keys' ? $data['keys'] : array_column($data['lines'], 'key');
            $response = null;
            app(\App\Services\Fees\NextYearAdmissionService::class)->admitAndCollect($student, $next, $keys, function (array $mapped) use ($request, $data, $field, &$response) {
                if ($field === 'keys') $data['keys'] = $mapped;
                else foreach ($data['lines'] as $i => $l) $data['lines'][$i]['key'] = $mapped[$i];
                $response = $this->collectNow($request, $data);
                return FeePayment::where('receipt_no', $response->getData(true)['data']['receipt_no'])->get();
            }, $request->user()->id);
            return $response;
        }
        if (isset($data['keys'])) {   // D324 FEE.2: ticked dues, one paid and one discount amount
            $off = (string) ($data['discount'] ?? '0');
            if (Money::toPaisa($off) > 0 && !app(\App\Services\Fees\FeeWaiverService::class)->mayGive($request->user(), \App\Http\Controllers\Fees\FeeWaiverController::department($request))) {
                throw new \App\Exceptions\BusinessException('a discount needs the principal', 'discount_needs_approval', 403);
            }
            $rows = $this->fees->collectTotals(Student::findOrFail($data['student_id']), $data['keys'], (string) $data['paid'], $off, $data['payment_method'],
                ['paid_on' => $data['paid_on'] ?? null, 'next_due_date' => $data['next_due_date'] ?? null]);
            return response()->json(['success' => true, 'message' => __('messages.fee_collected'), 'data' => $this->receiptData($rows->first()->receipt_no)], 201);
        }
        // D275 ADF.3 as amended by D317 (H): whoever may collect gives a discount at the counter; the payment row records the collector
        if (collect($data['lines'])->contains(fn ($l) => Money::toPaisa((string) ($l['discount'] ?? '0')) > 0)
            && !app(\App\Services\Fees\FeeWaiverService::class)->mayGive($request->user(), \App\Http\Controllers\Fees\FeeWaiverController::department($request))) {
            throw new \App\Exceptions\BusinessException('a discount needs the principal', 'discount_needs_approval', 403);
        }
        $rows = $this->fees->collect(Student::findOrFail($data['student_id']), $data['lines'], $data['payment_method'], ['paid_on' => $data['paid_on'] ?? null]);

        return response()->json(['success' => true, 'message' => __('messages.fee_collected'), 'data' => $this->receiptData($rows->first()->receipt_no)], 201);
    }

    /** D347 YE.1 GET /fees/next-year-preview?student_id=&program_id=&group_id= - the next-year admission box of the fee counter; writes nothing */
    public function nextYearPreview(Request $request)
    {
        $t = Tenancy::current()->id;
        $d = $request->validate(['student_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('students', 'id')->where('institution_id', $t)->whereNull('deleted_at')],
            'program_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('programs', 'id')->where('institution_id', $t)],
            'group_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('academic_groups', 'id')->where('institution_id', $t)]]);
        return response()->json(['success' => true, 'data' => app(\App\Services\Fees\NextYearAdmissionService::class)
            ->preview(Student::findOrFail($d['student_id']), $d['program_id'] ?? null, $d['group_id'] ?? null)]);
    }

    /** GET /fees/receipt/{id} - {id} is any line of the receipt; the PDF carries every line of that receipt */
    public function receipt(Request $request, int $id, PdfService $pdf)
    {
        $receipt = $this->receiptData(FeePayment::findOrFail($id)->receipt_no);
        // D324 FEE.4: the QR opens the same receipt, view only, at its unguessable link; while that page is switched off, the parent's
        // fee page (where this receipt is listed), as before
        $url = app(\App\Services\FeeReceiptLinkService::class)->urlFor($receipt['receipt_no'])
            ?? app(DomainService::class)->primaryUrl(Tenancy::current()) . '/parent/fees?receipt=' . rawurlencode($receipt['receipt_no']);
        if ($request->query('format') === 'json') return response()->json(['success' => true, 'data' => $receipt + ['qr_url' => $url, 'institution' => $this->receiptInstitution($pdf, $receipt)]]);

        $qr = 'data:image/svg+xml;base64,' . base64_encode((new SvgWriter())->write(new QrCode($url, size: 160, margin: 0))->getString());
        // D325 RCT.1: one A5 portrait copy by default; ?copies=2 = "with office copy": one A4 landscape page, office + student halves (D303)
        $two = $request->query('copies') === '2';
        $footer = $this->receiptFooter();
        return response($pdf->render('pdf.receipt', ['issued' => $this->receiptNames($receipt), 'receipt' => $receipt, 'qr' => $qr, 'qrUrl' => $url, 'bw' => $request->query('print') === 'bw',
            'copies' => $two ? ['office', 'student'] : ['single'], 'footer' => $footer, 'contact' => app(\App\Services\InstitutionSettings::class)->contactFor(Tenancy::current())], $two ? 'a4' : 'a5', $two ? 'landscape' : 'portrait'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $receipt['receipt_no'] . '.pdf"',
        ]);
    }

    /** GET /fees/payments/student/{id} - the student's receipts (admin, accountant; a parent for their own child) */
    public function studentPayments(Request $request, int $id)
    {
        return response()->json(['success' => true, 'data' => $this->receiptsOf($this->reachableStudent($request, $id))]);
    }

    /** D195 STP.1 GET /student/fees: the signed-in student's own dues and receipts */
    public function forStudent(Request $request)
    {
        $student = Student::with('user:id,name')->where('user_id', $request->user()->id)->firstOrFail();
        $lines = $this->fees->dueLines($student);
        return response()->json(['success' => true, 'data' => [
            'lines' => $lines->values(), 'total' => \App\Support\Money::format($lines->sum(fn ($l) => \App\Support\Money::toPaisa($l['amount']))),
            'receipts' => $this->receiptsOf($student),
        ]]);
    }

    private function receiptsOf(Student $student)
    {
        return FeePayment::where('student_id', $student->id)->with('feeCategory:id,name')->orderByDesc('paid_at')->orderBy('line_no')->get()
            ->groupBy('receipt_no')->map(fn ($lines, $no) => [
                'receipt_no' => $no, 'id' => $lines->first()->id, 'paid_at' => $lines->first()->paid_at?->toIso8601String(),
                'payment_method' => $lines->first()->payment_method,
                'total' => Money::format($lines->sum(fn ($l) => Money::toPaisa($l->paid_amount))),
                'lines' => $lines->map(fn ($l) => ['category' => $l->feeCategory?->name, 'period' => $l->month, 'paid_amount' => $l->paid_amount])->values(),
            ])->values();
    }

    /** GET /fees/categories (admin) */
    public function categories()
    {
        return FeeCategoryResource::collection(FeeCategory::withExists('payments')->orderBy('id')->get())->additional(['success' => true]);
    }

    /** POST /fees/categories (admin) */
    public function storeCategory(FeeCategoryRequest $request)
    {
        return (new FeeCategoryResource($this->fees->saveCategory($request->validated())))->additional(['success' => true])->response()->setStatusCode(201);
    }

    /** PUT /fees/categories/{id} (admin) - no delete route in R1: financial history points at categories (D32) */
    public function updateCategory(int $id)
    {
        $category = FeeCategory::findOrFail($id);          // a foreign id is a 404 before the input is checked
        $data = app(FeeCategoryRequest::class)->validated();
        return (new FeeCategoryResource($this->fees->saveCategory($data, $category)->loadExists('payments')))->additional(['success' => true]);
    }

    /** GET /fees/payments?from=&to=&payment_method=&student_id=&page= (admin, accountant): one row per receipt */
    public function payments(Request $request)
    {
        $f = $request->validate(['from' => 'nullable|date_format:Y-m-d', 'to' => 'nullable|date_format:Y-m-d|after_or_equal:from',
            'payment_method' => 'nullable|string|max:30', 'student_id' => 'nullable|integer', 'q' => 'nullable|string|max:60']);
        $page = $this->fees->receipts($f);
        $cancelled = \App\Models\FeeReceiptCancellation::whereIn('receipt_no', collect($page->items())->pluck('receipt_no'))->pluck('receipt_no')->all();
        return response()->json(['success' => true, 'data' => collect($page->items())->map(fn ($r) => [
            'id' => (int) $r->id, 'receipt_no' => $r->receipt_no, 'paid_at' => $r->paid_at ? \Illuminate\Support\Carbon::parse($r->paid_at)->toIso8601String() : null,
            'payment_method' => $r->payment_method, 'total' => Money::format(Money::toPaisa((string) $r->total)), 'lines' => (int) $r->line_count,
            'student' => ['id' => $r->student_id, 'student_id' => $r->student?->student_id, 'name' => $r->student?->user?->name],
            'cancelled' => in_array($r->receipt_no, $cancelled, true),   // D325 RCT.3
        ])->values(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    /** GET /fees/report?month=&program_id=&fee_category_id= (admin) */
    public function report(Request $request)
    {
        $f = $request->validate(['month' => 'nullable|date_format:Y-m', 'program_id' => 'nullable|integer', 'fee_category_id' => 'nullable|integer']);
        return response()->json(['success' => true, 'data' => $this->fees->monthlyReport($f['month'] ?? now()->format('Y-m'),
            isset($f['program_id']) ? (int) $f['program_id'] : null, isset($f['fee_category_id']) ? (int) $f['fee_category_id'] : null)]);
    }

    private function reachableStudent(Request $request, int $id): Student
    {
        $user = $request->user();
        if (!in_array($user->role, ['admin', 'accountant', 'parent', 'institution_staff'], true)) abort(403);
        $student = Student::with('user:id,name')->findOrFail($id);
        // another family's child in the SAME institution: 403 as the walking-skeleton spec (S6) says; another institution's: 404 (tenant scope)
        if ($user->role === 'parent' && !ParentStudent::where('parent_user_id', $user->id)->where('student_id', $student->id)->exists()) {
            abort(403);
        }
        return $student;
    }

    /** D324 FEE.2: what the receipt's dues came to, the discount, what is left, and where an earlier / later balance went */
    private function receiptBalance(int $studentId, string $receiptNo, $lines): array
    {
        $left = 0; $owed = 0; $off = 0;
        foreach ($lines as $l) {
            if ($l->status === 'reversed') continue;
            $same = FeePayment::where('student_id', $studentId)->where('fee_category_id', $l->fee_category_id)->where('month', $l->month)->where('enrollment_id', $l->enrollment_id);
            // everything paid on this due up to and including this line (reversal lines are negative, D32)
            $paidSoFar = Money::toPaisa((string) (clone $same)->where('id', '<=', $l->id)->sum('paid_amount'));
            $lineLeft = $l->status === 'waived' ? 0 : max(0, Money::toPaisa((string) $l->amount) - Money::toPaisa((string) $l->discount) - $paidSoFar);
            // the discount given on THIS receipt: the line's discount less what the due's previous line already carried
            $before = (clone $same)->where('id', '<', $l->id)->where('status', '!=', 'reversed')->orderByDesc('id')->value('discount');
            $given = max(0, Money::toPaisa((string) $l->discount) - ($before === null ? 0 : Money::toPaisa((string) $before)));
            $left += $lineLeft;
            $owed += $lineLeft + Money::toPaisa((string) $l->paid_amount) + $given;
            $off += $given;
        }
        $to = \App\Models\FeeReceiptCarry::where('from_receipt_no', $receiptNo)->orderBy('id')->value('to_receipt_no');
        return [
            'dues_total' => Money::format($owed), 'discount_total' => Money::format($off),
            'balance' => Money::format($to ? 0 : $left), 'balance_left' => Money::format($left),
            'carried_to' => $to,
            'carried_from' => \App\Models\FeeReceiptCarry::where('to_receipt_no', $receiptNo)->orderBy('id')->get(['from_receipt_no', 'amount'])
                ->map(fn ($c) => ['receipt_no' => $c->from_receipt_no, 'amount' => Money::format(Money::toPaisa((string) $c->amount))])->values(),
        ];
    }

    /** D324 FEE.4: the receipt's head - name, address, phone and the logo (data URI, so a JPG copy carries it) */
    public function receiptInstitution(PdfService $pdf, array $receipt = []): array
    {
        $i = Tenancy::current();
        $c = app(\App\Services\InstitutionSettings::class)->contactFor($i);   // D328 CONT.1
        return ['name' => $this->receiptNames($receipt)['name'] ?? $i->name, 'address' => $c['address'], 'phone' => implode(', ', $c['phones']) ?: null, 'phones' => $c['phones'], 'email' => $c['email'], 'logo' => $pdf->logoDataUri($i->logo_path)];
    }

    /** CONT.1: the institution's names on the day of the payment, when it has been renamed since */
    private function receiptNames(array $receipt): ?array
    {
        return empty($receipt['paid_at']) ? null : app(\App\Services\InstitutionNames::class)->on(Tenancy::current(), \Illuminate\Support\Carbon::parse($receipt['paid_at']));
    }

    /** D328 RCT.5: the student's enrollment in the academic year of the payment date (the latest such), when no line carries one */
    private function receiptEnrollment(FeePayment $p): ?\App\Models\Enrollment
    {
        if (!$p->student_id || !$p->paid_at) return null;
        $day = \Illuminate\Support\Carbon::parse($p->paid_at)->toDateString();
        $years = \App\Models\AcademicYear::whereDate('start_date', '<=', $day)->whereDate('end_date', '>=', $day)->pluck('id');
        return $years->isEmpty() ? null : \App\Models\Enrollment::where('student_id', $p->student_id)->whereIn('academic_year_id', $years)
            ->with(['batch.program:id,name', 'batch.group:id,name'])->orderByDesc('id')->first();
    }

    /** academic years that contain the day */
    private function yearsOn(string $day)
    {
        return \App\Models\AcademicYear::whereDate('start_date', '<=', $day)->whereDate('end_date', '>=', $day)->pluck('id');
    }

    /** the student's class place (year_students, not cancelled) in one of the years, the latest such */
    private function receiptPlace(?int $studentId, $years): ?\App\Models\YearStudent
    {
        if (!$studentId || $years->isEmpty()) return null;
        return \App\Models\YearStudent::where('student_id', $studentId)->whereIn('academic_year_id', $years)->where('status', '!=', 'cancelled')
            ->with(['program:id,name', 'group:id,name', 'batch.group:id,name'])->orderByDesc('id')->first();
    }

    /** the class place in the academic year of the fee paid (a line's period "YYYY" or "YYYY-MM"), as receiptFeeYearEnrollment */
    private function receiptFeeYearPlace(?int $studentId, $lines): ?\App\Models\YearStudent
    {
        foreach ($lines as $l) {
            $m = (string) $l->month;
            if (preg_match('/^(\d{4})-(\d{2})$/', $m, $x)) $years = $this->yearsOn("{$x[1]}-{$x[2]}-01");
            elseif (preg_match('/^\d{4}$/', $m)) $years = \App\Models\AcademicYear::whereYear('start_date', '<=', (int) $m)->whereYear('end_date', '>=', (int) $m)->pluck('id');
            else continue;
            if ($p = $this->receiptPlace($studentId, $years)) return $p;
        }
        return null;
    }

    /** D329 RCT.6: the student's enrollment in the academic year of the fee paid (a line's period "YYYY" or "YYYY-MM"), the latest such */
    private function receiptFeeYearEnrollment(?int $studentId, $lines): ?\App\Models\Enrollment
    {
        if (!$studentId) return null;
        foreach ($lines as $l) {
            $m = (string) $l->month;
            if (preg_match('/^(\d{4})-(\d{2})$/', $m, $x)) {
                $day = "{$x[1]}-{$x[2]}-01";
                $years = \App\Models\AcademicYear::whereDate('start_date', '<=', $day)->whereDate('end_date', '>=', $day)->pluck('id');
            } elseif (preg_match('/^\d{4}$/', $m)) {
                $years = \App\Models\AcademicYear::whereYear('start_date', '<=', (int) $m)->whereYear('end_date', '>=', (int) $m)->pluck('id');
            } else continue;
            $e = $years->isEmpty() ? null : \App\Models\Enrollment::where('student_id', $studentId)->whereIn('academic_year_id', $years)
                ->with(['batch.program:id,name', 'batch.group:id,name'])->orderByDesc('id')->first();
            if ($e) return $e;
        }
        return null;
    }

    /** D328 RCT.5: the slogan in the user's language, falling back to the other one */
    private function receiptFooter(): string
    {
        $f = (Tenancy::current()->settings ?? [])['fees'] ?? [];
        $bn = trim((string) ($f['receipt_footer'] ?? '')); $en = trim((string) ($f['receipt_footer_en'] ?? ''));
        return app()->getLocale() === 'en' ? ($en ?: $bn) : ($bn ?: $en);
    }

    /** one receipt (all its lines); also the QR page's (D324 FEE.4) */
    public function receiptData(string $receiptNo): array
    {
        $lines = FeePayment::where('receipt_no', $receiptNo)->with(['feeCategory:id,name', 'batch:id,name', 'student.user:id,name', 'enrollment.batch.program:id,name', 'enrollment.batch.group:id,name'])->orderBy('line_no')->get();
        $first = $lines->first();
        // D301: class, section and roll of the receipt's first line with an enrollment; the collector's name for the signature line
        $enr = $lines->first(fn ($l) => $l->enrollment)?->enrollment ?? $this->receiptEnrollment($first);   // D328 RCT.5: else the payment year's
        // the payment year's class place (year_students: admitted or promoted, no section enrollment yet) before the fee year (owner 2026-12-19)
        $place = $enr ? null : $this->receiptPlace($first->student_id, $first->paid_at ? $this->yearsOn(\Illuminate\Support\Carbon::parse($first->paid_at)->toDateString()) : collect());
        $enr ??= $place ? null : $this->receiptFeeYearEnrollment($first->student_id, $lines);           // D329 RCT.6: else the fee's year
        $place ??= $enr ? null : $this->receiptFeeYearPlace($first->student_id, $lines);
        $total = Money::format($lines->sum(fn ($l) => Money::toPaisa($l->paid_amount)));
        $original = $first->reverses_id ? FeePayment::findOrFail($first->reverses_id)->receipt_no : null;
        $refunded = Money::format(-Money::toPaisa(FeePayment::whereIn('reverses_id', $lines->pluck('id'))->sum('paid_amount')));
        return [
            'is_refund' => $original !== null, 'original_receipt_no' => $original, 'refunded_amount' => $refunded,
            'id' => $first->id, 'receipt_no' => $receiptNo, 'paid_at' => $first->paid_at?->toIso8601String(), 'payment_method' => $first->payment_method,
            'student' => ['id' => $first->student_id, 'student_id' => $first->student?->student_id, 'name' => $first->student?->user?->name],
            'lines' => $lines->map(fn ($l) => [
                'line_no' => $l->line_no, 'category' => $l->feeCategory?->name, 'batch' => $l->batch?->name, 'period' => $l->month,
                'amount' => $l->amount, 'discount' => $l->discount, 'paid_amount' => $l->paid_amount, 'status' => $l->status,
            ])->values(),
            'total' => $total,
            ...$this->receiptBalance($first->student_id, $receiptNo, $lines),
            'class' => $enr?->batch?->program?->name ?? $place?->program?->name, 'section' => $enr?->batch?->name ?? $place?->batch?->name,
            // D401 (3): a school's class — group — section — session, with the student's own board session
            'place' => \App\Support\SectionName::applies() ? \App\Support\SectionName::title($enr?->batch ?? $place?->batch, \App\Support\SectionName::sessionOf($enr)) : null,
            // owner 2026-12-19: the group (science / humanities / business, classes 9-12) when there is one; D296 Class - Group - Section
            'group' => $enr?->batch?->group?->name ?? $place?->group?->name ?? $place?->batch?->group?->name,
            'roll' => $enr?->roll_no ?? $place?->roll_no,
            'collector' => $first->collected_by ? \App\Models\User::whereKey($first->collected_by)->value('name') : null,
            'total_words' => \App\Support\AmountInWords::taka($total, app()->getLocale()),
            // D325 RCT.3: cancelled (with the reason and, when corrected, the new receipt) / the receipt this one corrects
            'cancellation' => ($c = \App\Models\FeeReceiptCancellation::where('receipt_no', $receiptNo)->first())
                ? ['reason' => $c->reason, 'reversal_receipt_no' => $c->reversal_receipt_no, 'new_receipt_no' => $c->new_receipt_no, 'at' => $c->created_at?->toIso8601String()] : null,
            'next_due_date' => $first->next_due_date ? \Illuminate\Support\Carbon::parse($first->next_due_date)->toDateString() : null,   // D325 RCT.4
            'corrects' => \App\Models\FeeReceiptCancellation::where('new_receipt_no', $receiptNo)->value('receipt_no'),
            'footer' => $this->receiptFooter(),   // D325 RCT.1; D328 RCT.5: in the user's language
        ];
    }

    /** D325 RCT.3 POST /fees/receipts/cancel {receipt_no, reason}: the admin, or a person with the receipts page to edit */
    public function cancelReceipt(Request $request)
    {
        $data = $request->validate(['receipt_no' => 'required|string|max:50', 'reason' => 'required|string|min:3|max:500']);
        $row = app(\App\Services\FeeReceiptCancelService::class)->cancel($data['receipt_no'], trim($data['reason']), $request->user());
        return response()->json(['success' => true, 'data' => $this->receiptData($row->receipt_no)]);
    }
}
