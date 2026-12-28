# D383: ফোন পকেটে রেখেই স্কুলের রাউটার দিয়ে হাজিরা, iPhone-এর ব্যবস্থা, অ্যাপে স্থায়ী লগইন

তারিখ: ২০২৬-১২-২৭। `owner/decision-D383.ps1` চালালে অনুমোদিত হয়।
মালিকের নির্দেশ: আলাদা ইন্টারনেট IP নেই, রাউটারের ঠিকানা দিয়ে মেলাতে হবে; ফোন পকেটে থাকতেই হাজিরা (সবচেয়ে গুরুত্বপূর্ণ); হাজিরা বসলেই পুশ; অ্যাডমিন সেটিংস থেকে রাউটার সেভ করবেন; নিজে বোতাম চাপলেও রাউটার মিলতে হবে; iPhone-এর জন্য ব্রাউজারেও ব্যবস্থা; অ্যাপে সবসময় লগইন; অ্যাডমিন ও হিসাবরক্ষকের অ্যাপে ফিঙ্গারপ্রিন্ট বা PIN; শেষ উপায় হিসেবে দায়িত্বপ্রাপ্তদের কাছে হাজিরার অনুরোধ, আর তাঁরা নিজেরাও এন্ট্রি, বাতিল, দেরি দিতে পারবেন।

## অ্যাপ একটিই
IPS Live একটিই অ্যাপ থাকবে; শিক্ষক, কর্মকর্তা, কর্মচারী, অভিভাবক, শিক্ষার্থী সবার প্যানেল এতেই চলবে। রাউটারের হাজিরা, লোকেশন অনুমতি, বোতাম ও হাজিরার অনুরোধ শুধু শিক্ষক, কর্মকর্তা ও কর্মচারীর জন্য। অভিভাবক ও শিক্ষার্থীর ফোনে এর কিছুই চালু হবে না বা দেখা যাবে না, আর সার্ভারও তাঁদের ফোনের হাজিরা নেবে না।

## ১. অ্যাডমিন: সেটিংস → হাজিরার রাউটার
- স্কুলে বসে IPS Live অ্যাপে পাতাটি খুললে এখন যে রাউটারে আছেন তার ঠিকানা (BSSID) নিজে থেকে আসবে, "সেভ করুন" চাপলেই হবে। কম্পিউটার থেকে ঠিকানা হাতে লিখেও সেভ করা যাবে।
- একাধিক রাউটার রাখা যাবে। 2.4 ও 5 GHz-এর ঠিকানা সাধারণত আলাদা, দুটিই সেভ করতে হবে।
- একই পাতায়: শুরুর সময় (শিক্ষক ও কর্মচারীর আলাদা), কত মিনিট পর "দেরি" (শুরুতে ১০), কত মিনিট বিচ্ছিন্ন থাকলে চেক-আউট (শুরুতে ১৫), হাজিরার জন্য অনুমোদিত ফোনের তালিকা। শুরুর সময় না দিলে কেউ "দেরি" হবেন না।

## ২. Android: ফোন পকেটে রেখেই
- শিক্ষক/কর্মচারী একবার লগইন করে লোকেশনে "Allow all the time" দেবেন। এরপর স্কুলের রাউটারে যুক্ত হলেই চেক-ইন, অ্যাপ খুলতে হবে না।
- ১৫ মিনিটের বেশি বিচ্ছিন্ন থাকলে চেক-আউট; সময় হবে বিচ্ছিন্ন হওয়ার মুহূর্ত। ফিরে এলে দিন চলতে থাকবে।
- বেশিরভাগ ফোন একসাথে বিচ্ছিন্ন হলে লোডশেডিং ধরা হবে, চেক-আউট নয়।
- ইন্টারনেট না থাকলে ফোন জমা রেখে পরে পাঠাবে। ফোনের ঘড়ি ভুল হলে অ্যাডমিনের যাচাইয়ের তালিকায় যাবে।

