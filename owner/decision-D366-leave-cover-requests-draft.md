# D366 খসড়া — ছুটির আগে বদলি শিক্ষকের অনুরোধ (মালিক অনুমোদন করেছেন, 2026-12-24)

> **অবস্থা: অনুমোদিত (2026-12-24)।** মূল সিদ্ধান্ত `docs/LOCKED-DECISIONS.md`-এর D366 সারি। পুশের অংশ [D365 খসড়ার](decision-D365-push-notifications-draft.md) উপর নির্ভর করে; বাকি অংশ পুশ ছাড়াও চলে (ওয়েবসাইটের ঘণ্টায় বার্তা)।

## আপনার চাওয়া ও এখনকার অবস্থা
| আপনার চাওয়া | এখন আছে? |
|---|---|
| ছুটির আবেদন, একাধিক দিনের জন্য | আছে |
| প্রতি পিরিয়ডে শুধু ফ্রি শিক্ষকের তালিকা | আছে, তবে আবেদন জমার পরে |
| ছুটি মঞ্জুরের সময় বদলি শিক্ষক বাছাই | আছে |
| ফিরিয়ে দিলে আবার যে কাউকে অনুরোধ | আছে, তবে শুধু মঞ্জুরকারী পারেন |
| ফোনে ছুটি নিলে মঞ্জুরকারীর নিজে এন্ট্রি | আছে, তবে এন্ট্রি ও মঞ্জুর দুই ধাপে |
| **আবেদনের আগেই** শিক্ষকদের অনুরোধ ও তাঁদের সম্মতি | **নেই।** এখন শিক্ষক শুধু নাম প্রস্তাব করেন; সেই শিক্ষক তখন জানতে পারেন না |
| মঞ্জুরের অনুমতি যাঁদের আছে, সবার কাছে বার্তা | **নেই।** এখন শুধু admin-রা SMS পান |
| পুশ নোটিফিকেশন | নেই (D365) |

## কীভাবে চলবে
**উদাহরণ:** আগামীকাল নাহিন স্যারের ৩টি পিরিয়ড।

1. নাহিন স্যার ছুটির ধরন, তারিখ ও কারণ দেন। আবেদন **খসড়া** থাকে, মঞ্জুরকারীরা তখনো দেখেন না।
2. তাঁর পিরিয়ডগুলো দিন ধরে ধরে আসে। একটি পিরিয়ডে চাপ দিলে **ওই সময়ে ফ্রি** শিক্ষকদের ড্রপডাউন খোলে। যাঁর তখন ক্লাস, অন্য বদলি ক্লাস বা ছুটি আছে, তিনি তালিকায় আসেন না।
3. ১ম পিরিয়ডে বায়েজিদ স্যার, ২য়-তে কাদির স্যার, ৩য়-তে আসমা ম্যাডামকে বেছে **অনুরোধ পাঠান**। তিনজনই বার্তা পান।
4. তাঁরা **গ্রহণ** বা **ফিরিয়ে দিন** চাপেন। ভুল চাপ ঠেকাতে ফিরিয়ে দেওয়ার আগে একবার নিশ্চিত করতে বলে।
5. কেউ ফিরিয়ে দিলে নাহিন স্যার বার্তা পান। ওই পিরিয়ডে আবার **যে কোনো ফ্রি শিক্ষককে, আগের জনকেও,** অনুরোধ পাঠানো যায়।
6. নাহিন স্যার **আবেদন জমা দেন**। ছুটি মঞ্জুরের অনুমতি যাঁদের আছে সবাই বার্তা পান এবং প্রতিটি পিরিয়ডের অবস্থা দেখেন: কে রাজি, কার উত্তর বাকি, কোনটি খালি।
7. যে কোনো একজন মঞ্জুর করলে হয়ে যায়। রাজি হওয়া শিক্ষকদের আবার গ্রহণ করতে হয় না। আবেদনকারী ও বদলি শিক্ষকেরা বার্তা পান।

**শিক্ষক না বেছেও** আবেদন জমা দেওয়া যায়; মঞ্জুরকারী খালি পিরিয়ডে শিক্ষক বসান বা খালি রেখেই মঞ্জুর করেন।

**ফোনে ছুটি নিলে** যাঁর অনুমতি আছে তিনি এক পর্দায় শিক্ষক, তারিখ ও বদলি শিক্ষক বেছে সরাসরি মঞ্জুর-করা ছুটি এন্ট্রি করেন।

## কারা মঞ্জুর করতে পারেন
Admin, আর যাঁদের ব্যক্তির পাতায় **"ছুটি"** পাতায় **edit** টিক দেওয়া আছে (D312, D353): প্রধান শিক্ষক, সহকারী প্রধান, অন্য শিক্ষক বা কর্মকর্তা। কেউ নিজের ছুটি নিজে মঞ্জুর করতে পারেন না।

## কে কখন বার্তা পান
| ঘটনা | কে পান | লক-স্ক্রিনের লেখা |
|---|---|---|
| ক্লাস নেওয়ার অনুরোধ | অনুরোধ-পাওয়া শিক্ষক | ক্লাস নেওয়ার একটি অনুরোধ এসেছে |
| গ্রহণ বা ফিরিয়ে দেওয়া | অনুরোধকারী | আপনার অনুরোধের উত্তর এসেছে |
| ছুটির আবেদন জমা | মঞ্জুরের অনুমতি যাঁদের আছে সবাই | নতুন ছুটির আবেদন এসেছে |
| মঞ্জুর, নামঞ্জুর, বাতিল | যাঁর ছুটি | আপনার ছুটির আবেদনের সিদ্ধান্ত হয়েছে |
| বদলি শিক্ষক নিয়োগ বা বদল | নিযুক্ত শিক্ষক, আগেরজন | বদলি ক্লাসের দায়িত্বে পরিবর্তন হয়েছে |
| ছুটি নামঞ্জুর বা বাতিল হওয়ায় বদলি ক্লাস বাতিল | বদলি শিক্ষক | বদলি ক্লাসের দায়িত্বে পরিবর্তন হয়েছে |

