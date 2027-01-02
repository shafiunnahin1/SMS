# Release 3 — টাকা ও মানুষ (Money & People)

> **আপনার সিদ্ধান্ত:** "আমার এখন R3 প্রয়োজন; R3 কমপ্লিট করে কোডিং শুরু করব।" তাই R3-কে Release 1-এর মতো সম্পূর্ণ করা হয়েছে: স্কোপ, নির্ভরতা, ধাপ-ধরে এজেন্ট-পরিকল্পনা (`docs/AGENT-PLAN-R3.md`, স্বয়ংক্রিয় তৈরি), গ্রহণ-শর্ত। মেশিন-পাঠ্য রূপ: `docs/release/r3-scope.json` (`verify.py` এই ফাইলের সংখ্যা মেলায়)।
> লক্ষ্য-গ্রাহক আগে বেসরকারি প্রতিষ্ঠান (D43); সরকারি/এমপিও ঐচ্ছিক (D44)। **কোনো সময়/খরচ-অনুমান নেই।**

## ১. আকার (গুনে পাওয়া)
| | R3 |
|---|---|
| ডেটাবেস টেবিল | **36** (+ পূর্বশর্ত `expenses` ১টি) |
| মডিউল-কী | **6** (`cashbook`, `hr_payroll`, `teacher_attendance`, `inventory`, `accounting`, `donations`) + পূর্বশর্ত `expenses` |
| Task (ধাপ) | **18** |
| Route | **150** (+ `expenses`-এর 6টি) |
| আলাদা পরীক্ষা | **68** |
| মেনু-পাতা | **28** |

## ২. R3-এ কী আছে
| বিষয় | কী |
|---|---|
| **ক্যাশবুক** | দৈনিক নগদ আয়-ব্যয় (ফি-রসিদ + খরচ), day-end close, বন্ধ দিনে পরিবর্তন আটকানো |
| **রিফান্ড** | ফি ফেরত: আবেদন → অনুমোদন → পরিশোধ; রসিদ মোছা যায় না, রিফান্ড নতুন সারি; subscription execution D55/D84 অনুযায়ী deferred (fail-closed regression retained) |
| **কর্মচারী ও ছুটি** | অ-শিক্ষক কর্মচারী, শিক্ষক-কর্মচারীর উপস্থিতি, ছুটির ধরন ও আবেদন |
| **বেতন (payroll)** | তারিখ-ভিত্তিক বেতন-কাঠামো, ইনক্রিমেন্ট, বোনাস, জরিমানা/ওভারটাইম, অগ্রিম/ঋণ, মাসিক run, maker-checker অনুমোদন, payslip PDF, PF, চূড়ান্ত নিষ্পত্তি |
| **স্টোর/ইনভেন্টরি** | পণ্য, আসা-যাওয়া, গড়-ব্যয়, বিক্রয়-রসিদ (Pro+ plan) |
| **হিসাব-খাত** | ডবল-এন্ট্রি খতিয়ান, স্বয়ংক্রিয় ভাউচার, ব্যাংক-মিলকরণ, বাজেট, শুরুর-জের, সময়-লক (Pro+ plan, ডিফল্ট নগদ-ভিত্তিক) |
| **দান ও তহবিল** | দাতা, তহবিল, প্রচারণা, দানের রসিদ; তহবিলের বেশি খরচ আটকানো (ঐচ্ছিক মডিউল) |

## ৩. R1 → R3 সরাসরি যাওয়া যায় (R1.1/R2 ছাড়া)
নির্ভরতা-বন্ধ গুনে দেখা হয়েছে: R3-এর 29টি টেবিলের **কোনো বাধ্যতামূলক (NOT NULL) রেফারেন্স R1-এর বাইরের টেবিলে যায় না।** একমাত্র ব্যবহারিক পূর্বশর্ত **`expenses`** (R1.1-এর খরচ-মডিউল), কারণ ক্যাশবুক দিনের খরচ ধরে — তাই `R3.1`-এ আছে; R1.1-এ আগে বানানো হয়ে থাকলে ওই ধাপ বাদ।
**আপনার বাছাই:** R1.1 বা R2 না করেও R3 করা যায়; কিন্তু নোটিশ, অনলাইন ফি-পেমেন্ট, ছাত্র-লগইন তখনো থাকবে না। এগুলো R3-এর **শর্ত নয়**, শুধু আপনার অগ্রাধিকার।
ঐচ্ছিকভাবে পরে সংযোগ হয়: বদলি-শিক্ষক (R2) থাকলে "অতিরিক্ত ক্লাস" ওভারটাইম স্বয়ংক্রিয়; অনলাইন-পেমেন্ট (R2) থাকলে তার রিফান্ড; না থাকলে ওই শাখা নিষ্ক্রিয়, কিছু ভাঙে না।

