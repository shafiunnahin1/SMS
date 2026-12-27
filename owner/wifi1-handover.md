# WIFI.1 হস্তান্তর নোট (অন্য অ্যাকাউন্ট বা সেশনের জন্য)

**WIFI.1-এর কোড, টেস্ট ও নথি শেষ (2026-12-27)**; শাখা `claude/wifi1-presence-server`, PR খোলা। PR-এর CI লাল হলে সেটি আগে ঠিক করুন। merge হলে পরের কাজ WIFI.6, তারপর WIFI.2, 3, 4, 5 (D383), আর QBSRC.1, QBSRC.2 (D382 + D384)।
কী কী বেছে নেওয়া হয়েছে: `docs/DECISIONS.md`-এ WIFI.1-এর লাইন। কোন টেস্ট চলেছে: `docs/PROGRESS.md`-এ WIFI.1-এর লাইন।
নিচের অংশ আগের অবস্থার নোট; "বাকি" তালিকার সব কাজ হয়ে গেছে।

## লেখা হয়েছে (api/)
- মাইগ্রেশন `2027_02_03_000001` (তিনটি presence টেবিল), `2027_02_03_000002` (`mobile_devices`-এ attendance কলাম); `config/presence.php`।
- মডেল `PresenceNetwork`, `PresenceEvent`, `PresenceGap`; `MobileDevice` (hidden, casts), `StaffMember::user()`।
- `app/Services/Presence/`: `PresenceSettings`, `PresencePeople`, `PresenceDay` (দিনের হিসাব ও লেখা), `PresencePhones` (ফোন, চাবি, অনুমোদন), `PresenceIngest` (ফোনের ঘটনা), `PresenceReview` (অ্যাডমিনের দিন ও যাচাই তালিকা)।
- `app/Services/Hr/PayrollFreeze.php`, `app/Services/Notifications/PresenceAnnouncer.php`।

## বাকি
1. Middleware `presence.key` (Bearer চাবি -> `PresencePhones::byKey`, না মিললে 401), rate limiter `presence`, alias `bootstrap/app.php`-এ।
2. Controller (guard শুধু এই চারটি নাম মানে): `PresenceController` (events, status, me, days, review), `PresenceNetworkController` (settings, networks), `PresencePhoneController` (enroll, forget, list, decision), `PresenceGapController` (list, decision)। route `/api/v1/presence/...`, `module:teacher_attendance`; অ্যাডমিনেরগুলো `role:admin` ও `AdminPageRoutes::PRINCIPAL`। body-র যেকোনো স্তরে `bssid`/`ssid` এলে 422 (শুধু অ্যাডমিনের রাউটার সেভ ছাড়া), লগে নয়।
3. রাউটার সেভ: `aa:bb:cc:dd:ee:ff` রূপে, `02:00:00:00:00:00` নয়, দ্বিতীয়বার 422, বাতিল করা ঠিকানা আবার চালু করা যায়। `mode=on` শুধু `PresenceSettings::missing()` খালি হলে; একই PUT-এ `weekly_holidays` (`hr.weekly_holidays`, ১-৭) নেওয়া।
4. Command `presence:settle` (৫ মিনিট পরপর, শেষ `settle_hours`-এ পাওয়া ঘটনার দিনগুলো) ও `presence:prune` (১ বছর); `routes/console.php`।
5. `UserObserver`: password, role বা is_active বদলালে `PresencePhones::voidKeys`; মোবাইল ফোন বাতিলে চাবি মোছা।
6. `StaffAttendanceService::save`: বদলানো সারিতেই `PresenceAnnouncer::edited`; না-বদলানো স্বয়ংক্রিয় সারি ছোঁয়া নয় (নইলে সেটি "হাতে দেওয়া" হয়ে যায়); `PayrollFreeze` থাকলে বদল 422।
7. `DevicePunchProcessor::staff`: `PayrollFreeze` থাকলে `matched`; চেক-ইন বার্তা সঙ্গে সঙ্গে, চেক-আউট বার্তা ১৫ মিনিট পরের job-এ, সারির সময় তখনো একই থাকলে।
8. Push: ঘটনা `presence_in`, `presence_out`, `presence_edited` `Push::EVENTS`-এ; `SendPushJob`-এ প্রথম দুটির লেখা ঘণ্টার সারি থেকে (সময়সহ, D383 (6)); `lang/{bn,en}` `bell.php`, `push.php` (`request_presence_phone`, `presence_phone_approved/refused/revoked`-ও), `errors.php` (`presence_not_staff`, `presence_phone_only`, `presence_phone_taken`, `presence_consent_needed`, `presence_already_decided`); `NoticeCatalog` (MODULES ও নতুন audit নাম); frontend `PushSwitches.jsx`, `target.js`, i18n।
9. নিবন্ধন: `role-matrix.php`, `DepartmentRouteCatalog`, `StaffIdentityBoundary` (নিজের enroll, forget, me), `RouteMiddlewareContractTest`, `RoleMatrixContractTest`, `TenantIsolationTest`, `CrossTenantRouteTest`, tenancy allowlist (`PresencePhones`: `anyInstitution`, `Tenancy::as`), `ExportMap` (চাবির hash, salt, public ঠিকানা বাদ), `TenantPurgeService::ORDER` (gaps, events, networks `mobile_devices`-এর আগে)।
10. নথি: `schema.sql`, `docs/database/migrations.md`, `DATABASE.md`, `API.md`, `API-ERRORS.md`, `AUTHORIZATION.md`, `privacy-and-consent.md`, export map (`tenant_export_ref.py . --write`), DECISIONS, PROGRESS। Trailer: `Task: WIFI.1`, `Change-Request: D383`, `Release: R3`।
11. Test (`router-attendance-session-brief.md`-এর তালিকা), পুরো PHP suite, vitest, lint, build, guard, `verify.py --deep`, `node infra/check-schema-parity.mjs`; তারপর PR।