ছুটির কারণ বদলি শিক্ষকেরা দেখেন না, শুধু মঞ্জুরকারীরা দেখেন।

## আবেদনের আগের অনুরোধে SMS (মালিকের সিদ্ধান্ত, 2026-12-24)
অনুরোধ ও তার উত্তরে পুশ ও সাইটের ঘণ্টা সবসময় যায়। SMS-ও যাবে কি না, admin সেটিংসে চালু বা বন্ধ করেন; **শুরুতে বন্ধ**। এটা SMS সেটিংসের ঘটনা-তালিকায় (D208) "ক্লাস নেওয়ার অনুরোধ" নামে আলাদা একটি সারি।

## মালিকের বাছাই (2026-12-24)
1. মঞ্জুরকারী কাউকে বদলি দিলে সাথে সাথে কার্যকর হয়; শিক্ষক বার্তা পান, আলাদা গ্রহণ লাগে না।
2. অনুরোধ গ্রহণ করার পর শিক্ষক নিজে সরে যেতে পারেন না; আবেদনকারী (মঞ্জুরের আগে) বা মঞ্জুরকারী বদলান।

## কাজের ভাগ
| টাস্ক | কী |
|---|---|
| LCR.1 | খসড়া অবস্থা, আবেদনের আগে অনুরোধ, গ্রহণ ও ফিরিয়ে দেওয়া (সার্ভার) |
| LCR.2 | অনুরোধের SMS সেটিং, মঞ্জুরে রাজি শিক্ষকদের বহাল রাখা, সরাসরি নিয়োগ, এক ধাপে এন্ট্রি, সবার কাছে বার্তা (সার্ভার) |
| LCR.3 | শিক্ষকের পর্দা: পিরিয়ড, ড্রপডাউন, অনুরোধ, জমা |
| LCR.4 | মঞ্জুরকারীর পর্দা: পুরো পরিকল্পনা, শিক্ষক বদল, ফোনের ছুটি এন্ট্রি |

পুশ আসবে D365-এর RM.5 ও PUSH.1 শেষ হলে।

**আগে মিলিয়ে নিতে হবে:** IPS-এ "বদলি শিক্ষক" মডিউল চালু এবং শিক্ষকদের রুটিন বসানো আছে কি না। রুটিন না থাকলে পিরিয়ড বা ফ্রি শিক্ষকের তালিকা আসবে না।

## LOCKED-DECISIONS-এর সারি

| D366 | Leave with cover requests before it is submitted; every permitted approver is told (owner, 2026-12-24; amends D199/D200 slot rules, D201; adds one event to D208) | Owner approved (2026-12-24). (1) A teacher's leave can be kept as a `draft`: `leave_applications.status` gains `draft` (append-only migration, `schema.sql` updated). A draft is seen only by its applicant, is not in the approvers' list, uses no leave balance and does not make the applicant unavailable to others. (2) On a draft or pending leave the applicant opens each not-started period of each working day, sees only teachers free for the whole period (the existing `LeaveCoverService::unavailable` rules) and sends a request; this replaces the silent nomination. The asked teacher accepts or declines before approval; declining asks for confirmation. (3) After a decline, or for an unanswered request the applicant withdraws, the applicant may ask any free teacher again, the same one included. A teacher who accepted cannot withdraw; the applicant (before approval) or an approver clears it. (4) The leave is submitted at any time, with every, some or no period covered; the approver sees each period as agreed, waiting or empty. (5) Agreement on a leave that is not approved gives no attendance or class rights. On approval, agreed covers that are still available stay confirmed without a second acceptance; one no longer available becomes a gap with a reason; waiting requests stay open. Rejecting or cancelling the leave ends its covers and tells those teachers. (6) An approver may choose or change the substitute of any not-started period; the approver's choice is confirmed at once and the teacher is told (changes "offered, never confirmed" of D200). (7) Approvers are the admin and every active user with `edit` on the `leave` page (D312, D353), choosing substitutes on that page included; nobody approves or enters their own leave through it. One approval is enough. (8) An approver may enter a leave for a teacher or staff member who asked by phone, with substitutes, as approved in one step; it is audited with who entered it. (9) In-app notices are written for: cover request, its answer, leave submitted (all approvers), leave decided (the applicant), cover assigned / changed / ended (the teacher). Push for these types follows D365 with fixed texts; no notice to a substitute carries the leave reason. (10) SMS for requests and their answers before approval is a new D208 event `cover_request`, shown in the SMS settings, which the admin switches on or off (the same off / auto / manual modes); default `off`. Every other SMS stays as D201 / D208. (11) The institution lock, idempotency, versions, append-only events and availability re-checks of D96/D99/D200 stay; tests that assert the changed rules change only to these rules, every other assert is kept. No new table; if the event-type list must be widened it is a new migration. Tasks in order: LCR.1, LCR.2, LCR.3, LCR.4. Commits carry their `Task:` and `Change-Request: D366`. |
