# খসড়া সিদ্ধান্ত D278 — প্রশ্নব্যাংক ও শিক্ষা উপকরণ অফলাইনে সেভ (মোবাইল অ্যাপ)

> এজেন্টের খসড়া (2026-12-11)। মালিকের চ্যাট-নির্দেশ: "শিক্ষক, শিক্ষার্থী সবাই চাইলে প্রশ্নব্যাংক এর প্রশ্ন ও শিক্ষা উপকরণ অফলাইনে সেভ করে রাখতে পারবে।" চারটি প্রশ্নে মালিকের উত্তর নিচে বসানো। আপনি `owner\approve-D278.ps1` চালিয়ে `Change-Request: D278` দিয়ে commit করলে তবেই অনুমোদন।

## মালিকের উত্তর (2026-12-11)
- **কী সেভ করা যাবে:** চারটিই। প্রশ্নব্যাংকের প্রশ্ন ও উত্তর; কনসেপ্ট, স্লাইড, বই, PDF; শিক্ষকের স্টাডি মেটেরিয়াল; হোমওয়ার্ক ও সিলেবাস।
- **কেনা জিনিসের সুরক্ষা:** এনক্রিপ্ট করে শুধু অ্যাপের ভেতরে।
- **জায়গা:** ব্যবহারকারী নিজে বেছে নেবেন; ভিডিও সেভ হবে না।
- **কখন:** RM.2-এর পরে, নতুন টাস্ক হিসেবে।

## কে কী সেভ করতে পারবেন
নিয়ম একটাই: **ওয়েবে যা দেখতে পারেন, ফোনে শুধু সেটাই সেভ করতে পারবেন।** অ্যাপ নিজে কোনো নতুন অধিকার দেয় না।

| জিনিস | শিক্ষক | শিক্ষার্থী |
|---|---|---|
| প্রশ্নব্যাংকের প্রশ্ন (লেখা ও বিকল্প, সঠিক উত্তর চিহ্ন ছাড়া) | হ্যাঁ | হ্যাঁ |
| প্রশ্নের উত্তর ও ব্যাখ্যা | প্রতিষ্ঠান কিনে থাকলে (`qb_unlocks`) বা বিনামূল্য-নিয়মে | নিজে কিনে থাকলে (`qb_student_unlocks`) বা বিনামূল্য-নিয়মে |
| কনসেপ্ট, স্লাইড, বই, PDF | একই নিয়মে; না কেনা থাকলে শুধু বিনামূল্যের পাতাগুলো (`first_n_pages_free`) | একই |
| শিক্ষকের স্টাডি মেটেরিয়াল (`class_materials`) | নিজের দেওয়াগুলো | নিজের ব্যাচ বা প্রোগ্রামের; লিংক হলে শুধু শিরোনাম |
| হোমওয়ার্ক (বিবরণ ও ফাইল) | নিজের দেওয়াগুলো | নিজের ব্যাচ বা প্রোগ্রামের |
| সিলেবাস ও পাঠ-পরিকল্পনা | নিজের ব্যাচ ও বিষয়ের | সিলেবাস শুধু যদি প্রতিষ্ঠান `syllabus.show_parents` চালু রাখে; পাঠ-পরিকল্পনা নয় |

- **উত্তর কখনো ফাঁস নয়** (question-bank.md §২): যার অধিকার নেই, তার ফোনে উত্তর পৌঁছায়ই না। সার্ভার ওয়েবের একই নিয়মে বাছাই করে।
- অভিভাবক, হিসাবরক্ষক আর অন্য কর্মচারী এই টাস্কে নেই।

## ফোনে কীভাবে থাকবে
- **নিজে বেছে সেভ:** প্রতিটি জিনিসে "অফলাইনে রাখুন" বোতাম। কিছুই নিজে থেকে নামে না।
- **জায়গার সীমা:** শুরুতে ১ GB, সেটিংসে ব্যবহারকারী বদলাতে পারেন। সীমা ছাড়ালে নতুন সেভের আগে জানানো হয়। কোনোটি কত জায়গা নিয়েছে তা দেখা যায়, আলাদা করে মোছা যায়।
- **ভিডিও:** শুধু অনলাইনে, সেভ হয় না।
- **এনক্রিপশন:** সব সেভ করা জিনিস, বিনামূল্যেরটাও, অ্যাপের এনক্রিপ্টেড স্টোরে থাকে (RM.6-এর একই এনক্রিপ্টেড ডাটাবেস ও ফাইল-কী, Android Keystore-এ)। অ্যাপের বাইরে খোলা, শেয়ার, প্রিন্ট বা অন্য অ্যাপে পাঠানো যায় না। কেনা জিনিসের পর্দায় স্ক্রিনশট ও স্ক্রিন-রেকর্ড বন্ধ (Android `FLAG_SECURE`)।
- **অধিকার শেষ হলে মুছে যায়:** প্রতিটি সিঙ্কে সার্ভার বর্তমান অনুমোদিত তালিকা পাঠায়। তালিকায় না থাকলে ফোন সেটি মুছে ফেলে। কারণ হতে পারে কুইজ-প্যাকেজের মেয়াদ শেষ, ব্যাচ বদল, শিক্ষকের বিষয় বদল বা জিনিসটি মুছে ফেলা। লগআউট, ফোন-বাতিল আর ৫ বার ভুল PIN-এও মুছে যায় (mobile-app.md §৩-এর একই নিয়ম)।
- **অফলাইনে কতদিন:** কেনা জিনিস শেষ সফল সিঙ্কের পর ৩০ দিন পর্যন্ত অফলাইনে খোলে। তারপর একবার অনলাইনে গিয়ে সিঙ্ক করতে হয়, না হলে খোলে না (মোছে না)। এতে মেয়াদ-শেষ প্যাকেজ চিরকাল খোলা থাকে না। বিনামূল্যের জিনিস ও প্রতিষ্ঠানের নিজের উপকরণে এই সীমা নেই।
- **ডাউনলোড:** একবারের, অল্প সময়ের (৫ মিনিট) signed লিংক, ব্যবহারকারী ও ফোনের সঙ্গে বাঁধা। কেনার হিসাবে কোনো বদল নেই: সেভ করা মানে নতুন কেনা নয়, টাকাও কাটে না।
- **লগ:** ফোন, নাম বা টাকার অঙ্ক লগে নয় (G9)।

