# খসড়া সিদ্ধান্ত D257 — CI-এর Laravel test-এ বাংলা font

> এজেন্টের খসড়া (2026-12-08)। `owner/approve-D257.ps1` মালিক চালাবেন (এজেন্ট নয়): সারি যোগ + `.github/workflows/ci.yml`-এ এক লাইন; দুই commit; পুশ নয়।

## কেন
CI diagnostic (run 48169521012): Bijoy test-এর PDF-এ font শুধু `LiberationSans`; প্রশ্নের "১" পড়লে আসে ফাঁকা (`20 2e 20` = " . "), তাই প্রশ্নের নম্বর হারায় ও test ব্যর্থ। আসল server-এ (`api/Dockerfile.prod`) `fonts-noto-core` বসানো থাকে, CI-এর Laravel job-এ নেই। CI-কে production-এর মতো করা।

## প্রস্তাবিত সারি
| D257 | CI Laravel tests install the Bengali font production has (owner, 2026-12-08) | Owner approved (2026-12-08). The `api` (Laravel tests) job in `.github/workflows/ci.yml` installs `fonts-noto-core` with apt before `composer install`, as `api/Dockerfile.prod` already does for production, because Chrome-rendered test PDFs had no Bengali font in CI and "১" was read back as a space. No PHP/npm package, version, test or application change. |