### প্রথমবার চালু করা (একবার, এক পাতায়)
১. অ্যাপ বুঝিয়ে বলবে কী দেখা হয় ও কেন, ব্যক্তি "রাজি" চাপবেন। ২. লোকেশন "Allow all the time"। ৩. "অ্যাপ ব্যবহার না করলে অনুমতি সরিয়ে দাও" সেটিংটি বন্ধ করা ও ব্যাটারির বাধা তোলা। শেষে "পরীক্ষা করুন" চাপলে সবুজ টিক দেখাবে: রাউটার চেনা গেছে, নোটিফিকেশন আসছে।

### "লোকেশন চালু করুন" বোতাম
- শিক্ষক, কর্মকর্তা ও কর্মচারীর ড্যাশবোর্ড ও নিজের হাজিরার পাতায় থাকবে, যতক্ষণ অনুমতি অসম্পূর্ণ বা ফোনের লোকেশন বন্ধ। সব ঠিক থাকলে বোতামের জায়গায় "নিজে থেকে হাজিরা চালু আছে"।
- চাপলে Android-এর অনুমতির বার্তা আসবে। আগে "না" বলার কারণে Android আর বার্তা না দেখালে ফোনের সেটিংসে অ্যাপের পাতা খুলবে, কী বাছতে হবে তা আগে দেখিয়ে। ফোনের লোকেশন বন্ধ থাকলে সেটি চালুর পাতা খুলবে।
- শেষ অনুমতিটি ব্যক্তিকেই দিতে হবে; Android কোনো অ্যাপকে নিজে থেকে তা চালু করতে দেয় না। ফিরে এলে পাতা নিজে থেকে নতুন অবস্থা দেখাবে।

### স্বয়ংক্রিয় হাজিরা বন্ধ থাকলে মনে করানো
- অনুমতি না থাকলে বা ফোনের লোকেশন বন্ধ থাকলে স্বয়ংক্রিয় হাজিরা বন্ধ থাকে; অনুমতি দিলে বা লোকেশন চালু করলে নিজে থেকেই আবার চালু হয়।
- বন্ধ থাকা পর্যন্ত ফোনের নোটিফিকেশনের জায়গায় লেখা থাকবে: **"আপনার স্বয়ংক্রিয় হাজিরা বন্ধ। চালু করুন"**। চাপলে "লোকেশন চালু করুন" বোতামের কাজটিই হবে। চালু হলে লেখাটি নিজে থেকে সরে যাবে।
- প্রতি কর্মদিবসে শুরুর সময়ের ৩০ মিনিট আগে (সময় দেওয়া না থাকলে সকাল ৮টায়) পুশ দিয়ে একই লেখা আবার জানানো হবে। দুটি আলাদা বার্তা জমবে না। বন্ধের দিনে, অনুমোদিত ছুটিতে বা সেদিনের হাজিরা হয়ে গেলে পুশ নয়।
- Android 14 ও পরের ফোনে এমন লেখা আঙুল দিয়ে সরানো যায়; সরালে পরের কর্মদিবসে আবার আসবে। অ্যাপের নোটিফিকেশন বন্ধ থাকলে ফোনে দেখা যাবে না, শুধু অ্যাপের ভেতরে ও ঘণ্টায়।
- কেউ ইচ্ছা করে অনুমতি দিতে না চাইলে "আমি হাতে হাজিরা দেব" বেছে মনে করানো থামাতে পারবেন; অ্যাডমিন তালিকায় তা দেখবেন। অনুমতি দেওয়া স্বেচ্ছায়, এ নিয়ম `docs/legal/privacy-and-consent.md`-এ আছে।

## ৩. নিজে বোতাম চেপে
অ্যাপে "হাজিরা দিন" ও "চেক-আউট" বোতাম থাকবে। রাউটার না মিললে হাজিরা বসবে না।