## কাজ ও ক্রম
- **RM.16 — সার্ভার:**
  - `GET /api/mobile/v1/offline/catalog`: কী সেভ করা যায়, আকার, content-hash, অফলাইন-মেয়াদ, আর বর্তমান অনুমোদিত id-তালিকা।
  - `POST /api/mobile/v1/offline/items/{kind}/{id}/link`: এক-বারের ডাউনলোড-লিংক।
  - RM.2-এর পরে; RM.1–RM.2-এর token, ফোন আর `mobile.version` ব্যবহার করে।
  - **নতুন টেবিল বা কলাম নেই।**
- **RM.17 — অ্যাপ:** "অফলাইন লাইব্রেরি" পর্দা, সেভ বোতাম, জায়গার সীমা, মোছা, ৩০ দিনের নিয়ম। RM.6 ও RM.7 হওয়ার পরে; ততদিন বন্ধ।
- **ফাইল:** `docs/modules/mobile-app.md`-এ নতুন অংশ (§১৭)। `docs/release/rm-scope.json`-এ দুটি টাস্ক: RM.16 চালানোযোগ্য, RM.17 বন্ধ। `infra/spec-verify/gen_rm_plan.py` ও `test_rm_plan.py`-এ চালানোযোগ্য তালিকায় RM.16। `docs/AGENT-PLAN-RM.md` আবার তৈরি। নতুন package নয়।

## সারি

| D278 | RM: question bank and study content saved offline on the phone | Owner approved (2026-12-11). Owner: "teachers and students may save question-bank questions and learning materials offline". (1) Who and what: teachers and students may save, item by item, only what the web already lets them open: question-bank questions (stem and options, never the correct mark); answers and explanations only when unlocked for them (`qb_unlocks` for the institution's teachers, `qb_student_unlocks` or package access for a student, or a free rule); concepts, slides, books and PDFs on the same rule, otherwise only their free pages (`first_n_pages_free`); `class_materials` (teacher: own; student: own batch or program; links as titles only); homework text and files (same scope); syllabus units and lesson plans for a teacher's own batches and subjects, syllabus for a student only when `syllabus.show_parents` is on. Parents and staff are out of scope. Answers never reach a phone that may not see them. (2) On the phone: nothing downloads by itself; default limit 1 GB, user-adjustable, per-item size shown and deletable; videos stay online only. Everything saved, free items included, is stored encrypted inside the app (the RM.6 encrypted store, key in Android Keystore); it cannot be opened, shared or printed outside the app; screens with purchased content set `FLAG_SECURE`. (3) Removal: every sync returns the current permitted id list per kind and the app deletes what is not in it (expiry, batch or subject change, deletion); logout, device revocation and five wrong PINs delete it as in mobile-app.md section 3. Purchased items open offline up to 30 days after the last successful sync, then need one online sync (locked, not deleted). (4) Server: `GET /api/mobile/v1/offline/catalog` and `POST /api/mobile/v1/offline/items/{kind}/{id}/link` (one-time signed link, 5 minutes, bound to user and device); saving is not a purchase and moves no money; no new table, column or package; no PII or amounts in logs. (5) Tasks: RM.16 server, executable after RM.2; RM.17 app screen, blocked until RM.6 and RM.7. Allowed under `Change-Request: D278`: `docs/modules/mobile-app.md` new section 17, `docs/release/rm-scope.json` (RM.16 executable, RM.17 blocked), `infra/spec-verify/gen_rm_plan.py` and `test_rm_plan.py` executable list plus RM.16, regenerated `docs/AGENT-PLAN-RM.md`. Every other D273 limit stands. |