## নেওয়া সিদ্ধান্ত (DECISIONS.md-এ তুলতে হবে)
- `presence_events`-এ বাড়তি `client_uuid` (একই ঘটনা একবার) ও `mobile_device_id`; `mobile_sync_operation_id` আছে, foreign key নেই (টেবিলটি RM-এ আসবে)।
- "নেটওয়ার্ক বন্ধ": অন্তত ৩ ফোন, অর্ধেকের বেশি ৫ মিনিটের মধ্যে গেলে; তাদের অন্তত অর্ধেক সেদিন ফিরলে। না ফিরলে ১ ঘণ্টা পর চেক-আউট বসে, বার্তাও তখন।
- ফাঁক lenient (`auto_counted`); অ্যাডমিন বাতিল করলে নতুন সারি, বেতনে প্রভাব নেই। ৭ দিনের পুরোনো ঘটনা নেওয়া হয় না। ছুটি বা বন্ধের দিনের ঘটনা রাখা হয় না।
- অপেক্ষমাণ ফোন চাবি পায় না; অনুমোদনের পর পাতা খুললে `enroll` আবার চাবি দেয়। পাসওয়ার্ড বদলে চাবি যায়, অনুমোদন থাকে।
- ভুল ঘড়ির ঘটনা, বেতন-অনুমোদিত মাস, এক দিন চুপ ফোন, একসঙ্গে আসা-যাওয়া (১৪ দিনে ৫ দিন, ৩০ সেকেন্ড) যাচাই তালিকায়।
- চুপ ফোনের মালিককে বলা ও "হাতে হাজিরা দেব" WIFI.2-এ।

## অন্য ঝুলে থাকা কাজ
- **D384 base-এ আছে** (2cf20ac4, ffba2c76; প্রশ্নের উৎস চেনার নিয়ম)। তাই QBSRC.1, পরে QBSRC.2 শুরু করা যায় (D382 + D384)। পুরোনো `claude/d383-draft`-এর স্ক্রিপ্ট চালাবেন না।
- PR 125-128 লাইভে আছে (0d1ace40, মাইগ্রেশন `2027_02_02_000001`), ২০২৬-১২-২৭-এর পর মালিকের জানানো যাচাই ঠিক। হাতে দেখা বাকি: লগইন করে পাসওয়ার্ড দেখা, আসল কোড SMS, আসল রিচার্জ।
- WIFI.1-এর পর ক্রম: WIFI.6, WIFI.2, WIFI.3, WIFI.4, WIFI.5।