## ৪. iPhone ও ব্রাউজার
ব্রাউজার রাউটারের ঠিকানা পড়তে পারে না, পকেট থেকেও কাজ করে না। তাই:
- স্কুলের রাউটারে যুক্ত অনুমোদিত Android ফোনগুলো সার্ভারকে জানায় রাউটারটি **এই মুহূর্তে** কোন ইন্টারনেট ঠিকানা দিয়ে বের হচ্ছে। ঠিকানা রোজ বদলালেও সমস্যা নেই।
- iPhone ব্যবহারকারী স্কুলের WiFi-তে থেকে সাইট খুলে "হাজিরা দিন" চাপবেন। দুই ঠিকানা মিললে হাজিরা বসবে।
- অন্তত একটি অনুমোদিত Android ফোন তখন স্কুলের WiFi-তে থাকতে হবে (গত ১৫ মিনিটের মধ্যে জানানো)। স্কুলে সবসময় রাখা একটি পুরনো Android ফোন হলেই চলে।
- একই ইন্টারনেট কোম্পানির আশপাশের গ্রাহক একই ঠিকানা পেতে পারেন, তাই এটি Android-এর মতো নিশ্চিত নয়। এজন্য ব্রাউজারের হাজিরায় "ব্রাউজার" চিহ্ন থাকবে, ব্রাউজারটিও অনুমোদিত হতে হবে, এবং অ্যাডমিন সেটিংস থেকে পুরো ব্যবস্থাটি বন্ধ করতে পারবেন।
- iPhone-এর "iCloud Private Relay" বা VPN চালু থাকলে মিলবে না; স্কুলের WiFi-এর জন্য বন্ধ রাখতে হবে।

## ৪ক. শেষ উপায়: হাজিরার অনুরোধ
- রাউটার, বোতাম বা ব্রাউজার কোনোটিতে না হলে শিক্ষক, কর্মকর্তা বা কর্মচারী "হাজিরার অনুরোধ" পাঠাবেন: তারিখ, আসা বা যাওয়া (বা দুটোই), সময়, আর চাইলে কারণ। এতে রাউটার মিলতে হবে না, তাই মানুষ দেখে অনুমোদন করবেন।
- অনুরোধ যাবে যাঁদের শিক্ষক/কর্মচারীর হাজিরা এন্ট্রি ও সম্পাদনার অনুমতি দেওয়া আছে তাঁদের সবার কাছে, পুশ ও ঘণ্টায়। কেউ না থাকলে অ্যাডমিনের কাছে। একজন সিদ্ধান্ত দিলেই বাকিদের তালিকা থেকে সরে যাবে।
- তাঁরা অনুমোদন করবেন (চাইলে সময় ঠিক করে বা "দেরি" দিয়ে) অথবা বাতিল করবেন। ফল অনুরোধকারীর কাছে পুশে যাবে।
- আজ ও আগের ৩ দিনের জন্য অনুরোধ করা যাবে; সিদ্ধান্তের আগে নিজে তুলে নেওয়া যাবে।

## ৪খ. দায়িত্বপ্রাপ্তরা নিজেরা যা পারবেন
- অনুরোধ ছাড়াই যেকোনো দিনের হাজিরা এন্ট্রি, সম্পাদনা, উপস্থিত, দেরি, অনুপস্থিত, আসা-যাওয়ার সময় দেওয়া, এবং ভুল এন্ট্রি বাতিল করা। "ছুটি" আগের মতো শুধু অনুমোদিত ছুটি থাকলে।
- তাঁদের দেওয়া হাজিরা রাউটারের হাজিরার উপরে থাকবে; বাতিল করা দিনে রাউটার আবার নিজে থেকে হাজিরা বসাবে না।
- অ্যাডমিন ঠিক করবেন কাকে এই দায়িত্ব দেবেন, শিক্ষক বা কর্মচারী যে কাউকে, এখনকার অনুমতির পাতা (`/admin/access`) থেকেই; সেখানে শিক্ষক ও কর্মচারীর হাজিরা একটিই পাতা, তাই অনুমতিও একটি।
- **নিজের হাজিরা নিজে নয়:** দায়িত্বপ্রাপ্ত ব্যক্তি নিজের অনুরোধ অনুমোদন বা নিজের হাজিরা সম্পাদনা করতে পারবেন না, অন্য দায়িত্বপ্রাপ্ত বা অ্যাডমিন করবেন।
- কে, কখন, কী থেকে কী বদলেছেন তার রেকর্ড থাকবে।

