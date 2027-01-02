# D365 খসড়া — IPS Live অ্যাপে পুশ নোটিফিকেশন (মালিক অনুমোদন করেছেন, 2026-12-24)

> **অবস্থা: অনুমোদিত (2026-12-24)।** মূল সিদ্ধান্ত `docs/LOCKED-DECISIONS.md`-এর D365 সারি; এই ফাইল তার ব্যাখ্যা ও ঘটনার তালিকা।

## কেন নতুন সিদ্ধান্ত লাগছে
- পুশ পাঠানোর কাজ (RM.5) D273-এ অনুমোদিত, কিন্তু কোড লেখা হয়নি।
- ফোনের টোকেন জমার API (`/api/mobile/v1`) আলাদা মোবাইল লগইনের জন্য। IPS Live অ্যাপ ওয়েবসাইটের লগইন ব্যবহার করে, তাই ওয়েব লগইন থেকে টোকেন নেওয়ার পথ লাগবে। এটা কোনো সিদ্ধান্তে নেই।
- অনুপস্থিতি, ফি, বকেয়া ও ফলাফলের বার্তা এখন শুধু SMS-এ যায়। পুশের সাথে এগুলোর ইন-অ্যাপ সারিও লাগবে (`notifications.md` P.3)।

## কী হবে
1. **টোকেন:** ওয়েব লগইনের পর অ্যাপ ফোনের টোকেন দেয়, `mobile_devices`-এ জমা হয়। নতুন টেবিল বা কলাম নেই।
2. **টোকেন মোছা:** লগআউট, সব ডিভাইস থেকে লগআউট, admin-এর force logout, অ্যাকাউন্ট বন্ধ, ফোন বাতিল, বা ৯০ দিন অ্যাপ না খুললে। শুধু ওয়েব লগইনের মেয়াদ শেষ হলে মোছে না। একই ফোনে অন্য কেউ লগইন করলে টোকেন তাঁর নামে চলে যায়।
3. **লেখা:** প্রতিটি ঘটনার জন্য নির্দিষ্ট ছোট লেখা। SMS বা ইন-অ্যাপ বার্তার লেখা কপি হয় না, তাই লক-স্ক্রিনে টাকা, নম্বর, বেতন বা অনুপস্থিতির কারণ আসে না।
4. **SMS:** আগের মতোই চলে, পুশ অতিরিক্ত। "SMS-এর বদলে পুশ" ডিফল্টে বন্ধ। OTP সবসময় SMS-এ।
5. **অ্যাপ 1.1.0:** Firebase Messaging, Android 13+ এ অনুমতি চাওয়া, চাপ দিলে সংশ্লিষ্ট পাতা খোলা। Firebase Analytics বা বিজ্ঞাপনের কিছু নয়।

## প্রথম সংস্করণে কোন ঘটনায় পুশ
| ঘটনা | কে পায় | লক-স্ক্রিনের লেখা |
|---|---|---|
| অনুপস্থিতি | অভিভাবক | আজকের হাজিরার বার্তা আছে |
| ফি পরিশোধ | অভিভাবক | ফি পরিশোধের রসিদ এসেছে |
| বকেয়া রিমাইন্ডার | অভিভাবক | ফি সংক্রান্ত একটি বার্তা আছে |
| ফলাফল প্রকাশ | ছাত্র, অভিভাবক | ফলাফল প্রকাশিত হয়েছে |
| নতুন নোটিশ | নোটিশটি যাঁদের জন্য | নতুন নোটিশ এসেছে |
| হোমওয়ার্ক | ছাত্র, অভিভাবক | নতুন হোমওয়ার্ক এসেছে |
| ছুটি | এখন যাঁরা ইন-অ্যাপ বার্তা পান | ছুটির নোটিশ এসেছে |
| নতুন রোল প্রকাশ | এখন যাঁরা ইন-অ্যাপ বার্তা পান | নতুন রোল প্রকাশিত হয়েছে |
| শিক্ষক-কর্মচারীর ছুটি | আবেদনে: মঞ্জুরের অনুমতি যাঁদের আছে সবাই; সিদ্ধান্তে: যাঁর ছুটি | [D366 খসড়ায়](decision-D366-leave-cover-requests-draft.md) |
| বদলি ক্লাসের অনুরোধ, উত্তর ও নিয়োগ | সংশ্লিষ্ট শিক্ষক | [D366 খসড়ায়](decision-D366-leave-cover-requests-draft.md) |

