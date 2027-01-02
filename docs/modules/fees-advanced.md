# Advanced Fee Management

## Student ID Auto-Generation (Revision 7)
প্রতিষ্ঠানভিত্তিক unique (`UNIQUE (institution_id, student_id)`), এবং একসাথে দুটি ভর্তি/import হলেও duplicate নয় — তাই institution row লক করে (transaction-এর ভেতরে কল করতে হবে)।
```php
// Services/StudentService.php
public function generateStudentId(): string
{
    $institution = app('currentInstitution');
    Institution::whereKey($institution->id)->lockForUpdate()->value('id');          // serialise numbering per institution
    $prefix = strtoupper(substr($institution->slug, 0, 3)) . '-' . date('Y') . '-';  // e.g. DHA-2026-
    $last = Student::withTrashed()->where('student_id', 'like', $prefix . '%')->orderByDesc('student_id')->value('student_id');
    return $prefix . str_pad($last ? ((int) substr($last, -4)) + 1 : 1, 4, '0', STR_PAD_LEFT);   // DHA-2026-0001 (resets each year)
}
```
(`withTrashed()` — মুছে-ফেলা ছাত্রের ID আবার দেওয়া যাবে না।)

## Receipt Number
রসিদ নম্বর `FeeService::nextReceiptNo()` (transaction + institution row lock; `docs/templates/laravel-core-files.md`)। এখানে আলাদা কোনো `generateReceiptNo()` নেই — পুরনোটি "শেষ row পড়ে +১" করত এবং দুই কাউন্টারে একসাথে আদায়ে একই নম্বর দিত।

## Invoice Number (SaaS Subscription)
```php
public function generateInvoiceNumber(): string {
    $lastInvoice = SubscriptionInvoice::orderBy('id','desc')->first();
    $sequence = $lastInvoice
        ? ((int) substr($lastInvoice->invoice_number, -5)) + 1
        : 1;
    return 'INV-' . date('Y') . '-' . str_pad($sequence, 5, '0', STR_PAD_LEFT);
    // Result: INV-2025-00001
}
```

## Fee Waiver Approval Workflow
```
ছাত্রের অভিভাবক/Admin → Waiver আবেদন করেন
  POST /fees/waivers
  { student_id, fee_category_id, waiver_type, waiver_amount, reason }

Accountant/Admin → Waiver list দেখেন
  GET /fees/waivers?status=pending

Admin → অনুমোদন বা প্রত্যাখ্যান
  PATCH /fees/waivers/{id}/approve { approved_amount }
  PATCH /fees/waivers/{id}/reject  { rejection_reason }

অনুমোদনের পর:
  → Fee collection-এ discount স্বয়ংক্রিয় প্রযোজ্য হয়
  → Parent/Student-কে SMS notification যায়
```

```php
// FeeWaiverService.php
public function approve(int $waiverId, float $approvedAmount): FeeWaiver {
    $waiver = FeeWaiver::findOrFail($waiverId);
    $waiver->update([
        'status'       => 'approved',
        'waiver_amount'=> $approvedAmount,
        'approved_by'  => auth()->id(),
        'approved_at'  => now(),
    ]);
    // Send SMS
    $this->smsService->send(
        $waiver->student->guardian_phone,
        "{$waiver->student->name}-এর ফি মওকুফ অনুমোদিত হয়েছে। পরিমাণ: ৳{$approvedAmount}"
    );
    return $waiver;
}
```

## Sibling Discount
```php
// Discount when siblings are in the same institution
public function calculateSiblingDiscount(int $studentId): float {
    $student  = Student::findOrFail($studentId);
    $siblings = Student::where('guardian_phone', $student->guardian_phone)
                       ->where('id', '!=', $studentId)
                       ->where('status', 'active')
                       ->count();
    return match(true) {
        $siblings >= 2 => 20.0,  // ৩য় সন্তান: ২০% ছাড়
        $siblings == 1 => 10.0,  // ২য় সন্তান: ১০% ছাড়
        default        => 0.0,
    };
}
```

## Late Fee Calculation
```php
// Fine if monthly fee is paid after the due date
public function calculateLateFee(string $month, \DateTime $paymentDate): float {
    $dueDay = 10; // প্রতি মাসের ১০ তারিখ deadline
    $monthDate = \DateTime::createFromFormat('Y-m', $month);
    $dueDate   = $monthDate->modify("day {$dueDay}");

    if ($paymentDate <= $dueDate) return 0.0;

    $lateDays = $paymentDate->diff($dueDate)->days;
    $perDayFine = 5.00; // প্রতিদিন ৫ টাকা
    $maxFine    = 100.00;
    return min($lateDays * $perDayFine, $maxFine);
}
```

