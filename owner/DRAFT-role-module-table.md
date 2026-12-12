# খসড়া: রোল × মডিউল × পেজ (মালিকের দেখার জন্য, এখনো কোড বদলানো হয়নি)

উৎস: `frontend/src/nav/menu.js` (এটি `docs/AUTHORIZATION.md`-এর মেনুর হুবহু কপি)। দাম: নতুন নথির ১ক-১গ; বাকি মডিউলের দাম `docs/pricing/modules.csv`-এর শ্রেণি থেকে (A ৳২০০, B ৳৫০০, C ৳১,০০০)।

চিহ্ন: **মূল** = মূল প্যাকেজে (৳৭,৮০০), **ফ্রি** = সবসময় খোলা, **ঐচ্ছিক** = আলাদা কিনতে হয়। ফাঁকা ঘর = ঐ রোলের মেনুতে এই মডিউলের কোনো পাতা নেই।

## ১. রেজিস্ট্রেশন

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| ছাত্র রেজিস্ট্রেশন (নতুন; students + enrollments) (`student_reg`) | মূল ৳500 | ছাত্রছাত্রী `/admin/students`<br>batches `/admin/batches` |  | ছাত্রছাত্রী `/staff/students` |  |  |  |
| শিক্ষক ও কর্মচারী রেজিস্ট্রেশন (নতুন) (`staff_reg`) | মূল ৳200 | শিক্ষক `/admin/teachers`<br>কর্মচারী `/admin/hr/staff` |  |  |  |  |  |

## ২. উপস্থিতি

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| দৈনিক হাজিরা (`attendance`) | মূল ৳500 | উপস্থিতি `/admin/attendance` | উপস্থিতি `/teacher/attendance` | উপস্থিতি `/staff/attendance` |  | উপস্থিতি `/parent/attendance` | উপস্থিতি `/student/attendance` |
| পিরিয়ড-ভিত্তিক হাজিরা (`period_attendance`) | ঐচ্ছিক ৳200 | Period হাজিরা `/admin/attendance/periods` | আমার period `/teacher/periods` |  |  |  |  |
| শিক্ষক-কর্মচারীর হাজিরা (`teacher_attendance`) | মূল ৳200 | শিক্ষক-কর্মচারী উপস্থিতি `/admin/hr/attendance` |  |  |  |  |  |
| কার্ড/QR যন্ত্রে হাজিরা (`attendance_devices`) | ঐচ্ছিক ৳500 | উপস্থিতি-ডিভাইস (RFID/QR) `/admin/devices` | কার্ড ও যন্ত্রের ID `/teacher/device-cards` | কার্ড ও যন্ত্রের ID `/staff/device-cards` |  |  |  |
| ছাত্রের ছুটির আবেদন (`student_leave`) | মূল ৳200 | ছাত্রের ছুটি `/admin/leave/students` | ছাত্রের ছুটি `/teacher/leave/students` |  |  | ছুটির আবেদন `/parent/leave` |  |

## ৩. ক্লাস ও পাঠদান

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| ক্লাস-রুটিন (`routine`) | মূল ৳500 | রুটিন `/admin/academic/routine` | রুটিন `/teacher/routine` |  |  |  | রুটিন `/student/routine` |
| বদলি শিক্ষক (`substitution`) | ঐচ্ছিক ৳200 | বদলি শিক্ষক `/admin/academic/substitutions` | বদলি ক্লাস `/teacher/substitutions` | বদলি শিক্ষক `/staff/substitutions` |  |  |  |
| শিক্ষা-ক্যালেন্ডার (`academic_calendar`) | ফ্রি | একাডেমিক ক্যালেন্ডার `/admin/academic/calendar` | একাডেমিক ক্যালেন্ডার `/teacher/calendar` |  |  | একাডেমিক ক্যালেন্ডার `/parent/calendar` | একাডেমিক ক্যালেন্ডার `/student/calendar` |
| সিলেবাস ও পাঠ-পরিকল্পনা (`syllabus`) | ঐচ্ছিক ৳500 | সিলেবাস ও পাঠ-পরিকল্পনা `/admin/academic/syllabus` | সিলেবাস-অগ্রগতি `/teacher/syllabus` | পাঠ-পরিকল্পনা `/staff/lesson-plans` |  | সিলেবাস `/parent/syllabus` | সিলেবাস `/student/syllabus` |
| বাড়ির কাজ (`homework`) | মূল ৳200 | হোমওয়ার্ক `/admin/homework` | হোমওয়ার্ক `/teacher/homework` |  |  | হোমওয়ার্ক `/parent/homework` | হোমওয়ার্ক `/student/homework` |