**মালিকের সিদ্ধান্ত (2026-12-24):** উপরের দশটিতেই পুশ যাবে।

**মালিকের সিদ্ধান্ত (2026-12-24):** অ্যাডমিন, শিক্ষক, কর্মকর্তা, কর্মচারী, শিক্ষার্থী ও অভিভাবক, সবাই পুশ পাবেন।

## কোন ভূমিকায় কী পুশ
| ভূমিকা | পুশ |
|---|---|
| অ্যাডমিন | ছুটির আবেদন, নতুন ভর্তির আবেদন, নম্বর অনুমোদনের অপেক্ষা, হাজিরা না নেওয়া শ্রেণি, মেশিন বন্ধ, বিল ও ওয়ালেট, সাপোর্ট, নোটিশ, ছুটির দিন |
| শিক্ষক | বদলি ক্লাসের অনুরোধ, নিজের ছুটির সিদ্ধান্ত, ছাত্রের ছুটি, রুটিন বদল, নম্বর জমা, বেতন, সভা, নোটিশ, ছুটির দিন |
| কর্মকর্তা, কর্মচারী | নিজের ছুটির সিদ্ধান্ত, বেতন, অগ্রিম, নোটিশ, ছুটির দিন; অনুমতি থাকলে সেই কাজের বার্তাও (যেমন ছুটির আবেদন) |
| শিক্ষার্থী | হোমওয়ার্ক, ফলাফল, পরীক্ষার রুটিন, অনলাইন ক্লাস ও পরীক্ষা, রোল, বই ফেরত, অনুষ্ঠান, নোটিশ, ছুটির দিন |
| অভিভাবক | সন্তানের অনুপস্থিতি, ফি, বকেয়া, ফলাফল, হোমওয়ার্ক, সভা ও শিক্ষার্থীর বাকি বার্তা, নোটিশ, ছুটির দিন |

**এখনকার দুটি ফাঁক, এই সিদ্ধান্তে ঠিক হবে**
- ছুটির দিনের বার্তা এখন কর্মকর্তা, কর্মচারী ও অ্যাডমিন পান না; তাঁরাও পাবেন।
- নোটিশ এখন সবাই, ছাত্র, শিক্ষক বা অভিভাবক ধরে পাঠানো যায়, শুধু কর্মকর্তা-কর্মচারীদের জন্য আলাদা করে যায় না; "কর্মকর্তা ও কর্মচারী" যোগ হবে।

**হাতে লিখে সবাইকে পুশ:** নোটিশ প্রকাশ করলেই যাঁদের জন্য নোটিশ, তাঁরা পুশ পান। আলাদা পাতা লাগে না।

**পুশ পেতে লাগবে:** ব্যক্তির নিজের লগইন অ্যাকাউন্ট, IPS Live অ্যাপে লগইন, আর ফোনে নোটিফিকেশনের অনুমতি। না থাকলে আগের মতো SMS ও সাইটের ঘণ্টা।

## সাইটের ঘণ্টা সম্পূর্ণ করা (মালিকের নির্দেশ, 2026-12-24)
**নিয়ম:** যে ঘটনায় বার্তা যায়, তা ঘণ্টাতেও থাকবে। SMS বা পুশ বন্ধ থাকলেও ঘণ্টায় আসে।

| এখন ঘণ্টায় যায় না | এখন কী হয় | কে পাবেন |
|---|---|---|
| অনুপস্থিতি, ফি পরিশোধ, বকেয়া, ফি ফেরত | শুধু SMS | অভিভাবক |
| ফলাফল প্রকাশ | শুধু SMS | ছাত্র, অভিভাবক |
| শিক্ষক-কর্মচারীর ছুটির আবেদন ও সিদ্ধান্ত | শুধু SMS | D366 অনুযায়ী |
| নতুন নোটিশ | শুধু নোটিশের পাতায় | যাঁদের জন্য নোটিশ |
| ছুটির দিন | ঘণ্টায় যায়, তবে সবার কাছে নয় | অ্যাডমিন, কর্মকর্তা, কর্মচারীও |
| বেতন পরিশোধ | কোনো বার্তা নেই | শিক্ষক, কর্মচারী |
| পরীক্ষার রুটিন, ক্লাস রুটিন বদল, নতুন অনুষ্ঠান, অগ্রিমের সিদ্ধান্ত, হাজিরা না নেওয়া শ্রেণি | কোনো বার্তা নেই | "বাড়তি পুশ" গ অংশ |