## ৪. ধাপ-তালিকা
| Task | কী | নির্ভর করে | টেবিল | route | পরীক্ষা |
|---|---|---|---|---|---|
| `R3.0` | পূর্বশর্ত ও রিলিজ-গেট (R3-এর জন্য) | — | 0 | 0 | 1 |
| `R3.1` | খরচ (expenses) — ক্যাশবুকের পূর্বশর্ত | R3.0 | 1 | 6 | 0 |
| `R3.2` | দৈনিক ক্যাশবুক ও day-end close | R3.1 | 1 | 5 | 4 |
| `R3.3` | ফি রিফান্ড ও reversal | R3.2 | 1 | 5 | 5 |
| `R3.4` | কর্মচারী, উপস্থিতি ও ছুটি | R3.3 | 5 | 18 | 5 |
| `R3.5` | বেতন-কাঠামো, ইনক্রিমেন্ট ও বোনাস | R3.4 | 6 | 24 | 5 |
| `R3.6` | সমন্বয় (জরিমানা/ওভারটাইম) ও অগ্রিম/ঋণ | R3.5 | 2 | 10 | 1 |
| `R3.6a` | প্রতিষ্ঠান অনবোর্ডিং ও বিভাগভিত্তিক staff foundation | R3.6 | 6 | 20 | 4 |
| `R3.6b` | Staff department permission enforcement ও legacy profile migration | R3.6a | 0 | 2 | 4 |
| `R3.7` | Payroll run, payslip ও পরিশোধ | R3.6b | 2 | 12 | 7 |
| `R3.8` | ভবিষ্য তহবিল (PF), কর ও চূড়ান্ত নিষ্পত্তি | R3.7 | 1 | 4 | 3 |
| `R3.9` | স্টোর / ইনভেন্টরি | R3.2 | 2 | 9 | 6 |
| `R3.10` | হিসাব-খাত (Accounting) — double-entry | R3.3, R3.7, R3.9 | 5 | 20 | 13 |
| `R3.11` | দান ও তহবিল (ঐচ্ছিক মডিউল) | R3.10 | 4 | 21 | 6 |
| `R3.12` | R3-এর পাতা (ফ্রন্টএন্ড), ভূমিকাভেদে | R3.11 | 0 | 0 | 2 |
| `R3.13` | টাকা ও বেতন-তথ্যের নিরাপত্তা — সামগ্রিক যাচাই | R3.12 | 0 | 0 | 1 |
| `R3.14` | R3-এর কর্মক্ষমতা (ডেটা বাড়লে) | R3.13 | 0 | 0 | 1 |
| `R3.A` | R3 গ্রহণ-পরীক্ষা, তারপর চালু | R3.14 | 0 | 0 | 0 |

ক্রম প্রায় রৈখিক। `R3.9` (ইনভেন্টরি) শুধু ক্যাশবুকের (`R3.2`) পর, তাই বেতনের ধাপগুলোর সাথে সমান্তরালে চলতে পারে। পূর্ণ বিবরণ (DDL, route, পরীক্ষা, শেষ-শর্ত): `docs/AGENT-PLAN-R3.md`।

