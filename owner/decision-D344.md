# D344 — FRR.1-এর নতুন route-এর জন্য guard-এর অনুমতি (খসড়া)

ভিত্তি: D343 (FRR.1)।

## কী হয়েছে
D343 অনুযায়ী FRR.1-এ একটি নতুন route আছে: `POST /result-sheets/{id}/copy` (ফলাফল শিট অন্য শ্রেণিতে কপি)। এটি `ResultSheetController`-এ, যা আগের release (R2, D197 AAD.2)-এর controller। guard-এর তালিকায় এই controller শুধু AAD.2-এর জন্য খোলা, তাই FRR.1-এর commit guard-এ আটকায় (C4)। D342-এ টেবিলের বেলায় ঠিক এমনটাই হয়েছিল।

## যা হবে
guard-এ একটি লাইন: FRR.1 `ResultSheetController` ব্যবহার করতে পারে। আর কিছু বদলায় না।

`owner/decision-D344.ps1` মালিক চালালে সারি যোগ হয় ও guard-এ লাইনটি বসে।
