# খসড়া সিদ্ধান্ত D255 — CI-এর browser smoke-এ queue worker চালু

> এজেন্টের খসড়া (2026-12-08)। মালিক CI-এর ব্যর্থতা ঠিক করতে বলেছেন ("ক")। `owner/approve-D255.ps1` মালিক চালাবেন (এজেন্ট নয়): সারি যোগ + `.github/workflows/ci.yml`-এ এক লাইন; দুই commit; পুশ নয়।

## কেন
CI-এর e2e job শুধু `php artisan serve` চালায়; `.env.example`-এ `QUEUE_CONNECTION=redis`, কিন্তু কোনো `queue:work` নেই। তাই প্রশ্নব্যাংকের JSON/PDF import (`ParseQbImportBatch`, `ParseQbImportChunk`) কখনো চলে না, পাতা "parsing"-এ আটকে থাকে — `qb-import.spec.js`, `qb-pdf-import.spec.js`, `math-pdf-entry.spec.js` ব্যর্থ। স্থানীয়ভাবে worker চালালে এগুলো চলে।

## প্রস্তাবিত সারি
| D255 | CI browser smoke runs a queue worker (owner, 2026-12-08) | Owner approved (2026-12-08). The e2e job in `.github/workflows/ci.yml` starts `php artisan queue:work --sleep=1 --tries=3` in the background (log `/tmp/queue.log`, printed with the other logs on failure) next to `php artisan serve`, because queued work such as the question-bank import (`ParseQbImportBatch`/`ParseQbImportChunk`) never ran and the import specs stayed at "parsing". No package, version, test or application change. |