## Bank / Cheque Payment Handling
```php
// Add to payment_method in fee_payments table:
// ENUM: 'cash','bkash','nagad','card','bank_transfer','cheque'

// Bank Transfer:
// Accountant verifies manually
// Needs bank_reference_no, bank_name, transfer_date fields

// Cheque:
// Needs cheque_no, bank_name, cheque_date, clearance_date fields
// status: 'pending_clearance' → 'cleared' বা 'bounced'

// Extra columns in fee_payments table:
ALTER TABLE fee_payments
    ADD COLUMN payment_reference VARCHAR(100) NULL,  -- bank ref / cheque no
    ADD COLUMN payment_bank VARCHAR(100) NULL,
    ADD COLUMN payment_date DATE NULL,
    ADD COLUMN clearance_status ENUM('na','pending','cleared','bounced') DEFAULT 'na';
```

## Program- / Batch-wise Fee Structure (Revision 7)
একই fee category-র ভিন্ন অঙ্ক program বা batch ভেদে — `fee_structures` (`batch_id = 0` = পুরো program, `> 0` = নির্দিষ্ট batch)। অঙ্ক নির্ধারণ **একটিই function**: `FeeService::resolveAmount(Enrollment, FeeCategory)` (ক্রম: `fee_override` > `batches.monthly_fee` > batch-এর structure > program-এর structure > category-র default; `program_specific` category-তে structure না থাকলে প্রযোজ্য নয়)। পুরনো `getStudentFeeAmount(studentId, categoryId)` নেই — কারণ coaching-এ একজন student-এর একাধিক enrollment, তাই "student-এর অঙ্ক" অর্থহীন; অঙ্ক সবসময় enrollment-এর। উদাহরণ: Class 1–5 = ৳৩০০, Class 6–10 = ৳৫০০ → প্রতিটি Program-এ একটি `fee_structures` row।

## Parent-Child Linking (Multiple Children)
```php
// One Parent's multiple children

// Create parent user at enrollment, or link to existing.
// Call this ONLY when the parent role exists for the institution type AND the portal is on:
//   in_array('parent', config("institution_types.{$type}.roles")) && ($type !== 'private_batch' || settings.student_portal)
// For private_batch (portal off) the guardian phone stays on students.guardian_phone and no parent user is created.
public function linkParent(int $studentId, array $parentData): void {
    // Does a parent account already exist for this phone number?
    $parentUser = User::where('phone', $parentData['guardian_phone'])
                      ->where('role', 'parent')
                      ->where('institution_id', app('currentInstitution')->id)
                      ->first();

    if (!$parentUser) {
        // R6: NEVER use the phone number as the password. Random password + forced change; the parent
        // sets their own password through "Forgot password" -> OTP to the phone (docs/AUTHORIZATION.md).
        $parentUser = User::create([
            'name'      => $parentData['father_name'] ?? $parentData['mother_name'],
            'phone'     => $parentData['guardian_phone'],
            'email'     => $parentData['guardian_email'] ?? null,
            'password'  => bcrypt(\Illuminate\Support\Str::random(16)),
            'must_change_password' => 1,
            'role'      => 'parent',
            'institution_id' => app('currentInstitution')->id,
        ]);
    }

    // Linking
    ParentStudent::firstOrCreate([
        'parent_user_id' => $parentUser->id,
        'student_id'     => $studentId,
        'institution_id'      => app('currentInstitution')->id,
    ], ['relationship' => 'guardian', 'is_primary' => true]);
}

// Child switcher on Parent Dashboard
// GET /parent/children → list of all children
// Store parent's selected child_id in session/localStorage
```

## Admission fee and discounts (D275)
> মালিকের সিদ্ধান্ত D275 (2026-12-10)। এই অংশ ওপরের "Fee Waiver Approval Workflow"-এর API ও ভূমিকা প্রতিস্থাপন করে; `fee_waivers`-এর পুরনো কলামগুলো থাকে। কাজ: ADF.1 (এই অংশ ও schema) → ADF.2 → ADF.3 → ADF.4।

### ১. আবেদন বা রেজিস্ট্রেশনে কোনো ফি নেই
ভর্তির আবেদন (ওয়েবসাইট বা অফিস) ও রেজিস্ট্রেশনে ফি নেই। D209-এর আবেদন-ফি বন্ধ: নতুন বা আবার খোলা admission cycle-এর `application_fee` সবসময় `0.00` (client-এর পাঠানো অঙ্ক উপেক্ষিত), ফর্মে ফি-এর ঘর নেই। আগে নেওয়া `lead_payments` রসিদ থাকে (D32)।

