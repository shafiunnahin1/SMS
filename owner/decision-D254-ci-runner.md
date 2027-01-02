# খসড়া সিদ্ধান্ত D254 — CI মেশিন ubuntu-24.04-এ বাঁধা

> এজেন্টের খসড়া (2026-12-08)। মালিক অনুমোদন দিয়েছেন: "ubuntu-24.04 অনুমদিত"। `owner/approve-D254.ps1` মালিক চালাবেন (এজেন্ট নয়): সারি যোগ + workflow বদল, দুই commit; পুশ নয়। D253-এর script আগে চালাতে হবে (সারির ক্রম D253 → D254)।

## কেন
GitHub-এর `ubuntu-latest` এখন Ubuntu 26.04। প্রকল্পের নির্দিষ্ট Playwright সংস্করণ সেখানে chromium চালায় না (`Playwright does not support chromium on ubuntu26.04-x64`), তাই Browser smoke (D54) কোনো পরীক্ষা শুরুর আগেই ব্যর্থ হয় — `main`-এও। Playwright আপগ্রেড G7-এ নিষিদ্ধ।

## প্রস্তাবিত সারি
| D254 | CI runners pinned to ubuntu-24.04 (owner, 2026-12-08) | Owner approved (2026-12-08). Every GitHub Actions job (`.github/workflows/*.yml` and the template `infra/github-actions-guard.yml`) runs on `ubuntu-24.04` instead of `ubuntu-latest`, because `ubuntu-latest` moved to Ubuntu 26.04 where the pinned Playwright cannot run chromium (D54 browser smoke). No package or version changes (G7); only the `runs-on` lines change. Revisit when Playwright is upgraded by a later decision. |
