# D317 — খসড়া: পরের শিক্ষাবর্ষে ভর্তি-প্রমোশনের নিয়ম, রোল সেটআপের উন্নতি, পাতার ইউজার গাইড (মালিকের অনুমোদনের জন্য)

## কোড দেখে যা পাওয়া গেছে

- `year_students`-এ এখন অবস্থা মাত্র তিনটি: `waiting`, `active` (বছর বদলের পর) আর `cancelled`। প্রমোশন হোক বা ভর্তি, দুটোই একই `waiting` তৈরি করে।
- পরের বছরের ভর্তি ফি-র ব্যবস্থা আগে থেকেই আছে (D305, `FeeService::placeDueLines`)।
  - জায়গার ভর্তি ফি বকেয়া হিসেবে ফি আদায় পাতায় আসে। জমা হয় সাধারণ `fee_payments` সারিতে, রসিদসহ।
  - বছর বদলের পর এই জমা নতুন enrollment-এর একই বকেয়া মেটায়। কাজেই আংশিক জমার বাকি অংশ পরে মাসিক বেতনের সাথে একই রসিদে নেওয়া যায়।
  - তাই নতুন হিসাব-ব্যবস্থা লাগবে না।
- টাকা ফেরতের ব্যবস্থাও আছে (`FeeRefundService`)। ফেরত চলে রসিদ ধরে, আর তৈরি হয় নতুন সারি। আসল জমা অক্ষত থাকে (D32)।
- রোল তৈরিতে (`RollSetupService::rank`) এখনকার আচরণ:
  - যে কোনো ওজন-দেওয়া পরীক্ষা-গ্রুপে বসেনি, তার মোট নম্বর থাকে না, ফলে সে "নতুন ভর্তি"-র সাথে শেষে চলে যায়।
  - কয়েকটি পরীক্ষা-গ্রুপের একটিতে না বসলে সেই অংশ বাদ যায়, ০ ধরা হয় না।
  - সমান নম্বর হলে পুরনো রোল আগে আসে।
  - হাতে রোল বদলানো বা রোল লক করার কোনো ব্যবস্থা নেই।

## সারি

