# খসড়া সিদ্ধান্ত D256 — CI-এর browser smoke-এ API সীমা বাড়ানো

> এজেন্টের খসড়া (2026-12-08)। মালিক অনুমোদন দিয়েছেন ("256")। `owner/approve-D256.ps1` মালিক চালাবেন (এজেন্ট নয়): সারি যোগ + `.github/workflows/ci.yml`-এ এক লাইন; দুই commit; পুশ নয়।

## কেন
API-র সীমা প্রতি ব্যবহারকারী/IP মিনিটে 300 (মালিক, 2026-10-11; `config/auth_policy.php` → `API_RATE_LIMIT`)। CI-তে সব browser test এক কম্পিউটার থেকে চলে; "4.7 admin: dashboard and every menu item open" এক মিনিটে প্রায় ১০০ পাতা খোলে। CI log-এ `GET /api/v1/online-exams -> 429` দেখা গেছে, তাই test ব্যর্থ; login test-ও একই সময়ে আটকেছে। আসল ব্যবহারকারীর জন্য সীমা বদলায় না।

## প্রস্তাবিত সারি
| D256 | CI browser smoke API rate limit (owner, 2026-12-08) | Owner approved (2026-12-08). Only the e2e job in `.github/workflows/ci.yml` sets `API_RATE_LIMIT: 5000`, because every browser test runs from one machine and the admin menu walk opens about 100 pages a minute, so the 300/min limit (owner, 2026-10-11) answered 429 and failed the run. Production, `.env.example` and every other environment keep 300. No package, version, test or application change. |