## ৪গ. সহজ ও নিরাপদ রাখার নিয়ম
- **পরীক্ষামূলক চালু:** সেটিংসে তিন অবস্থা: বন্ধ, পরীক্ষামূলক, চালু। পরীক্ষামূলক অবস্থায় অ্যাডমিন ফল দেখবেন, কিন্তু আসল হাজিরা বা বেতনে কিছু বসবে না, আর হাজিরার বার্তাও যাবে না। কয়েক দিন মিলিয়ে দেখে চালু করবেন।
- **ভুলে বেতন কাটা ঠেকানো:** এখনকার নিয়মে কর্মদিবসে হাজিরা না থাকলে বেতনের হিসাবে অনুপস্থিত ধরা হয়। তাই দায়িত্বপ্রাপ্তরা প্রতিদিন "আজ যাঁদের হাজিরা নেই" তালিকা দেখবেন, আর বেতনের খসড়া তৈরির সময় ফাঁকা দিনগুলো আলাদা করে দেখানো হবে। বেতন অনুমোদিত হয়ে গেলে সেই মাসের হাজিরা আর বদলানো যাবে না।
- **চালুর আগে যাচাই:** সাপ্তাহিক ছুটির দিন, শুরুর সময় ও অন্তত একটি রাউটার ঠিক না থাকলে "চালু" হবে না। (এখন IPS-এর সাপ্তাহিক ছুটি বসানো নেই, তাই শুক্রবারও কর্মদিবস গোনা হয়।)
- **রাউটার মেলানো ফোনেই:** ফোন শুধু "স্কুলের ১ নম্বর রাউটারে যুক্ত" জানায়। বাসা বা অন্য কোনো WiFi-এর ঠিকানা ফোন থেকে বের হয় না।
- **ঘড়ি বদলে লাভ নেই:** ঘটনার পর কত সময় গেছে তা ফোনের ভেতরের সময়-গণক থেকে নেওয়া হয়, দেখানো ঘড়ি থেকে নয়।
- **চুপচাপ বন্ধ হয়ে যাওয়া ধরা:** কোনো ফোন এক কর্মদিবস ধরে সাড়া না দিলে তা অ্যাডমিনের তালিকায় আসবে, আর ব্যক্তিকে অ্যাপ খুলতে বলা হবে।
- **সন্দেহজনক মিল:** দুজনের ফোন বারবার একই মুহূর্তে আসা-যাওয়া করলে তালিকায় চিহ্ন দেখাবে (একজন দুটি ফোন বহন করতে পারেন)। শুধু চিহ্ন, নিজে থেকে কোনো শাস্তি বা বাতিল নয়।
- **তথ্য রাখার মেয়াদ:** রাউটারে যুক্ত হওয়ার কাঁচা তথ্য ১ বছর পর মুছবে; হাজিরার ফল থাকবে।

## ৫. পুশ নোটিফিকেশন
চেক-ইন, চেক-আউট বা অ্যাডমিন হাতে হাজিরা দিলে বা বদলালে ওই ব্যক্তির কাছে পুশ ও সাইটের ঘণ্টায় বার্তা যাবে: "আজ ৯:৫২-এ আপনার চেক-ইন হয়েছে।" শুধু তাঁর নিজের কাছে। iPhone-এ পুশ পেতে সাইটটি Home Screen-এ যোগ করা থাকতে হবে।

## ৬. স্থায়ী লগইন
- IPS Live অ্যাপে শিক্ষক, কর্মচারী, হিসাবরক্ষক, অ্যাডমিন, ছাত্র, অভিভাবক কেউ নিজে থেকে লগআউট হবেন না।
- লগইন শেষ হবে: নিজে লগআউট করলে, পাসওয়ার্ড বদলালে, অ্যাকাউন্ট বন্ধ হলে, অ্যাডমিন ফোন বাতিল করলে, অ্যাপ বা তার ডেটা মুছলে।
- অ্যাডমিন ও হিসাবরক্ষকের অ্যাপ খুলতে ফোনের ফিঙ্গারপ্রিন্ট বা PIN লাগবে।
- iPhone-এ অনুমোদিত ব্রাউজারে শিক্ষক ও কর্মচারীর লগইনও থাকবে। অন্য সব ব্রাউজারে, এবং ব্রাউজারে অ্যাডমিন, হিসাবরক্ষক ও সুপার অ্যাডমিনের জন্য, আগের সময়সীমা।