## ৪. পরীক্ষা ও ফলাফল

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| পরীক্ষা ও মার্কশিট (`exams`) | মূল ৳1000 | ফলাফল `/admin/exams/results`<br>পরীক্ষা ও ফলাফল `/admin/exams` | নম্বর এন্ট্রি `/teacher/marks` |  |  | ফলাফল `/parent/results` | ফলাফল `/student/results` |
| চূড়ান্ত ফলাফল ও Tabulation Sheet (`result_sheets`) | মূল ৳500 | ফাইনাল ফলাফল ও Tabulation `/admin/exams/result-sheets` |  |  |  |  |  |
| প্রবেশপত্র (`admit_card`) | ফ্রি | প্রবেশপত্র `/admin/exams/admit-cards` |  |  |  |  |  |
| মেধা-তালিকা ও ফল-SMS (`merit_list`) | ফ্রি | মেধা তালিকা `/admin/exams/merit-list` |  |  |  |  |  |
| শ্রেণি-উত্তরণ ও ছাড়পত্র (`promotion_tc`) | মূল ৳200 | প্রমোশন ও TC `/admin/academic/promotion` |  |  |  |  |  |
| সনদ ও প্রত্যয়নপত্র (`certificates`) | ফ্রি | সনদ `/admin/certificates` |  |  |  |  |  |
| অনলাইন কুইজ (`online_quiz`) | ঐচ্ছিক ৳500 | অনলাইন পরীক্ষা `/admin/quiz` | অনলাইন পরীক্ষা `/teacher/quiz` | অনলাইন পরীক্ষা `/staff/quiz` |  | অনলাইন পরীক্ষা `/parent/quiz` | অনলাইন পরীক্ষা `/student/quiz` |
| প্রশ্নব্যাংক ও প্রশ্নপত্র (`question_bank`) | ফ্রি | প্রশ্নব্যাংক `/admin/question-bank`<br>প্রশ্নপত্র `/admin/question-bank/papers`<br>শিক্ষা-উপকরণ `/admin/study-materials`<br>প্রশ্নব্যাংকের খরচ `/admin/question-bank/spending` | প্রশ্নব্যাংক `/teacher/question-bank`<br>প্রশ্নপত্র `/teacher/question-bank/papers` |  |  |  | প্রশ্নব্যাংক `/student/question-bank`<br>প্র্যাক্টিস `/student/practice`<br>আমার ভুলগুলো `/student/mistakes`<br>আমার শ্রেণি `/student/my-class` |
| অনলাইন কুইজ (`quiz`) | ফ্রি |  |  |  |  |  | কুইজ `/student/quizzes` |