### ২. ভর্তি চূড়ান্ত করার ফি ও "ভর্তি অসম্পূর্ণ"
- প্রতিষ্ঠান `frequency` `once` বা `yearly` এমন এক বা একাধিক fee category-কে "ভর্তি চূড়ান্ত করতে লাগে" চিহ্ন দিতে পারে: `fee_categories.completes_admission = 1` (যেমন ভর্তি ফি, সেশন ফি)। `monthly` category-তে এই চিহ্ন নয় (422 `completes_admission_frequency`)।
- প্রযোজ্য অঙ্ক `FeeService::resolveAmount(Enrollment, FeeCategory)` দিয়ে (ওপরের "Program- / Batch-wise Fee Structure")। শ্রেণির জন্য ঐ বছরের অঙ্ক না থাকলে (null বা 0) সেই category ভর্তি আটকায় না — প্রতি বছর প্রতি শ্রেণির ফি থাকা বা না থাকা প্রতিষ্ঠানের ইচ্ছা।
- কোনো ছাত্রকে batch-এ ভর্তি করার সময় (`POST /students`, lead থেকে convert/admit, import) যদি অন্তত একটি চিহ্নিত category-র প্রযোজ্য অঙ্ক `> 0` থাকে, তার enrollment `status = 'pending'` (ভর্তি অসম্পূর্ণ) হয়ে তৈরি হয়; না থাকলে আগের মতো `active`। batch ছাড়া ভর্তিতে enrollment নেই, তাই ভর্তি সাথে সাথে সম্পূর্ণ।
- `pending` enrollment-এর ছাত্র: class/batch তালিকা, হাজিরা, পরীক্ষা ও ফল, admit/ID card, promotion, routine-এর ছাত্র-গণনায় **নেই** (এগুলো `active` enrollment দেখে); ছাত্র ও অভিভাবকের login ও portal-এর অনুরোধ 403 `admission_incomplete`। ছাত্রের তথ্য, ছবি, সম্মতি সংরক্ষিত থাকে; admin/হিসাবরক্ষক তাকে ছাত্র-তালিকায় (`GET /students?admission=incomplete`) ও ফি-সংগ্রহে দেখেন।
- `pending` enrollment-এর বকেয়া (`FeeService::dueLines`) = শুধু চিহ্নিত category-গুলোর ঐ period-এর বকেয়া (`once` → `once`, `yearly` → ভর্তির বছর)। মাসিক ফি তখনো জমে না।
- প্রতিটি চিহ্নিত বকেয়া পুরো পরিশোধ, বা অনুমোদিত ছাড়ে ০ হলে, একই transaction-এ enrollment `active` হয় (`enrolled_at` অপরিবর্তিত), `AuditLog` `admission.completed`; ছাত্রের login তখন থেকে চলে। ফেরত (refund) দিলে ভর্তি আবার অসম্পূর্ণ হয় না — সেটা প্রধান শিক্ষকের সিদ্ধান্ত (ভর্তি বাতিল = enrollment `dropped`)।
- আগে থেকে ভর্তি ছাত্ররা `active`-ই থাকে; কোনো migration তাদের বদলায় না।

### ৩. ছাড় (`fee_waivers`)
প্রতিটি ছাড় বা ছাড়ের অনুরোধ `fee_waivers`-এর একটি সারি; কোনো সারি মোছা হয় না (D32), শেষ করা = `closed_at` ও `valid_until`।

| কলাম | অর্থ |
|---|---|
| `fee_category_id` | কোন খাতে (ভর্তি ফি, সেশন ফি, মাসিক বেতন …) |
| `waiver_type` | `full` (১০০%), `partial`, `sibling_discount` |
| `waiver_amount` / `waiver_percentage` | ঠিক একটি দেওয়া থাকে: টাকায় বা শতাংশে (০.০১–১০০); `full` = `waiver_percentage` ১০০ |
| `period` | একটি নির্দিষ্ট বকেয়া: `once`, `YYYY` বা `YYYY-MM`। `NULL` = মেয়াদের মধ্যে প্রতিটি মাস (শুধু `monthly` category-তে; `once`/`yearly`-তে `period` লাগবে, না হলে 422 `waiver_period_required`) |
| `valid_from`, `valid_until` | মাসিক ছাড়ের মেয়াদ (ছাড় দেওয়ার সময় বেছে নেওয়া): "এই শিক্ষাবর্ষ" → `valid_until` = চলতি `academic_years.end_date` (শিক্ষাবর্ষ না থাকলে ৩১ ডিসেম্বর), "নির্দিষ্ট তারিখ পর্যন্ত" → সেই তারিখ, "সব সময়" → `NULL` (বদলানো বা শেষ না করা পর্যন্ত)। একটি মাস মেয়াদে পড়ে যদি মাসটির প্রথম দিন `valid_from`-এর মাসের প্রথম দিন বা পরে এবং `valid_until` (থাকলে) বা আগে হয় |
| `status` | `pending` → `approved` / `rejected` |
| `requested_by`, `approved_by`, `approved_at`, `rejection_reason`, `closed_at`, `closed_by` | কে, কবে, কেন |