## ৫. R3-এ নেই (কখন)
| কী | কখন |
|---|---|
| কোচিং/প্রাইভেট ব্যাচের প্রতি-ক্লাস পারিশ্রমিক (`teacher_payouts`) | R2 (কোচিং-ধাপ 6.1) — আগে R3-এ ধরা ছিল, স্পেকের ধাপ অনুযায়ী R2-তে সরানো |
| উপস্থিতি-device (RFID/বায়োমেট্রিক) | R4 |
| লাইব্রেরি, পরিবহন, হোস্টেল, অনলাইন ক্লাস/কুইজ | R4 |
| অনলাইন ফি-পেমেন্ট (ও তার রিফান্ড) | R2 |
| ব্যাংক-disbursement API, Bangla QR, Nagad | R6 |
| D88 staff access | R3.6a/b-তে institution_staff identity ও department duties; R3.12-তে portals; পুরনো role label নিজে access দেয় না |

## ৬. বাইরের কাজ (আপনার/বিশেষজ্ঞের) — এগুলো ছাড়া এগোয় না
- ব্যাংক-disbursement ফাইলের আসল ফরম্যাট (TODO OD-bank-format)
- PF, উৎসে-কর, গ্র্যাচুইটি, ছুটি-নগদায়নের আইনি নিয়ম — আইনজীবী ও হিসাবরক্ষক
- হিসাব-তালিকা ও রিপোর্টের ফরম্যাট — একজন হিসাবরক্ষক/অডিটর
- হিসাব-পদ্ধতি: নগদ-ভিত্তিক না accrual (ডিফল্ট নগদ-ভিত্তিক)
- payslip/রিপোর্ট PDF-এর ইঞ্জিন (Spike S5c)

**সবচেয়ে গুরুত্বপূর্ণ:** PF, কর, গ্র্যাচুইটির আইনি নিয়ম স্পেকে **অনুমান করা নেই**। কর-মোড ডিফল্টে বন্ধ। একজন হিসাবরক্ষক ও আইনজীবীকে দিয়ে payroll-নিয়ম দেখিয়ে নেওয়া **প্রকাশ্য বিক্রির আগে বাধ্যতামূলক**।

## ৭. ঐচ্ছিক কাটছাঁট (R3a / R3b)
হিসাব-খাত ও দান বাকি R3 মডিউলের উপর নির্ভর করে, কিন্তু বাকিগুলো এদের ছাড়াই চলে। কাজ কমাতে চাইলে R3.10–R3.11 পরের দফায় সরানো যায় (R3a = R3.0–R3.9, R3.12–R3.14)।

## ৮. `config/release.php` — R3-এর জন্য
```php
// R3 cumulative: R1's 8 + expenses + the 6 R3 modules. Add R1.1 / R2 modules only when their code exists.
'modules' => ['students', 'enrollments', 'attendance', 'fees', 'exams', 'sms', 'reports', 'data_migration', 'question_bank', 'quiz', 'expenses', 'cashbook', 'hr_payroll', 'teacher_attendance', 'inventory', 'accounting', 'donations', 'ai_assistant', 'notices', 'admit_card', 'id_cards', 'routine', 'support', 'result_sheets', 'student_leave', 'period_attendance', 'substitution', 'leads', 'public_site', 'admission_cycle', 'promotion_tc', 'certificates', 'fee_installment', 'homework', 'academic_calendar', 'hifz', 'risk_alerts', 'online_payment', 'teacher_payouts', 'syllabus', 'library', 'transport', 'online_class', 'hostel', 'parent_meeting', 'health', 'behavior', 'scholarships', 'visitors', 'events', 'alumni', 'cpd', 'online_quiz', 'analytics', 'attendance_devices', 'multi_branch'],
// D90 target roles; runtime addition waits for R3.6a foundation tests.
'roles' => ['super_admin', 'admin', 'teacher', 'accountant', 'parent', 'content_writer', 'content_moderator', 'student', 'institution_staff'],
```