## ৭. যা আগের মতো
- হাতে হাজিরা থাকবে এবং সবসময় প্রাধান্য পাবে। অনুমোদিত ছুটি ও বন্ধের দিনে নিজে থেকে কিছু বসবে না।
- একজনের একটি ফোন: প্রথমটি নিজে থেকে অনুমোদিত, বদলালে অ্যাডমিন অনুমোদন করবেন। এক ফোনে দুজনের হাজিরা নয়।
- GPS অবস্থান পড়া বা রাখা হবে না। ছাত্র ও অভিভাবকের কাছে লোকেশন অনুমতি চাওয়া হবে না।

## ৮. জানা সীমাবদ্ধতা
- **Google-এর অনুমোদন:** অ্যাপ বন্ধ থাকলেও রাউটার চেনার অনুমতি Google আলাদা করে যাচাই করে এবং না-ও দিতে পারে। না দিলে একই অ্যাপে অ্যাপ খুললে হাজিরা বসবে, সঙ্গে বোতাম ও অনুরোধ থাকবে; আপত্তির কারণ ঠিক করে আবার আবেদন করা হবে। আলাদা অ্যাপ হবে না।
- ফোনের WiFi ও লোকেশন চালু থাকতে হবে। কিছু ফোনে (Xiaomi, Oppo, Vivo, Realme) ব্যাটারি সেটিংসে "No restriction" দিতে হতে পারে। এন্ট্রি কয়েক মিনিট দেরিতে আসতে পারে।
- WiFi প্রমাণ করে ফোনটি স্কুলে, মানুষটি নয়। দক্ষ কেউ রাউটারের ঠিকানা নকল করতে পারেন।

## ৯. প্রাইভেসি পাতার নতুন লেখা (হুবহু)
**বদলাবে (অংশ ২):**
> অ্যাপ আপনার অবস্থান, কন্টাক্ট, ক্যামেরা বা মাইক্রোফোনের তথ্য নেয় না।

**নতুন:**
> অ্যাপ আপনার কন্টাক্ট, ক্যামেরা বা মাইক্রোফোনের তথ্য নেয় না। লোকেশন অনুমতি শুধু শিক্ষক ও কর্মচারীর হাজিরার জন্য, নিচে লেখা আছে।

**অংশ ২-এ যোগ হবে:**
> **শিক্ষক ও কর্মচারীর হাজিরা:** শিক্ষক বা কর্মচারী অনুমতি দিলে অ্যাপ দেখে ফোনটি স্কুলের WiFi রাউটারে যুক্ত কি না, অ্যাপ বন্ধ থাকলেও। Android-এ রাউটারের ঠিকানা পড়তে লোকেশন অনুমতি লাগে। স্কুলের রাউটারে যুক্ত হওয়া ও বিচ্ছিন্ন হওয়ার সময় হাজিরার জন্য আমাদের সার্ভারে রাখা হয়। GPS অবস্থান পড়া বা রাখা হয় না, অন্য কোনো WiFi-এর তথ্য ফোন থেকে পাঠানো হয় না, এবং এই তথ্য বিজ্ঞাপনে ব্যবহার হয় না। অনুমতি যেকোনো সময় ফোনের সেটিংস থেকে বন্ধ করা যায়; তখন হাজিরা হাতে নেওয়া হয়। শিক্ষার্থী ও অভিভাবকের কাছে এই অনুমতি চাওয়া হয় না।

**English, replaces "It does not access your location, contacts, camera or microphone.":**
> It does not access your contacts, camera or microphone. The location permission is used only for teacher and staff attendance, as described below.

**English, added to section 2:**
> **Teacher and staff attendance:** if a teacher or staff member allows it, the app checks whether the phone is connected to the school's Wi-Fi router, even when the app is closed. Android requires the location permission to read a router's address. The times of joining and leaving the school's router are kept on our server for attendance. GPS location is never read or kept, nothing about any other Wi-Fi leaves the phone, and this data is not used for advertising. The permission can be turned off at any time in the phone's settings; attendance is then taken by hand. Students and guardians are never asked for this permission.