**ঘণ্টার পর্দাও বদলাবে**
- এখন শুধু শেষ ৮টি বার্তা দেখা যায়; "সব দেখুন" পাতা হবে, পুরনো বার্তাসহ।
- এখন বার্তায় চাপ দিলে কিছু হয় না; চাপ দিলে সংশ্লিষ্ট পাতা খুলবে ও বার্তাটি পড়া হয়েছে ধরা হবে।

ভর্তির ফলাফলের SMS ঘণ্টায় আসবে না, কারণ আবেদনকারীর তখনো লগইন অ্যাকাউন্ট নেই। OTP-ও নয়।

## বাড়তি পুশ
প্রজেক্টে মিলিয়ে দেখা: `claude/r216-omr-d127`, 2026-12-24।

### ক. সাইটের ঘণ্টায় বার্তা এখনই যায়, শুধু পুশ জুড়তে হবে
| কে পায় | ঘটনা |
|---|---|
| ছাত্র, অভিভাবক | হোমওয়ার্ক দেখা হয়েছে; অনলাইন ক্লাস; অনলাইন পরীক্ষা প্রকাশ ও বাতিল; বই ফেরতের তারিখ পার |
| অভিভাবক | অভিভাবক সভা ও আগের দিনের মনে করানো; হোস্টেলে রাতে অনুপস্থিত; আচরণের নোট; বৃত্তির সিদ্ধান্ত; প্রতিযোগিতার পুরস্কার |
| শিক্ষক | ছাত্রের ছুটির আবেদন; নম্বর জমা, অনুমোদন ও ফেরত; নম্বর তোলার মনে করানো; অভিভাবক সভা; প্রশিক্ষণে নাম; বেতন কাঠামো বদল; সম্মানী পরিশোধ; ঝুঁকিতে থাকা ছাত্র |
| Admin | অনলাইনে নতুন ভর্তির আবেদন; নম্বর অনুমোদনের অপেক্ষায়; হাজিরা মেশিন বন্ধ; সাপ্তাহিক সিলেবাসের হিসাব; মডিউলের বিল ও মেয়াদ; ওয়ালেট রিচার্জ; সাপোর্টের উত্তর; ডোমেইন |

### খ. ঘণ্টার বার্তা ও পুশ দুটোই নতুন (ফি ফেরতে এখন শুধু SMS যায়, বেতন পরিশোধে কিছুই না)
| কে পায় | ঘটনা |
|---|---|
| শিক্ষক, কর্মচারী | বেতন পরিশোধ |
| অভিভাবক | ফি ফেরত |

### গ. এখন কোনো বার্তা নেই, নতুন করে বানাতে হবে
| কে পায় | ঘটনা | প্রস্তাব |
|---|---|---|
| ছাত্র, অভিভাবক | পরীক্ষার রুটিন প্রকাশ | হ্যাঁ |
| শিক্ষক | নিজের ক্লাস রুটিন বদল | হ্যাঁ |
| অনুষ্ঠানটি যাঁদের জন্য | নতুন অনুষ্ঠান | হ্যাঁ |
| শিক্ষক, কর্মচারী | অগ্রিম বেতনের সিদ্ধান্ত | হ্যাঁ |
| Admin, প্রধান শিক্ষক | দিনের সারাংশ: কোন শ্রেণির হাজিরা নেওয়া হয়নি | হ্যাঁ, দিনে একবার |
| ছাত্র, অভিভাবক | ছাত্রের জন্মদিনের শুভেচ্ছা, সকাল ৮টায় | হ্যাঁ (মালিক, 2026-12-24) |
| অভিভাবক | বাস ছেড়েছে বা পৌঁছেছে | পরে, বাস GPS (RM.13) হলে |

