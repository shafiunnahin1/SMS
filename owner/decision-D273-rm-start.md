# খসড়া সিদ্ধান্ত D273 — RM.0: মোবাইল অ্যাপের কাজ শুরু (সার্ভারের ৭টি টাস্ক)

> এজেন্টের খসড়া (2026-12-10)। মালিকের চ্যাট-উত্তর থেকে লেখা: কাজ "এখনই, সমান্তরালে"; build "স্থানীয়"; "white-label-ও চাই"; বাসের লোকেশন "৩০ দিন"। আপনি `owner\approve-D273.ps1` চালিয়ে `Change-Request: D273` দিয়ে commit করলে তবেই অনুমোদন। এর সঙ্গে guard-এর task-map লাগবে (`owner/guard-map-D273.md`)।

## যা ঠিক হলো, আর যা এখনো খোলা
| বিষয় | সিদ্ধান্ত |
|---|---|
| কাজের ক্রম | এখনই, R2.1-এর চলমান কাজের সমান্তরালে; আলাদা session/শাখায়, একই ফাইলে দুজন নয় |
| build | স্থানীয়: JDK 17 + হালনাগাদ Android SDK (আপনার কম্পিউটারে সেটআপ লাগবে; RM.6-এর আগে) |
| অ্যাপের ধরন | প্রথমে একটি SN-LMS অ্যাপ; কাঠামো এমন হবে যাতে প্রতিষ্ঠানের নামে আলাদা (white-label) build বানানো যায় — তার বিস্তারিত পরের সিদ্ধান্তে |
| বাসের লোকেশন | ৩০ দিন, তারপর দৈনিক কাজে মোছা |
| মোবাইল token | এজেন্টের প্রস্তাব: ৯০ দিন অব্যবহারে মেয়াদ শেষ; প্রতিটি ব্যবহারে নবায়ন; ফোন-বাতিল/লগআউটে তখনই শেষ |
| মোছা-সারি ধরা (RM.2-এর খোলা প্রশ্ন) | এজেন্টের প্রস্তাব, **কোনো নতুন টেবিল/কলাম ছাড়া**: বদলানো সারি `updated_at` দিয়ে; মোছা সারি "id-তালিকা" দিয়ে — `sync/changes` প্রতিটি সত্তার বর্তমান id-তালিকা দেয় (ভূমিকা-সীমিত, তাই ছোট), অ্যাপ তালিকায় না-থাকা সারি নিজের ডাটাবেস থেকে সরায় |
| এখনো খোলা (তাই সেই টাস্ক বন্ধ) | package-তালিকা ও সংস্করণ (G7) → RM.6–RM.10, RM.12, RM.14; মানচিত্র-সেবা → RM.14; Play Console/Firebase অ্যাকাউন্ট ও অ্যাপের নাম, package ID, আইকন → RM.15 ও আসল push |

## সারি

| D273 | RM.0: start the mobile-app server work in parallel (seven server tasks) | Owner approved (2026-12-10). Answers RM.0 of the D271 plan. (1) Order: RM server work runs now, in parallel with the R2.1 chain, in its own session; two sessions never edit the same files. (2) Executable: RM.1, RM.2, RM.3, RM.4, RM.5, RM.11, RM.13, with dependencies as in `docs/release/rm-scope.json` and RM.1 after R3.A; every other RM task stays blocked. RM.5 is built and tested with fakes only; the real Firebase service account comes later and never enters the repository. (3) Inputs: local build with JDK 17 and an updated Android SDK; one SN-LMS app first, structured so per-institution (white-label) builds can be made later under a separate decision; bus locations kept 30 days, then deleted by the daily job; mobile tokens expire after 90 days without use, are renewed on use and end at once on logout or revocation. (4) The change feed needs no new table or column: changed rows by `updated_at`, deleted rows by a role-scoped id list per entity in `sync/changes`, from which the app removes rows it no longer sees. (5) Allowed under `Change-Request: D273`: `docs/modules/mobile-app.md`, `docs/modules/advanced-features.md` and `docs/legal/privacy-and-consent.md` updated with (3) and (4); in `docs/release/rm-scope.json` these seven tasks marked executable; `infra/spec-verify/gen_rm_plan.py` and `test_rm_plan.py` changed so the executable set must equal exactly this list; migrations for the RM tables those tasks list; the guard task map and the current release's allowed tables for them (owner's commit, `owner/guard-map-D273.md`). (6) Still blocked until a later decision: the package list (G7) and every app task (RM.6-RM.10, RM.12, RM.14), the map service, store accounts, app name, package ID and icon, and RM.15. No runtime or release switch. |
