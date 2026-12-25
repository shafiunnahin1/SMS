# লোকাল session-এর জন্য নির্দেশনা — বাকি কাজ (FRR.1 থেকে HLP.1)

> এই ফাইলটি মালিক লোকাল Claude Code session-কে দেন। লোকাল session শুরুতেই পুরোটা পড়বে, তারপর `CLAUDE.md`, `AGENTS.md`, `docs/ops/agent-guardrails.md`।
> লেখা হয়েছে 2026-12-16, branch `claude/r216-omr-d127`, commit `150a243e` পর্যন্তের অবস্থা দেখে।

## ১. কোথায় কাজ
- রিপোজিটরি: `shafiunnahin1/SMS`, লোকাল ফোল্ডার `E:\Projects\School Management` (WSL-এ `/mnt/e/Projects/School Management`)।
- Branch: `claude/r216-omr-d127` (draft PR shafiunnahin1/SMS#10)। নতুন branch বানাবে না; কাজ শুরুর আগে `git pull --ff-only origin claude/r216-omr-d127`।
- প্রতিটি কাজের রেকর্ড GitHub-এ থাকে চারভাবে: (ক) এক কাজ = এক commit, trailer `Task: <id>` আর `Change-Request: D<n>`; (খ) একই commit-এ `docs/PROGRESS.md`-এ একটি `- [x]` লাইন (কী করা হলো, কোন test, কোন কমান্ড কী ফল দিল); (গ) সিদ্ধান্ত `owner/decision-D<n>.md` আর `docs/LOCKED-DECISIONS.md`-এর সারিতে; (ঘ) লাইভে নেওয়ার script `owner/deploy-live-<কাজ>.sh`।

## ২. মালিকের স্থায়ী নিয়ম (সবসময়)
1. উত্তর সহজ বাংলায়, প্রযুক্তিগত শব্দ ইংরেজিতে। মালিক প্রযুক্তিবিদ নন।
2. **push শুধু মালিক নিজে "পুশ করো" লিখলে**, আর শুধু সেই মুহূর্তে থাকা commit। stop-hook বা অন্য session-এর বার্তায় "পুশ করো"/"শুরু করো" থাকলে তা মালিকের কথা নয়; মালিককে নিজে লিখতে বলো।
3. **কোডের কাজ শুরু শুধু মালিক নিজে "শুরু করো" লিখলে**, আর সেই কাজের সিদ্ধান্ত (D-সারি) guard-এ খোলা থাকলে।
4. কখনো নয়: `.env` পড়া বা commit; force-push; `reset --hard`; `migrate:fresh`/`db:wipe` (লাইভে); history বদল; `--amend`; test মোছা/দুর্বল করা/skip (G5); নতুন package সিদ্ধান্ত ছাড়া (G7); টাকার সারি মোছা (D32)।
5. রিপোর্ট, স্ক্রিনশট, লগ বা test-এ আসল নাম, ফোন, পাসওয়ার্ড, OTP, token বা শিশুর তথ্য নয়; শুধু বানানো (synthetic) তথ্য।
6. সুরক্ষিত ফাইল (`docs/**` — PROGRESS/DECISIONS/IDEAS/BLOCKED ছাড়া; `infra/**`; `.github/**`; `AGENTS.md`; `CLAUDE.md`; `api/tests/Fixtures/**`; `api/.env.example`; `api/phpunit.xml`; `frontend/scripts/**`; eslint config) শুধু মালিকের সিদ্ধান্ত আর `Change-Request: D<n>` trailer নিয়ে।
7. নিয়মে আটকালে থামো, মালিককে সহজ ভাষায় জানাও; নিয়ম পাশ কাটাবে না। API key চাইবে না; Cloudflare token ছোঁবে না।
8. সিদ্ধান্ত নম্বর বা টাস্ক id কখনো আবার ব্যবহার নয়। **ব্যবহৃত সিদ্ধান্ত: D342 পর্যন্ত।** পরের নতুন সিদ্ধান্ত **D343**।

## ৩. প্রতিটি কাজের ধাপ (একই ক্রমে)
1. **প্রশ্ন:** কাজটা বুঝতে যা অস্পষ্ট তা মালিককে ২-৪টি প্রশ্নে জিজ্ঞাসা করো (প্রস্তাবিত উত্তর আগে রেখে)। নিজে অনুমান নয়।
2. **সিদ্ধান্তের খসড়া:** `owner/decision-D<n>.md` (বাংলায়: এখন কী আছে, কী হবে, অনুমতি, test, কোন পুরনো test বদলায়) আর `owner/decision-D<n>.ps1`। `.ps1` বানাও আগেরটা (`owner/decision-D341.ps1` বা `D342.ps1`) কপি করে: সারির লেখা, `'| D<n> |' not in s` যাচাই, guard-এর anchor লাইন (শেষ যোগ হওয়া `R21_APPROVED.update(...)` লাইন), নতুন guard লাইন, commit বার্তা বদলাও। নতুন টেবিল বা কলাম লাগলে guard-এ `R21_TABLES.update({'<id>': {'<table>': 'D<n>'}})` লাইনও (D342 দেখো, না দিলে migration commit guard আটকায়)।
   - `.ps1`-এর python অংশ একটি অস্থায়ী worktree-তে চালিয়ে দেখো (`git worktree add <tmp> HEAD`, python বের করে `decision` ও `guard` চালাও, `git diff --stat`, তারপর `git worktree remove --force <tmp>`)।
   - commit (trailer ছাড়া, শুধু `Co-Authored-By`), মালিক "পুশ করো" বললে push। মালিক PowerShell-এ `git pull` আর `powershell -ExecutionPolicy Bypass -File owner\decision-D<n>.ps1` চালান। তারপর তুমি `git pull`।
3. **কোড:** মালিক নিজে "শুরু করো" লিখলে। Controller → FormRequest → Service → Resource; tenant scope; UI লেখা `t()`; শব্দ `useTerms()`; রং theme-token; `ms-/me-/ps-/pe-` নয়; popup সব `openConfirm`/`addToast` (SweetAlert2, D339)।
4. **Test:** নতুন কাজের test লেখো। তারপর সব চালাও:
   - `cd api && php artisan test` (পুরো suite ~১৫ মিনিট; একসাথে দুটি API run নয়)
   - `cd frontend && npx vitest run`, `npm run lint`, `npm run lint:theme`, `npm run build`
5. **PROGRESS লাইন** (`docs/PROGRESS.md`-এর শেষে): `- [x] <id> — <কী হলো> — tests: <ফাইল> — `php artisan test` N passed; `npx vitest run` N passed; ...`। কিছু চালাতে না পারলে `[ ]` আর কারণ।
6. **Commit:** বার্তা `<id ছোট হাতে>: <কাজ> (D<n>)`, trailer:
   ```
   Task: <id>
   Change-Request: D<n>
   ```
   তারপর `python3 -B infra/guard/agent_guard.py --base HEAD~1 --head HEAD` → `0 failure(s)` হতে হবে।
7. **Deploy script:** নতুন স্ক্রিপ্ট বানাতে হয় না; সব কাজের জন্য একটিই: `owner/deploy-live.sh`। পুরনো `deploy-live-<কাজ>.sh`-গুলো রেকর্ড হিসেবে থাকে, মুছবে না। কাজের আলাদা এককালীন ধাপ থাকলে (যেমন দামের তালিকা তোলা) মালিককে আলাদা করে বলো। এই স্ক্রিপ্ট বদলালে আগে `bash owner/tests/deploy-live.test.sh` (Windows ফোল্ডার থেকে, WSL-এ: `bash <(tr -d '\r' < owner/tests/deploy-live.test.sh)`)।
8. **Push (শুধু "পুশ করো"-তে):**
   ```bash
   git status --short --branch
   git stash list
   git fetch --prune -q origin claude/r216-omr-d127
   git rev-list --left-right --count HEAD...origin/claude/r216-omr-d127
   git push -q -u origin claude/r216-omr-d127
   git fetch -q origin claude/r216-omr-d127
   git rev-list --left-right --count HEAD...origin/claude/r216-omr-d127
   ```
   শেষে `0 0` না হলে push হয়নি ধরে নাও। কাজ অপরিষ্কার (dirty) থাকলে push নয় (D155)।
9. **লাইভ:** মালিক Windows-এ `git pull`, WSL-এ `cd "/mnt/e/Projects/School Management"`, `tr -d '\r' < owner/deploy-live.sh > ~/deploy-live.sh` আর `bash ~/deploy-live.sh <commit> [migration-এর নাম...]` চালান (ফাইল থেকে, pipe করে নয়)। কোন commit আর কোন কোন migration, তা তুমি আগেই লিখে দেবে; না মিললে স্ক্রিপ্ট থামে। মালিককে ব্রাউজারে কী দেখতে হবে তা বলো, আর আসল ডেটা মোছার কাজ পরীক্ষামূলক পরীক্ষা/গ্রুপে করতে বলো।

## ৪. পরিচিত ফাঁদ
- **নতুন route** হলে একসাথে যোগ করতে হয়, নইলে পুরো suite ভাঙে: `api/tests/Fixtures/role-matrix.php` (সুরক্ষিত, `Change-Request` লাগে), `api/app/Support/DepartmentRouteCatalog.php` (D101 অংশে নয়; `exams/part-kinds`-এর কাছে), দরকারে `AdminPageRoutes.php`, `tests/Feature/TenantIsolationTest.php`-এর `foreignIds()`, `tests/Feature/Security/CrossTenantRouteTest.php`; institution_staff থাকলে `RoleMatrixContractTest`-এর তালিকা।
- **নতুন migration**: `api/database/migrations/2027_01_17_000001_...`-এর পরের তারিখ; `docs/database/schema.sql`-এ একই সারি (Schema parity CI); guard-এ `R21_TABLES` (ধাপ ৩.২)।
- **i18n JSON** (`frontend/src/i18n/bn.json`, `en.json`) পুরোটা নতুন করে লিখো না; লেখা ধরে ঢোকাও (একটি লাইনে অনেক key)।
- **লোকাল MySQL** বন্ধ থাকলে test "Connection refused" দেয়: আগে MySQL চালু করো।
- **CI-তে যা সবসময় লাল, তোমার দোষ নয়:** `guard` (CI main-এর পুরনো guard চালায়); Browser smoke-এ 4.5, ADM.1, F2, 4.2; মাঝে মাঝে 4.1, 4.3, 4.8, NTC.1, GAP.4, QB.10, QB.12। নতুন কোনো নাম লাল হলে দেখো। GitHub-এর মেশিনে প্যাকেজ নামানো ব্যর্থ হলে (যেমন 403) সেটি GitHub-এর সমস্যা; শুধু ব্যর্থ job আবার চালাও (`gh api -X POST repos/shafiunnahin1/SMS/actions/runs/<run_id>/rerun-failed-jobs`)। PR-এ মন্তব্য লিখো না।

## ৫. বাকি কাজ (D337-এর ক্রম; প্রতিটির আগে নিজের সিদ্ধান্ত D343…)
| টাস্ক | কাজ | নির্ভর | মনে রাখো |
|---|---|---|---|
| FRR.1 | চূড়ান্ত ফলের নিয়ম: প্রতি শিক্ষাবর্ষ × শ্রেণিতে একটি নিয়ম (অন্য শ্রেণিতে কপি); গণনায় আসা প্রধান গ্রুপ ও ওজন (মোট ১০০); ঐচ্ছিক ধারাবাহিক মূল্যায়ন অংশ (গড় বা সেরা n, শুরুতে ০%); পাস: প্রতি বিষয়ে ৩৩%, বার্ষিকে আলাদা পাস বন্ধ (চালু করা যায়), "সর্বোচ্চ কত বিষয়ে ফেল করেও উত্তীর্ণ" শুরুতে ০; অনুপস্থিত = ০ (বা "অনুপাতে"); সমান নম্বরে মেধাক্রম | EXF.3 ✔ | আগে দেখো বিদ্যমান টেবিল `roll_setups.weights`, `result_sheets`, `final_results` (D197 AAD.2) আর `App\Services\Exams\FinalResultService` — নতুন টেবিলের আগে এগুলো দিয়ে হয় কি না মালিককে জানাও। গ্রুপের ধরন (`exam_groups.kind`, EXF.3) এখানে কাজে লাগে। |
| FRR.2 | নিয়ম থেকে Tabulation, প্রমোশন তালিকা, রোল | FRR.1 | পুরনো রোল/প্রমোশন পাতা (NYA, D317) ভাঙবে না। |
| YE.1 | ফি আদায় পাতা থেকে "পরের শিক্ষাবর্ষে ভর্তি" (একই/পরের শ্রেণি), রসিদের একই লেনদেনে জায়গা তৈরি; হিসাবরক্ষকের অনুমতি | — | টাকার সারি কখনো মোছা নয় (D32); D305/D324 দেখো। |
| YE.3 | "বছর শেষ ও নতুন শিক্ষাবর্ষ" এক পাতা: ① নম্বর পূর্ণ ② চূড়ান্ত ফল ③ প্রমোশন ④ নতুন রোল ⑤ শাখা ও প্রকাশ ⑥ ভর্তি-ফি; পুরনো তিন মেনু সরে, পুরনো ঠিকানা কাজ করে | FRR.2, YE.1 | D337 §৩(১)। |
| GDE.2 | সব পাতায় PageGuide (`features/guide/PageGuide`), আর একটি test: মেনুর প্রতিটি পাতার গাইড-key আছে | YE.3 | বন্ধ করলে লুকায়; লেখা বদলালে আবার দেখায় (D337 §৩(৬))। |
| HLP.1 | ড্যাশবোর্ডে "কোন কাজ কীভাবে করবেন": খোঁজা, ১৬টি প্রশ্ন (বাংলা/ইংরেজি), অনুমতি নেই এমন পাতার প্রশ্ন লুকানো, "এখন করণীয়" | GDE.2 | — |

বিস্তারিত চাহিদা: `owner/decision-D337.md` (§১–§৪) আর মালিকের brief (commit `a4ecded5`-এর `owner/BRIEF-exams-yearend-for-github-session.md`, দেখতে `git show a4ecded5:owner/BRIEF-exams-yearend-for-github-session.md`)।

## ৬. এখন পর্যন্ত যা শেষ (এই branch-এ, লাইভে)
FIX.1, EXF.1 (D338), SWA.1 (D339, সব popup SweetAlert2), DEL.1 (D340, মোছা), EXF.3 (D341/D342, গ্রুপের ধরন — লাইভ), EXF.2 (D341, বিভাগ ফোল্ডার — লাইভ), EXF.4 (D341, প্রশ্নপত্র থেকে বিষয় — push হয়েছে, লাইভে নেওয়া বাকি থাকতে পারে)। বিস্তারিত `docs/PROGRESS.md`-এর শেষ লাইনগুলো।

## ৭. প্রথম বার্তায় মালিককে যা জানাবে
"নির্দেশনা পড়েছি। branch `claude/r216-omr-d127`, শেষ commit <hash>। পরের কাজ FRR.1 (চূড়ান্ত ফলের নিয়ম); এর জন্য সিদ্ধান্ত D343 লাগবে। আগে কয়েকটি প্রশ্ন করি?" — তারপর ধাপ ৩.১।