### ঘ. শেষ যাচাইয়ে পাওয়া, আগের তালিকায় ছিল না
| কে পায় | ঘটনা | এখন |
|---|---|---|
| ছাত্র, অভিভাবক | চূড়ান্ত ফলাফলপত্র প্রকাশ (পরীক্ষার ফলাফল থেকে আলাদা) | কোনো বার্তা নেই |
| অভিভাবক | ফি-র রসিদ বাতিল | পরিশোধের SMS যায়, বাতিলের কিছু যায় না |
| Admin, আবেদনকারী | ফি মওকুফের আবেদন ও সিদ্ধান্ত | কোনো বার্তা নেই |
| আগে যাঁরা বার্তা পেয়েছেন | ছুটির দিন, অনুষ্ঠান বা পরীক্ষার রুটিন বদল বা বাতিল | কোনো বার্তা নেই |
| শিক্ষক | ছাত্র হোমওয়ার্ক জমা দিয়েছে (হোমওয়ার্ক ধরে দিনে একবার) | কোনো বার্তা নেই |
| Admin | বেতন বা সম্মানীর তালিকা অনুমোদনের অপেক্ষায় | কোনো বার্তা নেই |
| শিক্ষক, কর্মচারী | নতুন বিভাগীয় দায়িত্ব | কোনো বার্তা নেই |
| ছাত্র, অভিভাবক | শাখা বদল; বাস বা হোস্টেলের সিট বরাদ্দ ও বদল | কোনো বার্তা নেই |
| Admin | SMS ব্যালেন্স কম | কোনো বার্তা নেই |

### ঙ. দ্বিতীয় যাচাইয়ে পাওয়া (সিস্টেমের রেকর্ড করা সব কাজের তালিকা ধরে)
| কে পায় | ঘটনা | এখন |
|---|---|---|
| ছাত্র, অভিভাবক | প্রকাশিত ফলাফল সংশোধন | অভিভাবককে শুধু SMS |
| ছাত্র, অভিভাবক | অনলাইন পরীক্ষার খাতা দেখা শেষ; অনলাইন পরীক্ষার সময় বদল; পরীক্ষা বাতিলের পর আবার চালু | কোনো বার্তা নেই |
| ছাত্র, অভিভাবক | পরীক্ষার আসন বসানো; সনদ বা TC তৈরি; পরের শ্রেণিতে উত্তীর্ণ | কোনো বার্তা নেই |
| অভিভাবক | হোস্টেলের মাসিক খাবারের বিল | কোনো বার্তা নেই |
| ছাত্র, অভিভাবক | আগের দিন মনে করানো: পরীক্ষা, অনুষ্ঠান, বই ফেরত | কোনো বার্তা নেই |
| যিনি এখনো পড়েননি | নোটিশ পড়ার শেষ তারিখ আসছে | কোনো বার্তা নেই |
| শিক্ষক, কর্মকর্তা, কর্মচারী | নতুন পাতা বা হাজিরা নেওয়ার অনুমতি দেওয়া বা তুলে নেওয়া | কোনো বার্তা নেই |
| শিক্ষক | প্রশিক্ষণ বাতিল | কোনো বার্তা নেই |
| Admin, অনুমোদনকারী | ফি ফেরতের আবেদন; বৃত্তির আবেদন; অভিভাবকের মন্তব্য অনুমোদনের অপেক্ষায়; শিক্ষকের নিজে জমা দেওয়া প্রশিক্ষণ | কোনো বার্তা নেই |
| Admin | অনলাইন পেমেন্ট মেলেনি, যাচাই দরকার; স্টকে মাল কম (স্পেকে আছে, কোডে নেই); নিজস্ব ডোমেইন চালু বা ব্যর্থ; নতুন admin যোগ বা দায়িত্ব হস্তান্তর | কোনো বার্তা নেই |
| যিনি শুরু করেছেন | ছাত্র-তালিকা আপলোড শেষ বা ব্যর্থ | কোনো বার্তা নেই |
| নিজের অ্যাকাউন্ট | ভুল পাসওয়ার্ডে অ্যাকাউন্ট লক; পাসওয়ার্ড বদল; ফোন বা ইমেইল বদল | ফোন বা ইমেইল বদলে শুধু পুরনো ঠিকানায় বার্তা |

