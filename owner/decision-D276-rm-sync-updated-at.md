# খসড়া সিদ্ধান্ত D276 — মোবাইল সিঙ্কের জন্য ১২টি টেবিলে `updated_at` (D273 (4)-এর সংশোধন)

> এজেন্টের খসড়া (2026-12-10)। মালিকের চ্যাট-উত্তর: "টেবিলে updated_at যোগ"। আপনি `owner\approve-D276.ps1` চালিয়ে `Change-Request: D276` দিয়ে commit করলে তবেই অনুমোদন।

## কেন
- D273 (4) বলেছিল: পরিবর্তন-ফিডে বদলানো সারি ধরা হবে `updated_at` দিয়ে, কোনো নতুন কলাম ছাড়া।
- কিন্তু RM.2-এর কাজ শুরু করে দেখা গেল, যে টেবিলগুলো ফোনে যায় তার বেশিরভাগে `updated_at` নেই। যেমন ছাত্র, batch, program, হাজিরা আর নম্বর; এদের আছে শুধু `created_at`, কারো কারো তাও নেই।
- তাই লেখা পদ্ধতিটা চলে না। আপনি বেছেছেন কলাম যোগ করা।

## কীভাবে, যাতে কোনো বদল ফসকে না যায়
- কলাম হবে `updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`।
- এর মানে MySQL নিজেই সারি বদলের সময় মানটা হালনাগাদ করে। কোড Eloquent, সরাসরি `DB::`, নাকি `TenantBulk`-এর বড় লেখা ব্যবহার করল, তাতে কিছু আসে যায় না। তাই কোনো পুরনো কোড বদলাতে হয় না, আর কোনো বদল বাদ পড়ে না।
- migration চলার মুহূর্তে পুরনো সারিগুলো সেই সময়ের মান পায়। এতে কোনো ক্ষতি নেই, কারণ প্রথম সিঙ্ক তো পুরো snapshot।
- প্রতিটি টেবিলে `(institution_id, updated_at)` index থাকবে, যাতে "এই সময়ের পরে কী বদলেছে" খোঁজা দ্রুত হয়।
- **সারি নতুন করে দলে ঢুকলে:** কোনো সারি বদলায়নি, কিন্তু নতুন করে ব্যবহারকারীর ভাগে এলে, `updated_at` সেটা ধরতে পারে না। যেমন অভিভাবকের সঙ্গে পুরনো একজন ছাত্রকে যুক্ত করা। এর সমাধান: cursor-এ প্রতিটি সত্তার id-তালিকার hash থাকে; তালিকা বদলালে সেই সত্তা পুরোটা আবার পাঠানো হয়। কোনো নতুন কলাম লাগে না।
- **হিসাব করে বের করা তথ্য:** বকেয়া আর আজকের ক্যাশ-দিনের অবস্থার কোনো নিজস্ব সারি নেই। এগুলোর hash cursor-এ থাকে; hash বদলালে সেই অংশ পুরোটা আবার যায়।

## সারি

| D276 | RM sync: `updated_at` on twelve tables (amends D273 (4)) | Owner approved (2026-12-10). D273 (4) assumed the synced tables have `updated_at`; most do not. (1) Under `Change-Request: D276`: `docs/database/schema.sql`, `docs/database/migrations.md` and `docs/modules/mobile-app.md` section 4 get, and one new migration adds, `updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP` with index `(institution_id, updated_at)` on `programs`, `batches`, `subjects`, `students`, `attendances`, `exams`, `exam_subjects`, `results`, `notices`, `fee_categories`, `fee_structures`, `cash_book_closings`. MySQL keeps the value on every write, so no existing code changes and no Eloquent model starts managing it. (2) The change feed (RM.2) sends rows whose `updated_at` is after the cursor. The cursor also holds, per entity, a hash of the caller's role-scoped id list; when that list changed, the whole entity is sent again, which covers rows entering or leaving scope. Computed entities (dues, cash-day state) are compared by a content hash in the cursor. (3) No other table, column or package; every other D273 limit stands. |