## ৫. ফি ও হিসাব

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| ফি ও রসিদ (`fees`) | মূল ৳1000 |  |  | ফি আদায় `/staff/fees/collect`<br>ছাড় ও মওকুফ `/staff/fees/waivers` | ফি আদায় `/accountant/fees/collect`<br>বকেয়া `/accountant/fees/dues`<br>ছাড় ও মওকুফ `/accountant/fees/waivers`<br>রিফান্ড `/accountant/refunds` | ফি ও পেমেন্ট `/parent/fees` | ফি `/student/fees` |
| ফি কিস্তিতে (`fee_installment`) | মূল ৳200 | কিস্তি `/admin/fees/installments` |  |  | কিস্তি `/accountant/fees/installments` |  |  |
| অনলাইন ফি-পেমেন্ট (`online_payment`) | মূল ৳500 | অনলাইন পেমেন্ট `/admin/payments`<br>পেমেন্ট সেটআপ `/admin/settings/payments` |  |  | অনলাইন পেমেন্ট `/accountant/payments` |  |  |
| ক্যাশবুক (`cashbook`) | মূল ৳500 | ক্যাশবুক `/admin/fees/cashbook` |  |  | ক্যাশবুক `/accountant/cashbook` |  |  |
| খরচের হিসাব (`expenses`) | মূল ৳200 | আয়-ব্যয় `/admin/expenses` |  |  | আয়-ব্যয় `/accountant/expenses` |  |  |
| পূর্ণ হিসাব-খাত (`accounting`) | ঐচ্ছিক ৳1000 |  |  |  | হিসাব-খাতা `/accountant/accounting` |  |  |
| বৃত্তি ও ফি-ছাড় (`scholarships`) | মূল ৳200 | বৃত্তি `/admin/scholarships` |  | বৃত্তি `/staff/scholarships` |  | বৃত্তি `/parent/child/scholarships` | বৃত্তি `/student/scholarships` |
| দান ও তহবিল (`donations`) | ঐচ্ছিক ৳500 |  |  |  | দান ও অনুদান `/accountant/donations` |  |  |

## ৬. যোগাযোগ

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| SMS সেবা (`sms`) | মূল ৳200 | SMS `/admin/sms`<br>SMS টেমপ্লেট `/admin/sms/templates`<br>SMS ক্যাম্পেইন `/admin/sms/campaigns`<br>জরুরি বার্তা `/admin/sms/emergency` |  |  |  |  |  |
| নোটিশ ও বিজ্ঞপ্তি (`notices`) | ফ্রি | নোটিশ `/admin/notices`<br>অফিসিয়াল চিঠি `/admin/letters` | নোটিশ `/notices` |  |  | নোটিশ `/notices` | নোটিশ `/notices` |
| অভিভাবক-সভা (`parent_meeting`) | ঐচ্ছিক ৳200 | অভিভাবক সভা `/admin/meetings` | অভিভাবক সভা `/teacher/meetings` | অভিভাবক সভা `/staff/meetings` |  | সভা `/parent/meetings` |  |
| অনুষ্ঠান ও ক্যালেন্ডার (`events`) | ফ্রি | ইভেন্ট `/admin/events` |  | ইভেন্ট `/staff/events` |  | পুরস্কার `/parent/child/awards` | পুরস্কার `/student/awards` |
| ঝুঁকি-সতর্কতা (`risk_alerts`) | ঐচ্ছিক ৳200 | সহায়তা প্রয়োজন (ছাত্র-সতর্কতা) `/admin/risk` | সহায়তা প্রয়োজন `/teacher/risk` |  |  |  |  |

## ৭. কর্মী ও বেতন

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| বেতন ও ছুটি (`hr_payroll`) | মূল ৳1000 |  | আমার বেতন `/teacher/salary`<br>ছুটি `/teacher/leave` |  | বেতন প্রদান `/accountant/hr/payroll`<br>অগ্রিম `/accountant/hr/advances`<br>সমন্বয় `/accountant/hr/adjustments`<br>ইনক্রিমেন্ট প্রস্তাব `/accountant/hr/revisions` |  |  |
| শিক্ষকের প্রতি-ক্লাস পারিশ্রমিক (`teacher_payouts`) | ঐচ্ছিক ৳200 | শিক্ষকের পারিশ্রমিক `/admin/teacher-payouts`<br>শিক্ষক পেমেন্ট `/admin/teacher-payouts` | আমার পারিশ্রমিক `/teacher/payouts` |  | শিক্ষকের পারিশ্রমিক `/accountant/teacher-payouts` |  |  |
| শিক্ষক-প্রশিক্ষণ (`cpd`) | ঐচ্ছিক ৳200 | শিক্ষক-প্রশিক্ষণ (CPD) `/admin/hr/training` | আমার প্রশিক্ষণ `/teacher/training` | শিক্ষক-প্রশিক্ষণ (CPD) `/staff/training` |  |  |  |