### চ. মালিকের যোগ করা (2026-12-24)
| কে পায় | ঘটনা | নিয়ম |
|---|---|---|
| অভিভাবক | সন্তান আজ উপস্থিত বা দেরিতে এসেছে | হাজিরা জমা হলে, শ্রেণি ও দিন ধরে একবার; অবস্থা বদলালে তবেই আবার। SMS যায় না |
| অভিভাবক | প্রতিদিনের হিফজের পড়া | পড়া লেখা হলে, দিনে একবার; শুধু "আজকের হিফজের পড়া লেখা হয়েছে" |
| Admin, হিসাবরক্ষক | হিসাবের খাতা: দিন বা মাস বন্ধ, আবার খোলা, ভাউচার উল্টানো | সাথে সাথে; পুশে টাকার অঙ্ক নেই |
| Admin, হিসাবরক্ষক | দিনে নতুন খরচ ও ভাউচার কয়টি | দিনে একবার, সারাংশ |
| সব admin | সেটিংস বদল: কে, কোন পাতা | একই পাতায় পরপর বদল ১০ মিনিটে এক বার্তা; গোপন key বা মান কখনো নয় |
| প্রশ্নব্যাংকের লেখক | প্রশ্ন বা কনটেন্ট প্রকাশ বা ফেরত; টাকা তোলার আবেদন পরিশোধ বা নামঞ্জুর; নিজের সীমা বা দর বদল | সাইটের ঘণ্টা |
| যাচাইকারী (moderator) | যাচাইয়ের জন্য নতুন প্রশ্ন বা কনটেন্ট | সাইটের ঘণ্টা, দিনে কয়েকটি একসাথে |
| Super admin | নতুন প্রতিষ্ঠান, ওয়ালেট রিচার্জের আবেদন, পেমেন্ট মেলেনি, সাপোর্ট টিকিট, ডোমেইন কেনা, লেখকের টাকা তোলার আবেদন, প্রতিষ্ঠানের admin বদল | সাইটের ঘণ্টা |

**লেখক ও super admin-এর পুশ:** তাঁরা SN LMS-এর মূল সাইটে কাজ করেন। IPS Live অ্যাপ শুধু IPS-এর সাইট খোলে, তাই ওই অ্যাপে তাঁদের পুশ যাবে না। মূল সাইটে এখন ঘণ্টাই নেই; সেটা বানানো হবে (BELL.3)। তাঁদের ফোনে পুশের জন্য আলাদা অ্যাপ ও আলাদা সিদ্ধান্ত লাগবে।

**ইচ্ছা করে বাদ:** বই নেওয়া বা ফেরত দেওয়ার মুহূর্ত, স্বাস্থ্য-তথ্য বদল, দর্শনার্থীর আসা-যাওয়া।

**আর যাতে বাদ না পড়ে:** সব ঘটনার একটি তালিকা কোডে থাকবে। সিস্টেমে রেকর্ড হওয়া প্রতিটি কাজের পাশে হয় "কে বার্তা পান", নয় "কেন বার্তা নেই" লেখা থাকতে হবে। নতুন কাজ যোগ করে এটা না লিখলে স্বয়ংক্রিয় পরীক্ষা ফেল করবে।

**কারিগরি ফাঁক, একই সাথে ঠিক হবে**
- ভবিষ্যৎ তারিখের নোটিশ: প্রকাশের সময় হলে বার্তা যাওয়ার ব্যবস্থা এখন নেই।
- শিক্ষকের ওয়েব লগইন ২ ঘণ্টা, admin-এর ১ ঘণ্টা ব্যবহার না করলে শেষ হয়। লগইন শেষ হলেও পুশ আসবে; চাপ দিলে আগে লগইন, তারপর সেই বার্তা।

**জন্মদিন:** জন্মতারিখ এখন শুধু ছাত্রদের আছে, শিক্ষক-কর্মচারীদের জন্মতারিখের ঘরই নেই।

### নিয়ন্ত্রণ
- Admin প্রতিটি ঘটনার পুশ আলাদা করে চালু বা বন্ধ করেন, SMS সেটিংসের পাশে।
- প্রত্যেকে নিজের প্রোফাইল থেকে নিজের পুশ বন্ধ করতে পারেন।
- আচরণ, ঝুঁকি, বেতন ও ফি ফেরতের পুশে বিস্তারিত থাকে না, শুধু "একটি বার্তা আছে"।

