# খসড়া সিদ্ধান্ত D324 — ফি আদায়: ছেলে/মেয়ে আলাদা ফি, আংশিক জমা ও ছাড়ের ঘর, ব্যক্তিগত বেতন, নতুন রশিদ

> এজেন্টের খসড়া (2026-12-14)। এজেন্ট এটি অনুমোদন করেনি এবং `docs/LOCKED-DECISIONS.md`-এ যোগ করেনি। [ক]–[ঘ]-তে মালিকের উত্তর লাগবে।

## মালিক যা চেয়েছেন (2026-12-14)
সব শ্রেণিতে ছেলে ও মেয়ের আলাদা বেতন ও ফি; পরিশোধের সময় "জমা" ও "ছাড়" ঘর, বকেয়া নিজে হিসাব; আগের বকেয়া রশিদ নম্বরসহ প্রথম সারিতে; মাসের বেতন এক সারিতে বা প্রতি মাস আলাদা সারিতে (দুটোই যাবে, 2026-12-14); পরীক্ষার ফি আলাদা সারিতে; চেকবক্স ও নিচে মোট; ভর্তি/প্রমোশনে কারো বেতন কম (৩০০/৩৫০/৪০০/৪৫০) ঠিক করা; রশিদের উপরে এক পাশে লোগো, অন্য পাশে QR; প্রিন্ট, PDF, JPG নামানো ও JPG শেয়ার।
উদাহরণ: ভর্তি ফি ১৫০০, জমা ৫০০, ছাড় ২০০ → রশিদে বকেয়া ৮০০।

## এখন যা আছে (কোড দেখে)
- শ্রেণিভিত্তিক ফি আছে (D304), কিন্তু ছেলে/মেয়ে আলাদা নয়।
- সার্ভার আংশিক জমা নিতে পারে (`fee_payments.status = partial`), কিন্তু ফি আদায় পাতায় জমার অঙ্ক লেখার ঘর নেই।
- রশিদের সারিতে `discount` ঘর আছে; কিন্তু ছাড় এখন শুধু আলাদা "ছাড়" পাতা থেকে (D275, অনুমোদনসহ), আদায়ের সময় নয়।
- শিক্ষার্থীর নিজের মাসিক বেতন (`enrollments.fee_override`) আছে, কিন্তু ভর্তি ও প্রমোশনের ফর্মে সবসময় দেখা যায় না।
- QR তৈরির ব্যবস্থা ও পাতা থেকে JPG বানানোর ব্যবস্থা (প্রশ্নপত্রে) আগেই আছে; নতুন package লাগবে না।

## সারি (খসড়া)
| D324 | Fee counter: boy/girl amounts per class, paid and discount boxes with automatic balance, grouped dues, own monthly fee at admission and promotion, a new receipt with logo and QR, print / PDF / JPG / share (owner, 2026-12-14; amends D304, D275 counter flow, D305 (3)) | Owner approved (2026-12-14). (1) Class fee amounts (D304) may differ by the student's gender: `fee_structures.gender` `all`/`male`/`female` (default `all`; migration + schema.sql). Order: the student's own monthly fee, the section's monthly fee, class + gender, class + all, the head's amount. A student without a gender pays the `all` amount. (2) The counter lists one row per due group: first the previous balance of each earlier receipt ("পূর্ববর্তী বকেয়া ৳৮০০, রশিদ নং …"), then the monthly fee months: together in one row (months named, total) or one row per month, switched on the counter ("মাস একসাথে | আলাদা"); the choice is remembered for that user, then each other head (exam fee, session fee …). Each row has a checkbox; the ticked total shows below. (3) Below: "জমা" (amount paid) and "ছাড়" (discount); balance = ticked total − paid − discount, shown live. Paid + discount may not exceed the total. The paid amount fills the ticked rows oldest first [খ]; the discount is written on the receipt lines (`fee_payments.discount`), never deletes anything (D32). Who may give a counter discount: [ক]. (4) Any amount paid towards an admission-completing fee completes the admission (as today); the rest stays due on that receipt. (5) Admission and promotion forms show "মাসিক বেতন" with the class amount filled in; it can be changed for that student (`enrollments.fee_override`). (6) The receipt: logo on one side, QR on the other [ঘ], institution name, address, phone; student, class, roll, receipt no, date; lines; total, discount, paid, balance; next due date (optional); signature line. Buttons: print, PDF, JPG download, JPG share (the phone's share sheet). No new package. (7) Tests: the 1500/500/200 → 800 example; previous balance shows with its receipt no; months grouped; boy/girl amounts; own fee at admission and promotion; discount not above the total; old receipts unchanged; other institution untouched. (8) Tasks FEE.1 (gender amounts), FEE.2 (counter: rows, paid and discount boxes), FEE.3 (own monthly fee in admission and promotion), FEE.4 (receipt: logo, QR, PDF, JPG, share). |

## আপনার কাছে প্রশ্ন
- **[ক] আদায়ের সময় "ছাড়" কে দিতে পারবে?** প্রস্তাব: অ্যাডমিন সরাসরি; হিসাবরক্ষক/অন্যরা শুধু যদি অ্যাডমিন "ফি আদায়" পাতায় "সম্পাদনা" টিক দেন (D322)। ছাড়ের কারণ লেখা ঐচ্ছিক।
- **[খ] কম টাকা জমা দিলে কোন সারি আগে শোধ হবে?** প্রস্তাব: পুরনো আগে — আগের বকেয়া, তারপর পুরনো মাস, তারপর অন্য ফি।
- **[গ] ৬ষ্ঠ–১০ম ছাড়াও সব শ্রেণিতে ছেলে/মেয়ে আলাদা অঙ্ক রাখা যাবে, না দিলে দুজনের একই অঙ্ক** — ঠিক আছে?
- **[ঘ] QR স্ক্যান করলে কী দেখাবে?** প্রস্তাব: রশিদ আসল কি না যাচাইয়ের পাতা — প্রতিষ্ঠান, রশিদ নং, তারিখ, মোট ও জমা; শিক্ষার্থীর নাম বা ফোন দেখাবে না।
