# বাগ: ইমপোর্ট চালানো শেষে "failed" হয়, অথচ সারিগুলো তৈরি হয়ে যায়

মালিকের নোট, কোডিং এজেন্টের জন্য (২০২৬-১২-১১)। লাইভ সাইট ips.snlms.com-এ ধরা পড়েছে।

## কী ঘটেছে
- ডেটা আমদানি #1 (শিক্ষার্থী, ৮৩৭ সারি) চালানো হয়েছিল। পরীক্ষায় ফল ছিল ৭৭৪ ok, ০ ত্রুটি, ৬৩ বাদ।
- `RunImportJob` queue-তে চলে ৭৭৪ জন শিক্ষার্থী ঠিকমতো তৈরি করেছে।
- এরপর কাজটির status হয়ে গেছে `failed`, আর `rollback_until` থেকে গেছে `null`। ফলে ৭ দিনের মধ্যে ইমপোর্ট ফেরানোর সুযোগ চালু হয়নি।
- `summary.failure`-এ লেখা আছে:
  `SQLSTATE[23000]: 1048 Column 'user_id' cannot be null ... insert into audit_logs`

## কারণ
- `api/app/Services/ImportService.php:108`-এ ইমপোর্ট চালানো শেষে `AuditLog::record('import.run', $job, ...)` লেখা হয়।
- `AuditLog::record` (`api/app/Models/AuditLog.php:47`) `user_id` নেয় `auth()->id()` থেকে। queue job-এ কোনো লগইন করা ব্যবহারকারী থাকে না, তাই মান `null` হয়।
- অথচ `audit_logs.user_id` কলাম NOT NULL।
- একই সমস্যা ঘটার কথা `import.rolled_back`-এর ক্ষেত্রেও (লাইন ১৩০), rollback যদি queue-তে চলে।

## যা চাই
- queue-তে চলা ইমপোর্টের অডিট-লগে ইমপোর্ট শুরু করা ব্যবহারকারীর id বসবে।
  - সেই id `ImportJob`-এ সংরক্ষিত থাকলে সেটা ব্যবহার করতে হবে।
  - না থাকলে job dispatch করার সময় পাঠাতে হবে।
- লক্ষ্য রাখতে হবে, সব সারি সফল হলে কাজ যেন `done` হয় আর `rollback_until` বসে।
- একটি feature test লাগবে: queue (sync driver)-এ ইমপোর্ট চালালে status `done` হবে, অডিট-লগে সঠিক `user_id` থাকবে, আর rollback করা যাবে।
- `docs/database/schema.sql` বা অডিট-লগের নিয়ম বদলাতে হলে আগে থামুন। নিয়ম অনুযায়ী `docs/BLOCKED.md` বা Change-Request।

## লাইভ ডেটা
ইমপোর্ট #1-এর ৭৭৪ জন শিক্ষার্থী আসল। কোড ঠিক করার পর এই কাজটি নতুন করে চালাবেন না বা ফেরাবেন না। চাইলে মালিক নিজে এর status ঠিক করবেন।