## মালিকের অনুমোদিত পছন্দ (2026-12-24)
1. **বাড়তি পুশ:** ক ও খ-এর সব, গ-এর "হ্যাঁ" লেখা ছয়টি আর ঘ, ঙ ও চ-এর সব; প্রথম দশটির পরে ধাপে ধাপে।
2. **প্রতিষ্ঠান:** সার্ভার সব প্রতিষ্ঠানের জন্য তৈরি, আপাতত শুধু IPS-এ চালু।
3. **রাতের বার্তা:** যখনকার তখনই যায়।

## কাজের ভাগ
ওয়েবসাইট ও সার্ভারের কাজ গিটহাব সেশনের ([নির্দেশ](push-github-session-brief.md)); অ্যাপের কাজ তার পরে, আলাদা সেশনে।

| টাস্ক | কোথায় | কী |
|---|---|---|
| RM.5 | সার্ভার | FCM HTTP v1 দিয়ে পাঠানো, পরীক্ষায় fake (D273) |
| BELL.1 | সার্ভার | প্রথম দশ ঘটনার ঘণ্টার বার্তা, ছুটির দিন সবার কাছে, নোটিশে "কর্মকর্তা ও কর্মচারী" |
| BELL.2 | ওয়েবসাইট | "সব দেখুন" পাতা, চাপ দিলে সংশ্লিষ্ট পাতা |
| BELL.3 | সার্ভার, ওয়েবসাইট | মূল সাইটে ঘণ্টা: লেখক, যাচাইকারী ও super admin |
| PUSH.1 | সার্ভার | ওয়েব লগইন থেকে টোকেন জমা ও মোছা; দশ ঘটনার পুশ, ঘটনা ধরে চালু/বন্ধ |
| PUSH.2 | ওয়েবসাইট | অ্যাপের সাথে সংযোগ, পুশ চালু/বন্ধের সেটিং, চাপ দিলে সঠিক পাতা |
| PUSH.3 | সার্ভার | বাড়তি ঘটনার ঘণ্টার বার্তা ও পুশ (ক, খ, গ, ঘ, ঙ, চ), PUSH.1 ও PUSH.2-এর পরে |
| APP 1.1.0 | `ips-live-android` | Firebase Messaging, অনুমতি, নতুন ভার্সন |

## অনুমোদনের আগে জানার মতো
- প্রাইভেসি পাতা D282 অনুযায়ী হুবহু আপনার লেখা। পুশের টোকেন ও Firebase-এর কথা যোগ করতে হবে; নতুন লেখা আপনি অনুমোদন করবেন।
- Play Console-এর Data safety ফর্মও মেলাতে হবে।
- Service account key শুধু সার্ভারে থাকবে, রিপো বা চ্যাটে নয়।

## LOCKED-DECISIONS-এর সারি

