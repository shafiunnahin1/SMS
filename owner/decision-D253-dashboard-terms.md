# খসড়া সিদ্ধান্ত D253 — ড্যাশবোর্ডে শ্রেণি, শ্রেণি-শাখা, বিভাগ ও প্রতিষ্ঠানের শাখা আলাদা করে দেখানো

> এজেন্টের খসড়া (2026-12-08)। মালিক বলেছেন: "ড্যাশবোর্ডে শ্রেণী, শ্রেণীর অভ্যন্তরীন শাখা, বিভাগ ও প্রতিষ্ঠানের শাখা স্পষ্ট হতে হবে"; "বিভাগ বলতে গ্রুপ: যেমন বিজ্ঞান, মানবিক, ব্যবসা"। মালিক অনুমোদন দিলে সারিটি `docs/LOCKED-DECISIONS.md`-এ D252-এর পরে যোগ হবে (`Change-Request: D253`), তারপর guard-এ টাস্ক DSH.1। পুশ নয়।

## সমস্যা
- school ড্যাশবোর্ডের "শাখাসমূহ 34" কার্ড আসলে `batches` (শ্রেণির ভিতরের শাখা, status `upcoming`/`running`) গোনে — `api/app/Http/Controllers/Shared/DashboardController.php`, `frontend/src/pages/common/Dashboard.jsx` (`term('batches')`)।
- school/college-এ `batch` = "শাখা" (`api/config/institution_types.php`), আবার D250-এর প্রতিষ্ঠানের শাখা/ক্যাম্পাসও "শাখা" — একই শব্দে দুটি ভিন্ন জিনিস।
- শ্রেণি, বিভাগ, প্রতিষ্ঠানের শাখার কোনো কার্ড নেই।

## চারটি জিনিস (নতুন টেবিল/কলাম/package নেই)
| ড্যাশবোর্ডে | উৎস | কখন দেখাবে |
|---|---|---|
| শ্রেণি | `programs` (`is_active`) | সবসময় |
| শ্রেণি-শাখা | `batches` (`upcoming`/`running`) | সবসময় |
| বিভাগ (বিজ্ঞান/মানবিক/ব্যবসায়) | `programs.group_name` (`science`/`humanities`/`business`; `general` বাদ) — প্রতি বিভাগে সক্রিয় শিক্ষার্থী | শুধু যদি কোনো সক্রিয় শ্রেণিতে বিভাগ থাকে |
| প্রতিষ্ঠানের শাখা | D250 (`parent_institution_id`, `is_head_office`) | শুধু head office-এ, `multi_branch` চালু থাকলে |

## প্রস্তাবিত সারি
| D253 | Dashboard separates class, section, group and institution branch (owner, 2026-12-08) | Owner approved (2026-12-08). For school and college the term `batch`/`batches` becomes bn "শ্রেণি-শাখা"/"শ্রেণি-শাখাসমূহ" (en Section/Sections and ar unchanged) in `api/config/institution_types.php`, so "শাখা" alone means only the D250 institution branch; coaching and private_batch terms are unchanged. The admin dashboard (`GET /admin/dashboard` and `frontend/src/pages/common/Dashboard.jsx`) shows separate cards: classes (active `programs`), sections (`batches` with status upcoming/running, with the hint "শ্রেণির ভিতরের শাখা"), groups (active students per `programs.group_name` science/humanities/business, shown only when an active class has a group; `general` excluded) and institution branches (count of branches, shown only on a head office with `multi_branch` enabled, D250). The attendance summary labels its count as sections taken/total. No new table, column, endpoint, permission or package; existing response keys stay and new keys are only added. UI text in bn/en/ar through `t()`/`useTerms()`; 360px and desktop. Task DSH.1 (after FNT.1): API test (counts per card, group card hidden without groups, branch card hidden when `multi_branch` is off or not head office, tenant isolation), vitest for the cards, full suite green. |

## মালিকের কাছে
অনুমোদন দিলে বলুন "D253 অনুমোদন"। বদল চাইলে কোন অংশ, তা বলুন।