## ৮. ভর্তি ও প্রচার

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| ভর্তি-চক্র (`admission_cycle`) | ঐচ্ছিক ৳1000 | ভর্তি-চক্র (পরীক্ষা/তালিকা/লটারি) `/admin/admission` |  |  | ভর্তির আবেদন-ফি `/accountant/admission` |  |  |
| ভর্তিচ্ছুদের তালিকা (`leads`) | ঐচ্ছিক ৳200 | ভর্তি-আবেদন `/admin/leads` | ভর্তির রেফারেল `/teacher/referrals` | ভর্তি-আবেদন `/staff/leads`<br>ভর্তির রেফারেল `/staff/referrals` |  |  |  |
| প্রতিষ্ঠানের ওয়েবসাইট (`public_site`) | ঐচ্ছিক ৳500 | ওয়েবসাইট `/admin/settings/website` |  |  |  |  |  |

## ৯. ক্যাম্পাস

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| স্টোর ও ইনভেন্টরি (`inventory`) | ঐচ্ছিক ৳500 | স্টোর / ইনভেন্টরি `/admin/inventory` |  |  | স্টোর `/accountant/inventory` |  |  |
| লাইব্রেরি (`library`) | ঐচ্ছিক ৳500 | লাইব্রেরি `/admin/library` | লাইব্রেরি জরিমানা `/accountant/library` | লাইব্রেরি `/staff/library` |  | লাইব্রেরি `/parent/library` | লাইব্রেরি `/student/library` |
| পরিবহন (`transport`) | ঐচ্ছিক ৳500 | পরিবহন `/admin/transport` |  | পরিবহন `/staff/transport` |  | পরিবহন `/parent/transport` | পরিবহন `/student/transport` |
| হোস্টেল (`hostel`) | ঐচ্ছিক ৳500 | হোস্টেল `/admin/hostel` |  | হোস্টেল `/staff/hostel` |  | হোস্টেল `/parent/hostel` | হোস্টেল `/student/hostel` |
| ID কার্ড (`id_cards`) | ফ্রি | আইডি কার্ড `/admin/students/id-cards` |  |  |  |  |  |
| দর্শনার্থী নিবন্ধন (`visitors`) | ঐচ্ছিক ৳200 | ভিজিটর `/admin/visitors` |  | দর্শনার্থী-খাতা `/staff/visitors` |  |  |  |
| স্বাস্থ্য-তথ্য (`health`) | ঐচ্ছিক ৳200 | স্বাস্থ্য `/admin/health` | শিক্ষার্থীর জরুরি স্বাস্থ্য-তথ্য `/teacher/health` | স্বাস্থ্য-রেকর্ড `/staff/health` |  | স্বাস্থ্য `/parent/child/health` |  |
| আচরণ-লগ (`behavior`) | ঐচ্ছিক ৳200 | আচরণ `/admin/behavior` | আচরণ-লগ `/teacher/behavior` | আচরণ-লগ `/staff/behavior` |  | আচরণ `/parent/child/behavior` |  |
| বাসের লাইভ GPS (`gps`) | ঐচ্ছিক ৳500 | বাস ট্র্যাকিং (লাইভ) `/admin/transport/live` |  |  |  |  |  |