| D317 | Next-year admission and promotion rules, roll setup control, page user guides (owner, 2026-12-13; amends D300/D305/D306) | (A) **Place states.** `year_students.status` gains `pending_paid` (admission fee paid, promotion still due), `promoted_awaiting_admission` (promoted, admission fee still due), `confirmed`; `waiting` stays for a place with neither yet; `active`/`cancelled` as now (new migration, enum widened; no row deleted). A place records `promoted_at`, `promoted_by`, `promotion_kind` (`regular` / `special`) and `special_reason`. **Who needs what:** every place in a new academic year needs the admission payment, including a student who stays in the same class again (a new place source `repeat`, no promotion needed; owner 2026-12-13: "১ই শ্রেণীতে একাধিক বার থাকলেও ভর্তি ফি দিতে হবে"); a student who had an enrollment in this institution in the previous academic year and moves up a class also needs a promotion; a newcomer needs only the payment. "Paid" = any amount (owner 2026-12-13) paid on the class's admission-completing fee heads for that place (D305 lines); if the class has no such fee head, payment is not required. A place becomes `confirmed` the moment both conditions hold, in either order (admission before promotion, or promotion before admission). (B) **Partial payment:** the rest stays a due on the existing D305 place lines, and after the year switch on the enrollment, where it is collected with the monthly or exam fee on one receipt (existing FeeService; no new ledger). (C) **Not promoted after paying:** two ways. (a) **Special promotion:** anyone who may use the next-year page (owner 2026-12-13: "সবাই পারবেন") gives it with a written reason; it confirms the place; audit `year_student.special_promotion` records who, when and the reason (reason text not in logs); the place is marked "special promotion" on the page. (b) **Cancel and refund:** the place becomes `cancelled` (row kept); the money is returned through the existing refund flow (FeeRefundService, by receipt, a new refund row, original rows untouched, D32; approval as the existing refund rules); the page links to the refund with the receipt numbers. (D) **Year switch (AY.5)** turns only `confirmed` places (and the old `waiting` of a class with no admission fee and no promotion need) into enrollments; the others stay as they are and are listed. (E) **Next-year page:** each row shows its state, promotion kind and due amount; filters by state and "has due". (F) **Roll setup:** (1) before applying, any student's roll may be changed by hand; two students cannot share a roll; hand-set rolls are marked and audited (`roll_setup.manual`); (2) "Finalise" locks a class's rolls: recompute and apply then change nothing; anyone who may use the roll page may unlock (owner 2026-12-13: "সবাই পারবেন"; audited `roll_setup.unlocked`); (3) absent rule per class: `zero` (default; an exam group a returning student did not sit counts 0) or `last` (such a student goes after the ranked ones, like before); newcomers (no enrollment here in the previous year) always come last, in admission order; (4) tie rule per class: `old_roll` (default) or `last_exam_then_old_roll`; the page states which rules are in force. New columns on `roll_setups`: `absent_rule`, `tie_rule`, `locked_at`, `locked_by`; on `year_students`: `roll_manual`. (5) Excel import of a published list (old roll, new roll) is NOT in this decision; a later one (owner 2026-12-13: "ঠিক আছে"). (H) **Discount at the counter (amends D275 ADF.3, owner 2026-12-13):** whoever may collect fees (admin, accountant, staff with fee collection) gives a discount directly; it applies at once, with no head-teacher approval step; the giver is recorded (`requested_by` = `approved_by` = the giver) and the existing reason box holds the note, e.g. the head teacher's verbal or written permission; the discounts list shows who gave each one and can be filtered by giver, so the head teacher can review them; nothing is deleted (D32); a discount still never makes a due negative. (G) **User guide:** a shared `<PageGuide page="…" />` (open/close) shows: the steps on this page, the page to finish before (link), the page to go to next (link), common mistakes and fixes; all text through t() in bn and en; first for the exam group, exams, marks entry, result publish, next year, new roll, new sections and year switch pages; the rest in a later task. The order: exam group → exams and subjects → marks → publish → next-year promotion / admission → new rolls → new sections → year switch. Tasks: NYA.1 (place states, rules A/B/D, migration), NYA.2 (special promotion and cancel + refund link, C), NYA.3 (next-year page states, dues, filters, E), RSU.1 (manual roll, lock, absent and tie rules, F, migration), GDE.1 (PageGuide and the first guides, G), WVR.1 (discount at the counter, H); in that order, after REL.2. |

## আপনার নির্দেশে যোগ হয়েছে (২০২৬-১২-১৩)

- **একই শ্রেণিতে আবার থাকলে:** কেউ একই শ্রেণিতে আবার থাকলেও নতুন শিক্ষাবর্ষের ভর্তি ফি দিতে হবে। এর জন্য জায়গার নতুন উৎস হবে "একই শ্রেণিতে পুনরায়"। এই ছাত্রের প্রমোশন লাগবে না, শুধু টাকা লাগবে।
- **ফি-ছাড়:** যিনি ফি আদায় করেন, তিনি নিজেই সাথে সাথে ছাড় দিতে পারবেন। প্রধান শিক্ষকের অনুমোদন লাগবে না।
  - কে ছাড় দিলেন, তা রেকর্ডে থাকবে।
  - "কারণ" ঘরে লেখা যাবে, যেমন "প্রধান শিক্ষকের মৌখিক অনুমতি"।
  - ছাড়ের তালিকায় কে কোন ছাড় দিয়েছেন তা দেখা যাবে, আর প্রধান শিক্ষক দাতার নাম ধরে ছেঁকে দেখতে পারবেন।
  - এটা আগের সিদ্ধান্ত D275 বদলায়। আগে অ্যাডমিন ছাড়া অন্য কেউ শুধু ছাড়ের অনুরোধ করতে পারতেন।

## বাকি তিনটি প্রশ্ন

১. কত টাকায় নিশ্চিত: যেকোনো অঙ্কের জমা দিলেই ভর্তি নিশ্চিত হবে। নাকি একটা ন্যূনতম শতাংশ রাখবেন?

২. কে পারবেন: বিশেষ প্রমোশন দেওয়া আর রোলের লক খোলা শুধু অ্যাডমিন (প্রধান শিক্ষক) পারবেন।

৩. Excel থেকে রোল তোলা: প্রকাশিত তালিকা Excel থেকে তোলার কাজটা পরে আলাদা সিদ্ধান্তে হবে।