## ৯. গ্রহণ-শর্ত (সব সত্য হলে তবেই R3 চালু)
- [ ] দিনের শেষে ক্যাশবুক মিলিয়ে বন্ধ করা যায়; বন্ধ দিনে রসিদ/খরচ বদলানো যায় না; পুনরায় খোলা শুধু Admin ও নথিভুক্ত
- [ ] ফি রিফান্ড সীমা পেরোলে প্রত্যাখ্যাত; রিফান্ডের পর বকেয়া ঠিক; রিফান্ড-সারি অপরিবর্তনীয়
- [ ] কর্মচারী যোগ, শিক্ষক-কর্মচারীর উপস্থিতি, ছুটি আবেদন → অনুমোদন; অবৈতনিক ছুটি বেতনে কাটে
- [ ] তারিখ-ভিত্তিক বেতন-কাঠামো, ব্যাচ-ইনক্রিমেন্ট (আগে preview), বোনাস-স্কিম
- [ ] payroll run: ১৭টি fixture পয়সা-পর্যন্ত মেলে; যে বানায় সে অনুমোদন করে না; অনুমোদিত run অপরিবর্তনীয়; payslip PDF (বাংলা ঠিক)
- [ ] অগ্রিম কিস্তিতে কাটে; জরিমানা/ওভারটাইম সমন্বয় নির্দিষ্ট মাসে বাঁধা
- [ ] PF-খতিয়ান ও চূড়ান্ত নিষ্পত্তি; কর-মোড ডিফল্টে বন্ধ
- [ ] ইনভেন্টরি: স্টক শুধু movement-এ; একসাথে ইস্যুতে ঋণাত্মক হয় না
- [ ] হিসাব-খাত: স্বয়ংক্রিয় ভাউচার প্রতি উৎসে একবার; trial balance 0.00; খতিয়ান 1100 = ক্যাশবুক
- [ ] দান: তহবিলের বেশি খরচ আটকানো; দাতার তথ্য শিক্ষক/অভিভাবক দেখে না
- [ ] Super Admin কোনো বেতন-তথ্য দেখতে পায় না; এক স্কুল অন্যের R3-তথ্য দেখে না (tenancy-পরীক্ষা সবুজ)
- [ ] আসল MySQL-এ স্কিমা ও আচরণ-পরীক্ষা সবুজ; R3 hot-query পরীক্ষা সবুজ
- [ ] payroll-এর আইনি/হিসাব যাচাই (PF, কর, গ্র্যাচুইটি, কর্তনের নিয়ম) একজন হিসাবরক্ষক ও আইনজীবী করেছেন
- [ ] Super Admin provisioning and principal self-registration create one verified first admin for the tenant; pending public registration is not active before Super Admin approval and no subscription/trial/billing is introduced
- [ ] Institution staff and teachers access tenant actions only through active department membership and code-owned allowlisted duties; designations and legacy department labels never grant permissions
- [ ] Teacher/StaffMember/payroll history, employee identifiers, attendance/leave links, and salary/bonus designation snapshots survive migration without duplicate login identities or privilege expansion
- [ ] D90 onboarding/activation and exact staff permission contract passes: recipient-owned credentials, current contact proof plus review, no pending tenant access or default grants, private non-portable activation evidence and reviewed HR/identity mapping; canonical-only probes are not runtime acceptance

## ১০. যাচাই-অবস্থা (সততার সাথে)
- স্কোপ, টেবিল-নির্ভরতা, route-মডিউল-মিল, পরীক্ষার নাম, শেষ-শর্তের সংখ্যা, কোয়েরির ইনডেক্স — `verify.py` যাচাই করে (২২টি R3-কোয়েরি `plan_check.py`-এ পরিষ্কার)।
- payroll, ক্যাশবুক, হিসাব-খাত, দান ও স্টকের **সংখ্যা স্বাধীন রেফারেন্স-গণনায় মেলানো** (`payroll_ref.py`, `refs_r11.py`, `refs_r12.py`); কিন্তু **কোনো কোড বা আসল MySQL-এ এখনো কিছু চলেনি**।
- **এই পর্বে ধরা পড়া ফাঁক:** ছুটির route (`/hr/leave-types`, `/hr/leaves`, `/teacher/leave`) `hr-payroll.md`-তে বর্ণিত থাকলেও route-টেমপ্লেটে ছিল না — যোগ হয়েছে। `TeacherPayoutController` R3-এ ধরা ছিল, অথচ স্পেক-ধাপ R2-এর — R2-তে ফেরানো হয়েছে।
- **যা প্রমাণিত নয়:** PDF-ইঞ্জিন (payslip বাংলা), ব্যাংক-ফাইল ফরম্যাট, আইনি হার, এবং কোনো এজেন্ট এই ১৬-ধাপ অনুসরণ করে দেখেনি। সময় ও খরচের অনুমান নেই।
