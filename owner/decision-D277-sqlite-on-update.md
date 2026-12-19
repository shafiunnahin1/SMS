# খসড়া সিদ্ধান্ত D277 — spec-পরীক্ষার SQLite-অনুবাদকে `ON UPDATE CURRENT_TIMESTAMP` বাদ দিতে শেখানো

> এজেন্টের খসড়া (2026-12-11)। মালিকের চ্যাট-উত্তর: "D277: অনুবাদকে এক লাইন"। আপনি `owner\approve-D277.ps1` চালালে তবেই অনুমোদন।

## কেন
- D276 অনুযায়ী `schema.sql`-এ ১২টি টেবিলে `updated_at ... ON UPDATE CURRENT_TIMESTAMP` যোগ হয়েছে। এর মধ্যে আছে programs, batches আর subjects।
- `infra/spec-verify/test_design_only_schema.py` এই তিন টেবিলের MySQL DDL-কে SQLite-এ অনুবাদ করে চালায়। SQLite-এ `ON UPDATE` নেই, তাই ১৪টি পরীক্ষা ব্যর্থ হচ্ছিল।
- D188-এর FULLTEXT-এর মতোই এখানেও শুধু অনুবাদক বদলাবে, একটি লাইন যোগ করে: `ddl = ddl.replace(' ON UPDATE CURRENT_TIMESTAMP', '')`।
- কোনো assert বা পরীক্ষা বাদ যায় না। এই পরীক্ষা `updated_at` নিয়ে কিছু যাচাই করে না।
- একই কারণে `docs/AGENT-PLAN-R1.md` আর `docs/AGENT-PLAN-R3.md` আবার তৈরি হবে। এগুলো generator-এর তৈরি, আর `schema.sql`-এর DDL কপি করে রাখে।
- এই পরিবর্তনের পর `verify.py`-এর সব চেক পাস করে।

## সারি

| D277 | Spec-verify SQLite translation drops `ON UPDATE CURRENT_TIMESTAMP` (follows D276) | Owner approved (2026-12-11). (1) Under `Change-Request: D277`, `infra/spec-verify/test_design_only_schema.py` gains one translation line that removes ` ON UPDATE CURRENT_TIMESTAMP` from the MySQL DDL before SQLite runs it, as D188 did for FULLTEXT; no assertion or test changes. (2) The generated `docs/AGENT-PLAN-R1.md` and `docs/AGENT-PLAN-R3.md` (and their twins, if the generators change them) are regenerated from the D276 `schema.sql`. (3) Nothing else. |
