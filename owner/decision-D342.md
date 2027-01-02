# D342 — EXF.3-এর migration-কে guard-এ অনুমতি (D341 সম্পূর্ণ করে) (খসড়া)

D341 বলে EXF.3-এ `exam_groups`-এ নতুন কলাম `kind` আসবে (নতুন migration)। কিন্তু guard-এর টেবিল-তালিকায় (`R21_TABLES`) `exam_groups` শুধু EXG.1 (D297)-এর নামে আছে, তাই EXF.3-এর migration commit guard আটকাবে (D332 → D333-এর মতো একই ফাঁক)।

## যা হবে
guard-এ শুধু একটি লাইন: EXF.3 `exam_groups` বদলাতে পারে (D342)। আর কিছু বদলায় না; D341-এর বাকি সব যেমন আছে।
`owner/decision-D342.ps1` মালিক চালালে সারি যোগ হয় ও guard-এ লাইনটি বসে।
