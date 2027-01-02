# খসড়া সিদ্ধান্ত D320 — মেয়াদ শেষে ওয়ালেট থেকে স্বয়ংক্রিয় নবায়ন; D288-এর দাম সিস্টেমে

> এজেন্টের খসড়া (2026-12-14)। এজেন্ট এটি অনুমোদন করেনি এবং `docs/LOCKED-DECISIONS.md`-এ যোগ করেনি।
> নিচে [ক]/[খ] চিহ্নিত জায়গায় মালিকের পছন্দ লাগবে; বাকিটা প্রস্তাব।

## এখন যা আছে (কোডে চালু)
- D187: নতুন প্রতিষ্ঠান ৩০ দিন সব মডিউল ফ্রি (trial)। তারপর মডিউল-প্রতি মাসিক বা বাৎসরিক বিল; মাঝপথে যোগ করলে আনুপাতিক।
- মেয়াদ শেষে বিল না দিলে ৭ দিন grace (সতর্কবার্তা), তারপর মডিউল শুধু-দেখা (read-only); তথ্য কখনো মোছে না।
- D218/D220: বিল দেওয়া হয় ওয়ালেট থেকে, **কিন্তু শুধু admin "ওয়ালেট থেকে পরিশোধ" চাপলে।** কিছুই নিজে থেকে কাটা হয় না।
- মডিউলের দাম `module_prices` টেবিলে, শুরুতে ০ — Super Admin হাতে বসান। D288-এর দাম (A 40, B 130, C 260) সিস্টেমে নিজে থেকে বসেনি।
- D290-এর purchase plan (একবার কেনা + storage ভাড়া) এখনো শুধু দামের PDF-এ; বিলিং কোডে নেই। (এই খসড়ার বাইরে, পরে আলাদা সিদ্ধান্ত।)

ফলে "স্বয়ংক্রিয় বিলিং"-এর আসল ফাঁক: মেয়াদ শেষ হলে নতুন মেয়াদের বিল নিজে থেকে তৈরি ও পরিশোধ হয় না।

## সারি (খসড়া)

| D320 | Automatic renewal of module subscriptions from the wallet; D288 prices loaded into module_prices (owner, 2026-12-14; amends D218 (4) "nothing is taken automatically") | Owner approved (2026-12-14). (1) Auto-renewal, on by default for every institution; the admin can switch it off on `/admin/subscription` (one setting per institution, not per module). (2) Once a day (the existing 00:40 job, Asia/Dhaka), for every paid module whose paid period or trial ends within the next [ক: 3] days and that is not cancelled: the server prices the next period with the existing quote (same cycle as the last period; a trial-only module renews monthly; running coupon applied), and if the wallet holds the whole amount, takes it in one transaction exactly as "pay from wallet" does (ledger type `subscription`, `payments.method = wallet`, one invoice with all of that institution's due modules). Never below zero, never part of an invoice. (3) Short balance: nothing is taken; the admins get the existing notice with the amount needed; the job tries again each day; once the period ends, D187 (3) grace (7 days) and read-only follow unchanged; a later top-up is picked up by the next daily run, and "pay from wallet" by hand still works. (4) Reminder [খ: 7] days before a period ends: admins are notified of the coming amount and the wallet balance (in-app; SMS only if the institution's SMS setting allows, charged as usual). (5) Prices: a seeder/command loads the D288 class prices from `docs/pricing/settings.json` + `modules.csv` into `module_prices` as new rows (append-only, effective from the run; free modules 0); the Super Admin can still change any price afterwards. Existing paid periods are not repriced. (6) No new table; one new column `institutions.auto_renew BOOLEAN NOT NULL DEFAULT TRUE` (migration + schema.sql under this decision). Amounts Decimal / integer paisa, half up (G9); financial rows append-only (D32). (7) Tests with fakes only: renews when the wallet is enough, nothing taken when short, switched off means nothing taken, one invoice for several modules, no double charge on a second run the same day, another institution untouched. (8) Tasks: BIL.1 (column, setting, daily renewal, reminder, tests), BIL.2 (D288 prices into module_prices), BIL.3 (switch and next-renewal line on /admin/subscription, bn/en). |

## আপনার কাছে প্রশ্ন
- **[ক]** মেয়াদ শেষের কত দিন আগে টাকা কাটা শুরু হবে? প্রস্তাব: ৩ দিন আগে (ব্যালান্স কম হলে রিচার্জের সময় থাকে)।
- **[খ]** কত দিন আগে মনে করিয়ে দেওয়া হবে? প্রস্তাব: ৭ দিন আগে।
- স্বয়ংক্রিয় নবায়ন সবার জন্য শুরুতে **চালু** থাকবে (admin বন্ধ করতে পারবেন) — ঠিক আছে কি?
- D288-এর দাম (A 40, B 130, C 260) সিস্টেমে বসিয়ে দেওয়া হবে — ঠিক আছে কি?
