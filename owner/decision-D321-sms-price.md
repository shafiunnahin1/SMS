# সিদ্ধান্ত D321 — SMS মডিউলের মাসিক দাম বাদ (মালিক, 2026-12-14)

মালিক চ্যাটে বললেন: "SMS-এর ৪০ টাকা দামের তালিকা থেকে বাদ দাও", আর মোট ৪,৯৬০ বেছে নিলেন।

| D321 | SMS has no monthly module price; all modules together 4,960 a month (owner, 2026-12-14; amends D288) | Owner approved (2026-12-14). (1) `sms` in docs/pricing/modules.csv gets `price_override_monthly` 0: SMS is paid only by use from the wallet (D56/D218), as the code already bills it. (2) New totals from pricing_calc: every module together 4,960 a month, 53,568 a year (10% yearly discount), one-time licence 1,48,800; the core package 1,880 a month, 20,304 a year, licence 56,400. (3) The client and self-hosted PDFs, the brochure (D289) and the README are rebuilt / updated with these numbers; module_prices.json (D320 BIL.2) is regenerated (the code never billed SMS, so no module price changes). (4) Nothing else in D288 changes. Task: PRC.6. Commits carry `Change-Request: D321`. |