| D365 | Push notifications in the IPS Live app through the web login (owner, 2026-12-24; extends D268 (7), D273 RM.5, D282) | Owner approved (2026-12-24). (1) RM.5 is built as `docs/modules/notifications.md` P.1-P.6 says (FCM HTTP v1, `SendPushJob`, fakes in tests). No new package on the server: the existing `google/apiclient` or Laravel `Http`. The placeholder `FCM_SERVER_KEY` in `api/.env.example` is replaced by `FCM_PROJECT_ID` and `FCM_CREDENTIALS` (a file path). (2) Task PUSH.1: the IPS Live WebView app uses the web session, so an authenticated web route registers and clears the push token of the current user's phone in `mobile_devices` (`device_uuid`, `platform`, `app_version`, `push_token`); no new table or column for it; the mobile API and its Bearer login are unchanged. The token is never returned or logged (D38). One push token belongs to one user: registering it clears it from any other row. (3) The token is cleared on logout, logout-all, force logout, deactivation, phone revocation, an UNREGISTERED answer, and after 90 days without the app being opened; ending one web session from the session list clears all of that user's push tokens (the app registers again when opened); the expiry of a web login or a lockout after wrong passwords does not clear it. A revoked phone is refused. (4) Events in the first version: attendance_absent, fee_paid, fee_due_reminder, result_published, new notice, homework_new, holiday_new, roll_published, staff_leave (submitted, decided) and leave_substitution (request, answer, assignment, change); P.5 is extended by the last five. The recipients and texts of the last two are those of D366. Everyone gets push: admin, teacher, accountant / officer, staff, student and parent, each for their own events. The holiday notice also goes to admins, accountants and staff; notices gain the target `staff` (accountants and staff; append-only migration), and publishing a notice pushes to its audience once, at its publish time. (4a) Second part, after those: push for every in-app notice type that exists on 2026-12-24 (list in the draft file, part A); salary paid and fee refund get an in-app row and push (part B); new notices for exam routine published, a change in the teacher's own routine, a new event, a salary-advance decision, and one daily list of classes with no attendance taken for admins and users with the attendance page, and a birthday greeting at 08:00 to an active student and the parents (`students.date_of_birth`; 29 February is greeted on 28 February in other years) (part C); and part D: result sheet published, fee receipt cancelled, fee waiver requested / decided, a holiday, event or exam routine changed or cancelled (to those told before), homework submitted (one per homework per day to its teacher), payroll or payout list waiting for approval, a new department duty, section / transport / hostel place changed, SMS balance low; and part E: a published result corrected, online exam graded / re-timed / attempt restored, seat plan made, certificate or TC issued, promoted to the next class, hostel mess bill, day-before reminders (exam, event, book due), a notice still unread before its `ack_deadline`, page or attendance access given or removed, training cancelled, requests waiting for a decision (fee refund, scholarship, parent testimonial, self-reported training), an online payment in `review`, stock at the reorder level, own domain active or failed, admin handover, a student import finished or failed, and to the account owner: account locked, password changed, phone or email changed. Part F (owner, 2026-12-24): to the parents a child marked present or late (once per class and day, again only when the status changes, never by SMS) and the daily hifz entry (once a day); to admins and accountants a cash book day or period closed or reopened, a voucher reversed, and one daily count of new expenses and vouchers; to every admin a settings change (who and which page, changes of one page within 10 minutes as one notice, never a value or a secret); to question-bank writers their content published or returned, their withdrawal paid or rejected, their caps or rates changed; to moderators content waiting for review; to the super admin a new institution, wallet recharge request, payment in review, support ticket, domain purchase, writer withdrawal request and admin handover. Writers, moderators and the super admin work on the central host: task BELL.3 gives that host the same bell and notifications page (platform users only, never a tenant's rows); the IPS Live app opens one institution only, so push for them needs its own app and decision. Left out on purpose: a book issued or returned, a health record change, visitor check-in and check-out. (4d) One event catalogue in code names for every audited action who is told, or why nobody is; a test fails when an audited action is missing from it. A notice with a future `published_at` is announced once when that time comes. (4c) The site bell is complete: every event that sends a person with an account an SMS or a push also writes an in-app row, whatever the SMS or push setting (never OTP or password reset); the bell gets an "all notifications" page with older rows, and opening a row marks it read and opens its related page. This part (BELL.1, BELL.2, BELL.3) does not need Firebase. (4b) The admin switches push on or off per event beside the D208 SMS modes. An event with no in-app row today gets one, for the recipient's own account in the same institution only (D25). (5) Push text is a fixed short text per event in the user's language, never a copy of the SMS or in-app body: no amount, mark, salary, health or absence reason. `data` carries only `notification_id` and `type`. (6) SMS rules (D208) are unchanged and push is extra; "push instead of SMS" is off by default; OTP and password reset are always SMS. (7) Push is off per institution by default and is switched on for IPS first. Messages are sent when the event happens, with no quiet hours. (8) Task PUSH.2: the site hands the token over only inside the IPS Live app, offers a push on/off choice (`users.notification_preferences.push`), and opens the related page when a notification is tapped; the app opens `/notifications/open/{id}` and the site chooses the page, after sign-in when needed; an unknown type opens the notifications page. The names shared by the app and the site are in `owner/push-github-session-brief.md`. (9) The Android app (own repository) adds Firebase Cloud Messaging only, without Analytics or advertising, and asks for POST_NOTIFICATIONS on Android 13+. (10) The privacy page (D282) and the Play Data safety form are updated with the owner's approved text before the app version with push is released. (11) The service-account key stays on the server only, never in a repository. Browser web push and iOS are not part of this decision. Tasks in order (the LCR tasks of D366 may come between BELL.2 and RM.5): BELL.1, BELL.2, RM.5, PUSH.1, PUSH.2, PUSH.3; BELL.3 any time after BELL.2. Commits carry their `Task:` and `Change-Request: D365`. |