## ১০. কাজের ক্রম
| কাজ | কী | কে |
|---|---|---|
| WIFI.1 | সার্ভার: রাউটার, ফোন, চেক-ইন/আউট, পুশ | গিটহাব সেশন |
| WIFI.6 | হাজিরার অনুরোধ, দায়িত্বপ্রাপ্তদের এন্ট্রি/বাতিল/দেরি (অংশ ৪ক, ৪খ) | গিটহাব সেশন |
| WIFI.2 | পাতা: রাউটার সেটিংস, ফোনের তালিকা, যাচাইয়ের তালিকা, নিজের হাজিরা ও বোতাম | গিটহাব সেশন |
| WIFI.3 | iPhone/ব্রাউজারের হাজিরা | গিটহাব সেশন |
| WIFI.4 | স্থায়ী লগইন ও ফোন বাতিল | গিটহাব সেশন |
| WIFI.5 | প্রাইভেসি পাতা (অংশ ৯) | গিটহাব সেশন |
| অ্যাপ 1.2.0 | পকেটের হাজিরা, বোতাম, ফিঙ্গারপ্রিন্ট/PIN, Google-এর ফর্ম ও ভিডিও | অ্যাপের সেশন |

## সিদ্ধান্তের সারি (স্ক্রিপ্ট এটি বসায়)

