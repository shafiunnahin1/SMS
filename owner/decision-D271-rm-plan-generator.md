# খসড়া সিদ্ধান্ত D271 — RM প্ল্যানের generator (শুধু পরিকল্পনা, সব টাস্ক বন্ধ)

> এজেন্টের খসড়া (2026-12-10), মালিকের চ্যাট-উত্তর ("প্ল্যান বানাও") থেকে লেখা। সারিটি আপনি `docs/LOCKED-DECISIONS.md`-এ D269-এর পরে যোগ করে (বা `owner\approve-D271.ps1` চালিয়ে) `Change-Request: D271` দিয়ে commit করলে তবেই অনুমোদন। D270 অন্য একটি session-এর খসড়া (custom domain); D270 আগে অনুমোদিত হয়ে থাকলে এই সারি D270-এর পরে, না হলে D269-এর পরে বসবে — script নিজেই দেখে নেয়।

## কেন
- D268 (11) "a generated RM scope/plan" অনুমতি দেয়। scope (`docs/release/rm-scope.json`, ১৬টি টাস্ক RM.0–RM.15, সব `executable: false`) লেখা হয়েছে।
- কিন্তু এই প্রজেক্টে প্রতিটি release-এর প্ল্যান তৈরি হয় `infra/spec-verify/`-এর একটি release-নির্দিষ্ট generator দিয়ে (R3: `gen_release_plan.py`, R2.1: `gen_r21_plan.py`), আর `verify.py` পরীক্ষা করে generated ফাইল টাটকা কি না। RM-এর generator নেই, আর `infra/**` বদলানোর অনুমতি D268/D269-এ নেই (D269 (4) স্পষ্ট নিষেধ করে)।
- D83 (R2.1) একই কাজের জন্য "necessary plan-generation/verifier/guard support" অনুমতি দিয়েছিল — এটি সেই নমুনা, কিন্তু আরও সরু: guard-এর task-map-এ কিছু যোগ হয় না, তাই কোনো RM টাস্ক চালানো যায় না।

## সারি

| D271 | RM plan generator (planning only; every RM task stays blocked) | Owner approved (2026-12-10). Completes D268 (11) "a generated RM scope/plan". (1) Allowed under `Change-Request: D271`, in commits separate from any code: a new `infra/spec-verify/gen_rm_plan.py` that reads only `docs/release/rm-scope.json` (and, read-only, `docs/database/schema.sql` for the DDL of each task's tables) and writes `docs/AGENT-PLAN-RM.md` and `docs/release/rm-plan.json`, with `--check`; a self-test `infra/spec-verify/test_rm_plan.py` (every task non-executable, dependencies exist and are acyclic, every listed table exists in schema.sql, every spec reference resolves, the generated files are fresh); and only the lines in `infra/spec-verify/verify.py` that run that freshness check and self-test. Existing checks, generators, guard rules and test expectations stay as they are. (2) Not allowed: adding any RM task to the guard's task map (`infra/guard/agent_guard.py`), so the guard keeps rejecting RM task ids; any migration, app or server code, package, runtime or release switch. (3) Making a task executable needs RM.0: a later owner decision that approves the refined RM plan, its order against R2.1/R1.1, and the owner inputs RM.0 lists. |
