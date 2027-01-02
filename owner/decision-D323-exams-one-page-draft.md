# খসড়া সিদ্ধান্ত D323 — "ফলাফল" ও "পরীক্ষা ও ফলাফল" এক পাতা: সাল > পরীক্ষা গ্রুপ > শ্রেণি > পরীক্ষা

> এজেন্টের খসড়া (2026-12-14)। এজেন্ট এটি অনুমোদন করেনি এবং `docs/LOCKED-DECISIONS.md`-এ যোগ করেনি।

## মালিক যা চেয়েছেন (2026-12-14, দুটি পাতার স্ক্রিনশট সহ)
"এই দুটি মেন্যু ও পাতার কাজের বেশি পার্থক্য নেই দুটিকে একটি করাই ভালো হবে। ফাইল ফোল্ডারি সিস্টেমটি রাখো, সাল > পরীক্ষা গ্রুপ > শ্রেণী > পরীক্ষা [একটি পরীক্ষার মধ্যে এক বা একাধিক বিষয়]"

## এখন যা আছে
- "ফলাফল" (`/admin/exams/results`, D158 R2.1.7): ফোল্ডার — সাল > শ্রেণি > পরীক্ষা; পরীক্ষা খুললে নম্বর, প্রকাশ, মেধা তালিকা, প্রশ্নপত্রের লিংক।
- "পরীক্ষা ও ফলাফল" (`/admin/exams`, D297 EXG.3): পরীক্ষা গ্রুপের কার্ড (১ম সাময়িক …) ও "পুরনো পরীক্ষা" (গ্রুপ ছাড়া); গ্রুপে শ্রেণি যোগ, রুটিন।
- দুটোই মেন্যুতে পাশাপাশি; `/admin/exams/results` খুললে দুটো মেন্যুই একসাথে নীল (সক্রিয়) দেখায় — একটা ছোট ত্রুটি।

## সারি (খসড়া)

| D323 | One exams page as folders: year > exam group > class > exam (owner, 2026-12-14; merges the D158 results workspace into the D297 exam groups page; amends D285/D311 menu) | Owner approved (2026-12-14). (1) The admin menu keeps one item "পরীক্ষা ও ফলাফল" (`/admin/exams`); "ফলাফল" leaves the menu and `/admin/exams/results` opens the same page (old links keep working). Teacher menu the same. (2) The page is folders: year > exam group (1st term, annual, …) > class > exam; an exam holds one or more subjects. Every exam belongs to a group: a new exam is created only inside a group. Exams made earlier without a group (the old "পুরনো পরীক্ষা" card) show in their year as one folder "পুরনো পরীক্ষা" and keep working as today (no move between groups: the API does not allow changing an exam's group; nothing is deleted or changed). The place is kept in the address. (3) Everything both pages do today stays: create/edit an exam group and add classes and its routine at the group level; at the exam: subjects, marks entry, publish, merit list, question-paper link, result sheets. No table or API change; only the frontend. (4) A page grant (D312) for "results" counts as "exams" (existing grants keep working). (5) Tests: every action of both old pages reachable from the new folders; old address works; one menu item active. Task EXM.1. |

## মালিকের উত্তর (2026-12-14)
- নাম: "থাকুক" — "পরীক্ষা ও ফলাফল"।
- গ্রুপ ছাড়া: "এমন নেই, সব গ্রুপেই" — নতুন পরীক্ষা সবসময় গ্রুপের ভিতরে। আগের গ্রুপ-ছাড়া পরীক্ষাগুলো মোছা হবে না; সাল-ফোল্ডারে "পুরনো পরীক্ষা" হিসেবে আগের মতোই কাজ করবে (এখনকার সিস্টেমে পরীক্ষার গ্রুপ পরে বদলানো যায় না)।