## ১০. বিশেষায়িত

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| অনলাইন ক্লাস (`online_class`) | ঐচ্ছিক ৳500 | অনলাইন ক্লাস `/admin/online-class` | অনলাইন ক্লাস `/teacher/online-class` | অনলাইন ক্লাস `/staff/online-class` |  | অনলাইন ক্লাস `/parent/online-class` | অনলাইন ক্লাস `/student/online-class` |
| হিফজ ও মাদ্রাসা-সুবিধা (`hifz`) | ঐচ্ছিক ৳200 | হিফজ `/admin/hifz` | হিফজ `/teacher/hifz` |  |  | হিফজ `/parent/hifz` |  |
| প্রাক্তন শিক্ষার্থী (`alumni`) | ঐচ্ছিক ৳200 | প্রাক্তন শিক্ষার্থী `/admin/alumni` |  | প্রাক্তন শিক্ষার্থী `/staff/alumni` |  |  |  |
| একাধিক শাখা (`multi_branch`) | ঐচ্ছিক ৳1000 | শাখা/ক্যাম্পাস `/admin/settings/branches` |  |  |  |  |  |
| অ্যানালিটিক্স ড্যাশবোর্ড (`analytics`) | ঐচ্ছিক ৳500 | বিশ্লেষণ `/admin/analytics` | বিশ্লেষণ `/teacher/analytics` |  | ফি বিশ্লেষণ `/accountant/analytics` | বিশ্লেষণ `/parent/analytics` | বিশ্লেষণ `/student/analytics` |
| AI সহকারী (`ai_assistant`) | ঐচ্ছিক ৳1000 | AI সহকারী `/admin/ai`<br>AI নির্দেশনা `/admin/ai-help` | AI সহকারী `/teacher/ai` | AI সহকারী `/staff/ai` | AI সহকারী `/accountant/ai` | AI সহকারী `/parent/ai` | AI সহকারী `/student/ai` |

## মূল (ফ্রি)

| মডিউল | ধরন | অ্যাডমিন | শিক্ষক | কর্মকর্তা (অফিস) | হিসাবরক্ষক | অভিভাবক | ছাত্রছাত্রী |
|---|---|---|---|---|---|---|---|
| মৌলিক প্রতিবেদন (`reports`) | ফ্রি | রিপোর্ট `/admin/reports` |  |  | রিপোর্ট `/accountant/reports` |  |  |
| সহায়তা (`support`) | ফ্রি | সাপোর্ট `/admin/support` |  |  |  |  |  |
| পুরনো তথ্য আনা (`data_migration`) | ফ্রি | ডেটা আমদানি (পুরনো সিস্টেম থেকে) `/admin/settings/imports` |  |  |  |  |  |

## মডিউল ছাড়া পাতা (এখন সবসময় দেখায়, যার অনুমতি আছে তাকে)