| D383 | Teacher and staff attendance by the institution's Wi-Fi router in the IPS Live app, a way for iPhones, and a lasting login in the app (WIFI.1-WIFI.6) (owner, 2026-12-27; brings D268 (9) to the web login and the IPS Live app; amends D26 and D51 for registered phones, D378 (1) for the privacy text; extends D365, D249) | Owner approved (2026-12-27). Owner (chat): there is no own internet address, so the router's address decides; attendance is entered while the phone is in the pocket, which matters most; a push follows every entry; the admin saves the router in the settings; a person's own button also needs the router to match; iPhone users get a way in the browser; the app never signs out by itself; the app of an admin and an accountant opens with fingerprint or PIN; as the last way a request goes to those who may enter and edit this attendance, who can also enter, cancel or mark late by themselves. The rules of `docs/modules/mobile-app.md` section 9 hold unless changed here. (1) WIFI.1, server: tables `presence_networks`, `presence_events`, `presence_gaps` as in `schema.sql`, with `presence_events.source` extended by `button` and `browser`; new columns on `mobile_devices` for the approval as attendance phone and the hash of an attendance key; on `presence_networks` for the last public address and its time. Append-only migrations and `schema.sql`. Routes for the web session: register the attendance phone, routers, approvals, own day. One route for the phone's background work takes only the attendance key, which can do nothing but send in / out events of that phone and is void when the phone is revoked, the password changes or the account is deactivated. The router's address (BSSID) is compared on the phone, against keyed hashes of the saved addresses made for that phone; it sends only the number of the matching router, so the address of any other Wi-Fi never leaves the phone and is never stored or logged. Only the admin's router page sends an address, to save it. The result goes to `teacher_attendances` / `staff_attendances` in the way of `DevicePunchProcessor`: a row marked by hand is never changed, an approved leave or a holiday is left alone. First in = check in, last out = check out; out after 15 minutes away (setting), at the moment of leaving; most phones leaving together = network down. The time of an event is the server's time minus the time passed since it on the phone's own monotonic counter; when the phone was restarted in between, its clock is used and a wrong one goes to the admin's review list. (2) Settings per institution: start time for teachers and for staff (falls back to `devices.staff_start`; none = nobody is late), late after 10 minutes, away minutes 15, browser attendance on or off. (3) One attendance phone per person: the first is approved by itself, another one by the admin; one phone never serves two people. (4) WIFI.2, screens: the admin's router page (in the app the present router is filled in, elsewhere the address is typed), phones and review list; own attendance with the buttons check in and check out, which need the router to match; and, in the app, a button "turn on location" on the dashboard and the own attendance page of a teacher, officer or staff member while the permission is missing or not complete or the phone's location is off: it opens Android's question, or the phone's settings when Android no longer asks. While automatic attendance is off for one of these reasons the app keeps one notice in the phone's notification area ("your automatic attendance is off, turn it on"; a tap does what the button does) and takes it away when attendance works again; the phone tells the server its state with the attendance key (a column on `mobile_devices`, WIFI.1), and on each working day, 30 minutes before the start time or at 8:00, the server sends a push that renews this same notice, never a second one, and not on a holiday, an approved leave or when the day already has an entry. A person who chooses "I give attendance by hand" is not reminded; the admin sees who is off and who chose this. (5) WIFI.3, browser: only by button, never by itself. It is accepted when the request comes from the same public address (IPv6: the same /64) that an approved Android phone on a saved router showed in the last 15 minutes, and the browser is that person's approved one; the entry is marked `browser`. The public address is kept only as the latest one per router. (6) Push and bell, new events for the person only: check in, check out, and an entry made or changed by hand; time only, no late mark or reason; the rules of D365 and D372 hold. (7) WIFI.4, login: a registered, not revoked IPS Live phone has no idle or absolute limit for admin, accountant, staff, teacher, student and parent; the same for the approved browser of a teacher or staff member. The phone is recognised by a secret kept on it, never by the user agent. It ends on logout, password change, deactivation, revocation or force logout. All other browsers, admins and accountants in a browser, and the Super Admin keep today's limits. The app asks an admin and an accountant for the phone's fingerprint or PIN when it opens. (8) WIFI.5: the privacy page gets exactly the text in section 9 of `owner/decision-D383-router-attendance-draft.md`, Bangla and English, with the day of publishing as its date, before app version 1.2.0 is released. (9) No GPS position is read or stored; students and guardians are never asked for the location permission. Presence data is as sensitive as payroll (D33). (10) There is one app, IPS Live, for the panels of every role; no separate app for staff. Attendance by the router, its button, the request and the location permission exist only for teachers, officers and staff (users with a teacher or staff member record); the pages do not start them for a student or guardian and the server refuses an attendance phone or event from any other user. If Google Play refuses the background permission, entry works in the same app when it is opened, by the button and by request, and the application to Google is corrected and sent again. (11) WIFI.6, requests: new table `staff_attendance_requests` (institution, the person's user, teacher or staff member, date, asked check in and check out, optional reason, status pending / approved / rejected / cancelled, decided by, decided at, decision note); append-only migration and `schema.sql`. A teacher or staff member asks for today or one of the 3 days before, one pending request per day, and may withdraw it while pending; the router does not have to match. Push and bell go to everyone who may enter this attendance, or to the admins when there is nobody else; the first decision closes it for all. Approving may correct the times or the status (present, late); the person gets the result, and a reason is never in the push text. (12) WIFI.6, those who may enter: the admin gives the right through the existing access pages, to a teacher or a staff member: edit on the existing page `t-att` of `/admin/access`, which covers teachers' and staff's attendance together, or the existing department keys. They enter and edit present, late, absent and the times without a request, and cancel a wrong entry; `leave` still needs an approved leave. A cancelled entry leaves the day without attendance, its old values stay in the audit log, and the router, button or device does not fill that day again. Nobody but an admin decides on their own request or edits their own attendance. Every step is in the audit log with old and new values. (13) Safeguards. Router attendance has three states per institution: off, trial, on. In trial the results are shown to the admin only: nothing is written to the attendance tables and no attendance push goes out. It can be set to on only when the weekly holidays, the start time and at least one router are set. A working day without an entry counts as absent in the pay (`AttendanceSummary`), so those who may enter see each day's people without an entry, and a payroll draft names the days without any entry apart from the days marked absent; the calculation itself does not change. A month with an approved or paid payroll run of that person takes no request, entry, edit, cancellation or late event; it goes to the review list. Before the location question the app shows a clear notice and the person agrees (`consent.presence.acknowledged` in the audit log). A phone silent for a whole working day is shown to the admin and its owner is asked to open the app. Two phones that keep joining and leaving at the same moment are marked for review, without any automatic result. Raw `presence_events` are deleted after 1 year; the attendance rows stay. No new package on the server or the website. Order: WIFI.1, WIFI.6, WIFI.2, WIFI.3, WIFI.4, WIFI.5 (the request works without the new app, so it comes early). |