- **হিসাব:** একটি বকেয়া লাইনের ছাড় = সেই ছাত্র, category ও period-এ প্রযোজ্য সব `approved`, শেষ-না-হওয়া ছাড়ের যোগফল (শতাংশ = মোট অঙ্কের শতাংশ, `Money`, ROUND_HALF_UP, দুই দশমিক) + বৃত্তির ছাড় (`ScholarshipService`), সর্বোচ্চ লাইনের মোট অঙ্ক পর্যন্ত — ছাড় কখনো বকেয়াকে ঋণাত্মক করে না। একটি `FeeService::discountFor`-ই এটি হিসাব করে; রসিদ, বকেয়া-তালিকা ও রিপোর্টে মোট, ছাড় ও পরিশোধ আলাদা দেখায় (`fee_payments.amount`, `discount`, `paid_amount`)।
- **ভর্তির সময়:** ভর্তি ফর্মে (admin) চিহ্নিত category-তে ও মাসিক বেতনে ছাড় দেওয়া যায় — ছাত্র তৈরির একই transaction-এ `approved` ছাড়ের সারি। সব চিহ্নিত category-তে ১০০% ছাড় হলে ভর্তি সাথে সাথে সম্পূর্ণ (§২)। সব চিহ্নিত category ও মাসিক বেতনে ১০০% = **বিনামূল্যে ভর্তি**।
- **ফি নেওয়ার সময়:** `POST /fees/collect`-এ admin কোনো লাইনে `discount` (টাকা) দিতে পারেন — একই transaction-এ সেই লাইনের `period`-সহ একটি `approved` সারি, আর `fee_payments.discount`-এ সেই অঙ্ক।
- **কে:** প্রধান শিক্ষক (`admin`) যেকোনো ছাড় সরাসরি দেন (`approved`)। ফি নিতে পারেন এমন অন্যরা — `accountant`, `staff.fee_waiver.request` দায়িত্বের কর্মকর্তা, বিভাগ-মোডে সেই দায়িত্বের শিক্ষক (D206; নিজের সন্তান বা নিজের বিষয়ে নয়, 403 `own_matter`) — শুধু অনুরোধ করেন (`pending`); অনুমোদন না হওয়া পর্যন্ত কিছু বদলায় না, কাউন্টারে পুরো অঙ্ক নেওয়া হয়। `POST /fees/collect`-এ তাঁদের `discount` পাঠানো 403 `discount_needs_approval`। অনুমোদন, প্রত্যাখ্যান ও শেষ করা শুধু `admin`; অনুমোদনে অঙ্ক কমানো যায়, বাড়ানো নয় (422 `waiver_exceeds_request`)।
- অনুমোদন, প্রত্যাখ্যান, শেষ করা ও ভর্তির সময়ের ছাড় `AuditLog`-এ (`fee_waiver.created|approved|rejected|ended`; লগে নাম/ফোন/অঙ্ক নয় — শুধু id)। ছাড়ের জন্য কোনো SMS নেই।

### ৪. API
| Method | Endpoint | ভূমিকা | বর্ণনা |
|---|---|---|---|
| GET | `/fees/waivers?status=&student_id=` | admin, accountant; staff `staff.fee_waiver.index` | ছাড় ও অনুরোধের তালিকা |
| POST | `/fees/waivers` | admin (→ `approved`); accountant, staff `staff.fee_waiver.request` (→ `pending`) | `{student_id, fee_category_id, basis: amount\|percent, value, period?, validity?: year\|until\|always, valid_until?, reason}` |
| PATCH | `/fees/waivers/{id}/approve` | admin | `{value?}` — অনুরোধের সমান বা কম |
| PATCH | `/fees/waivers/{id}/reject` | admin | `{rejection_reason}` |
| PATCH | `/fees/waivers/{id}/end` | admin | এখন থেকে ছাড় বন্ধ (`closed_at`; ভবিষ্যতের মাসে প্রযোজ্য নয়) |
| POST/PUT | `/fees/categories` | admin | নতুন ঘর `completes_admission` (শুধু `once`/`yearly`) |
| POST | `/students` | admin, staff `staff.student.store` | নতুন ঐচ্ছিক `waivers: [{fee_category_id, basis, value, period?, validity?, valid_until?}]` (শুধু admin) |
| POST | `/fees/collect` | admin, accountant, staff | লাইনে ঐচ্ছিক `discount` (শুধু admin) |
| GET | `/students?admission=incomplete` | admin, accountant, staff | ভর্তি অসম্পূর্ণ ছাত্ররা; `StudentResource.admission_complete` |

Module: `fees` (ছাড়, চিহ্ন, সংগ্রহ); ভর্তি `students`। ত্রুটি: `docs/API-ERRORS.md` "Admission fee and discounts (D275)"।