- **অ্যাডমিন:** ড্যাশবোর্ড `/admin/dashboard`, programs `/admin/academic/programs`, বিষয় `/admin/academic/subjects`, ফি আদায় `/admin/fees/collect`, বকেয়া `/admin/fees/dues`, ফি-র খাত `/admin/fees/categories`, ছাড় ও মওকুফ `/admin/fees/waivers`, রিফান্ড `/admin/fees/refunds`, কর্মকর্তা অ্যাকাউন্ট `/admin/staff`, বিভাগ ও দায়িত্ব `/admin/departments`, ব্যক্তির দায়িত্ব `/admin/access`, বিভাগ-মোড `/admin/staff-mode`, বেতন-উপাদান `/admin/hr/salary-components`, ইনক্রিমেন্ট ও পরিবর্তন `/admin/hr/revisions`, বাৎসরিক ইনক্রিমেন্ট `/admin/hr/increments`, বোনাস `/admin/hr/bonus`, সমন্বয় (জরিমানা/ওভারটাইম) `/admin/hr/adjustments`, অগ্রিম ও ঋণ `/admin/hr/advances`, বেতন প্রদান (Payroll) `/admin/hr/payroll`, ভবিষ্যৎ তহবিল `/admin/hr/pf`, ছুটি `/admin/hr/leave`, বেতন-রিপোর্ট `/admin/hr/reports`, ভাউচার `/admin/accounting/vouchers`, অ্যাকাউন্ট-চার্ট `/admin/accounting/accounts`, বাজেট `/admin/accounting/budgets`, ব্যাংক মিলান `/admin/accounting/bank`, হিসাব-রিপোর্ট `/admin/accounting/reports`, দাতা `/admin/donations/donors`, তহবিল `/admin/donations/funds`, প্রচারণা `/admin/donations/campaigns`, দান ও রসিদ `/admin/donations`, সাধারণ `/admin/settings/general`, থিম ও চেহারা `/admin/settings/appearance`, ডোমেইন `/admin/settings/domain`, SMS Sender ID `/admin/settings/sms`, স্মারক নম্বর `/admin/settings/memo`, মাদ্রাসা সেটিংস `/admin/settings/madrasa`, স্মারক রেজিস্টার `/admin/memo-register`, শব্দ-কোষ `/admin/settings/terminology`, এক্সপোর্ট / ব্যাকআপ `/admin/settings/exports`, সাবস্ক্রিপশন `/admin/subscription`, ওয়ালেট `/admin/wallet`
- **শিক্ষক:** ড্যাশবোর্ড `/teacher/dashboard`, batches `/teacher/batches`, শিক্ষা-উপকরণ `/teacher/materials`, বার্তা `/teacher/messages`
- **কর্মকর্তা (অফিস):** আমার বিভাগ `/staff/departments`, আমার তথ্য `/staff/profile`
- **হিসাবরক্ষক:** ড্যাশবোর্ড `/accountant/dashboard`
- **অভিভাবক:** ড্যাশবোর্ড `/parent/dashboard`, বার্তা `/parent/messages`
- **ছাত্রছাত্রী:** ড্যাশবোর্ড `/student/dashboard`, ওয়ালেট `/student/wallet`, শিক্ষা-উপকরণ `/student/materials`

## সুপারঅ্যাডমিন

সুপারঅ্যাডমিনের পাতাগুলো প্ল্যাটফর্মের, কোনো প্রতিষ্ঠানের মডিউলের অধীন নয়: ড্যাশবোর্ড, প্রতিষ্ঠান, প্রধান অফিস ও শাখা, ওয়ালেট রিচার্জ, অনলাইন ফি পেমেন্ট, Payout অ্যাকাউন্ট, Settlement, SMS Sender ID, কাস্টম ডোমেইন, থিম প্রিসেট, সাপোর্ট টিকিট, কুপন, প্রতিষ্ঠান export / backup / import, রিপোর্ট, প্রশ্নব্যাংক: পাঠ্যক্রম, প্রশ্নব্যাংক: লেখক, প্রশ্নব্যাংক: প্রশ্ন, প্রশ্নব্যাংক: প্রশ্ন খুঁজুন, প্রশ্নব্যাংক: JSON/TOON আমদানি, প্রশ্নব্যাংক: কনসেপ্ট, প্রশ্নব্যাংক: স্লাইড, বই ও PDF, প্রশ্নব্যাংক: দাম ও নিয়ম, প্রশ্নব্যাংক: ব্লুপ্রিন্ট, প্রশ্নব্যাংক: কুইজ ও প্যাকেজ, প্রশ্নব্যাংক: লেখকের টাকা তোলা, প্রশ্নব্যাংক: পরীক্ষা-ব্যাচ (SSC/HSC), AI সহকারী: নির্দেশনা, AI সহকারী: সেটিং ও রিপোর্ট, সাবস্ক্রিপশন, মডিউলের মূল্য, অনলাইন পরীক্ষার ক্যামেরা-ফি, কুপন, সেটিংস। মডিউল চালু/বন্ধ ও দাম "মডিউল-দাম" ও প্রতিষ্ঠানের পাতায়; নতুন ভাগে সেখানে student_reg ও staff_reg যোগ হবে।
