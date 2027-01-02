# D314 — খসড়া (মালিকের অনুমোদনের জন্য)

অনুমোদন দিলে নিচের সারিটি `docs/LOCKED-DECISIONS.md`-এ D313-এর ঠিক পরে বসবে (Claude বসাবে, আলাদা "decision:" commit-এ)। অনুমোদনের আগে কোনো কোড লেখা হবে না।

## যা খুঁজে পাওয়া গেছে (কোড পড়ে)

1. **ছাত্রের ধর্ম এখন খোলা লেখা।** প্রোফাইলে `religion` একটি সাধারণ লেখার ঘর (StudentProfile.jsx, `nullable|string|max:30`), কোনো তালিকা নেই। তাই লাইভে একই ধর্ম নানা বানানে থাকতে পারে ("ইসলাম", "Islam", "মুসলিম", "muslim" …)। হুবহু লেখা মেলানো ভরসাযোগ্য নয়, তাই নিচে (2) রাখা হয়েছে।
2. **চূড়ান্ত ফলাফল ও ট্যাবুলেশনেও (FinalResultService::compute) একই ফাঁক।** এটি পরীক্ষার সব বিষয় প্রতিটি ছাত্রের ধরে; ৪র্থ বিষয়, গ্রুপের বিষয় (D308) বা ধর্ম কিছুই বাদ দেয় না। ধর্ম ঠিক করলে এখানেও লাগবে।
3. মেধাতালিকা (ExamService::meritList) গ্রুপ বাদ দেয় (D308), ধর্ম দেয় না। প্রবেশপত্র (AdmitCardService) ও OMR বিষয়-তালিকা ধরে না, তাই বদলাবে না।

## সারি

| D314 | Religion subjects follow the student's religion (owner, 2026-12-13) | Owner asked (2026-12-13): a religion subject (Class 3-10: Islam / Hindu / Buddhist / Christian religion [and moral] education, board codes 111-114) is taken only by students of that religion; today every student "sits" all four, the sheet never completes and no total / GPA is made. (1) Fixed religion keys `islam`, `hindu`, `buddhist`, `christian`, `other`. NEW nullable column `subjects.religion` (one of the four first keys; NULL = an ordinary subject) by a NEW migration and schema.sql. (2) `students.religion` keeps its column; the student form becomes a select of the same keys (labels via t(), bn/en); a NEW migration maps existing free text to a key where it is unambiguous (ইসলাম / ইসলাম ধর্ম / মুসলিম / মুসলমান / islam / muslim -> islam; হিন্দু / সনাতন / hindu -> hindu; বৌদ্ধ / buddhist / buddhism -> buddhist; খ্রিষ্টান / খ্রিস্টান / christian -> christian; case and spaces ignored) and leaves anything else unchanged; the API then accepts only the keys or NULL. (3) ExamService::sitters: a religion subject lists only students whose religion equals it; a student with no religion (or `other`) sits no religion subject, and the mark-entry screen shows a "religion not set" count. Marks for a student outside the list are refused as today (422 `not_in_exam`). (4) ExamService::sheet and meritList full marks: a religion subject not of the student's religion is left out unless a result for it already exists (same as the 4th subject). (5) FinalResultService::compute (final result / tabulation): a subject the student does not take is left out for that student - another religion's subject, another group's subject (D308) and a 4th subject not theirs - unless a result exists. (6) SubjectRequest validates `religion` (in the four keys, nullable; only for a subject of a class, any class); SubjectResource returns it; the subject form gets a "Religion" select: ordinary / Islam / Hindu / Buddhist / Christian (t(), bn/en, no left/right classes); the subject card shows it. (7) Tests: a Muslim student's sheet has only Islam, a Hindu student's only Hindu; marks for a student of another religion -> 422 `not_in_exam`; all marks entered -> total and GPA made; a final result sheet leaves out the other religions' subjects; ordinary subjects, group subjects and the 4th subject behave as before. Task REL.1, after DLG.2. After deploy the owner sets "religion" on each religion subject of Class 3-10 (8 classes x 4 = 32) and fills the religion of students the migration could not map (the subject page and the student list show how many). |

## যে প্রশ্নের উত্তর আপনার কাছে চাই

- **ধর্ম না দেওয়া ছাত্র:** প্রস্তাব হলো, তাকে কোনো ধর্ম বিষয়ে রাখা হবে না, আর নম্বর তোলার পাতায় "ধর্ম দেওয়া নেই: N জন" দেখাবে। তার শিটে মোট ফল ও GPA তখনই হবে যখন ধর্ম বসানো হবে আর নম্বর দেওয়া হবে।
- **(2) পুরনো লেখা বদলানো:** প্রস্তাব হলো, শুধু পরিষ্কারভাবে চেনা বানানগুলো বদলাবে। বাকিগুলো যেমন আছে তেমনই থাকবে, আর আপনি প্রোফাইল থেকে ঠিক করবেন।
- **(5) চূড়ান্ত ফলাফল:** এখানে গ্রুপ আর ৪র্থ বিষয়ের ফাঁকও একসাথে ঠিক করা হবে।

অনুমোদন দিতে লিখুন: **"D314 অনুমোদন"**। কিছু বদলাতে চাইলে সেটা লিখুন।
