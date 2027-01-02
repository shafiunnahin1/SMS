# খসড়া সিদ্ধান্ত D272 — নিজে রেজিস্ট্রেশন করা প্রতিষ্ঠান ৩০ দিনের ফ্রি ট্রায়াল পাবে

> এজেন্টের খসড়া (2026-12-10), মালিকের চ্যাট-উত্তর থেকে লেখা: "হ্যা নিজে রেজিস্ট্রেশন করা প্রতিষ্ঠান ৩০ দিন ফ্রি ট্রায়াল পাবে"।
> সারিটি আপনি `docs/LOCKED-DECISIONS.md`-এ D271-এর পরে যোগ করবেন (`owner\approve-D272.ps1`, D270 ও D271-এর পরে চালাতে হবে)।

## কেন
- D187 (1) বলে: নতুন প্রতিষ্ঠান তার ধরনের সব মডিউল ৩০ দিন ফ্রি পায়, তারপর শুধু যে মডিউলের টাকা দেওয়া হয়েছে সেগুলো চালু থাকে।
- D251 (3) নিজে রেজিস্ট্রেশন করা প্রতিষ্ঠানের জন্য সেটা বদলে দিয়েছে: শুধু ৪টি মূল মডিউল (`students`, `enrollments`,
  `attendance`, `public_site`), বাকি সব বন্ধ, Super Admin চালু না করা পর্যন্ত।
- Brochure বলে "সব মডিউল ৩০ দিন ফ্রি"। মালিক বেছে নিয়েছেন: নিজে রেজিস্ট্রেশনেও ৩০ দিনের ট্রায়াল।
- ট্রায়ালের যন্ত্র আগে থেকেই আছে (SUB.1: `institution_module_subscriptions`, `trial_ends_at`, `config('subscriptions.trial_days')`,
  grace আর read-only), তাই নতুন টেবিল বা কলাম লাগে না।

## সারি (খসড়া)

| D272 | Self-registered institutions get the D187 30-day free trial (owner, 2026-12-10; amends D251 (3)) | Owner approved (2026-12-10). (1) An institution registered on the public signup (D251 (2)) gets, from the moment its code is verified and it becomes active, the same treatment as D187 (1): every module of its type (api/config/institution_types.php) is on, on a 30-day free trial (`subscriptions.trial_days`), exactly as a Super Admin-created institution; D251 (3)'s "core modules only, the rest off until the Super Admin switches them on" no longer applies to new signups. (2) After the trial, D187 (3) applies unchanged: modules not paid for get the 7-day grace with warnings, then read-only (view and export, no writes, 402 `module_read_only`); data is never deleted; the always-free foundation of D187 (1) stays on. (3) Institutions that self-registered before this decision keep their current modules; the Super Admin can switch more on (D6) - no automatic back-dated trial. (4) The release gate and the Super Admin override (D6) still come first; D47 (one price per module, no plan limits) unchanged; no new table, column, endpoint or package. (5) The landing page and signup text may say "all modules of your type free for 30 days" (the D251 `lnd.f.core_hint` text changes accordingly). (6) Task LND.3: public signup provisioning uses the type's modules with the D187 trial instead of `PlatformLanding::coreModules()`; tests for a new signup's modules and trial end, and that an older self-registered institution is unchanged; the signup hint text in bn and en. |

## এরপর
- আপনি সারিটি যোগ করলে আমি LND.3 করব (guard-এর task তালিকায় LND.3 যোগ হওয়া লাগবে — এটা আপনার/অপারেশন-সহকারীর কাজ, `infra/**` সুরক্ষিত)।
