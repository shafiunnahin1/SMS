# গিটহাব সেশনের কাজ: D378 (প্রাইভেসি লেখা, ব্রাউজার পুশ)

সিদ্ধান্ত: `docs/LOCKED-DECISIONS.md` D378, লেখা: `owner/decision-D378-browser-push-crashlytics-draft.md`। ক্রম: PRIV.1, WPUSH.1, WPUSH.2, WPUSH.3; প্রতিটি আলাদা PR।

**PRIV.1 আগে ও দ্রুত:** অ্যাপ 1.1.0 এটির জন্য অপেক্ষা করবে।

## যা সহজে বাদ পড়ে
1. `PushDeviceRequest` শুধু `android,ios` নেয়; `mobile_devices.platform` ENUM-ও তাই। `/mobile` API-তে `web` ঢুকবে না।
2. `FcmClient::send` এখন সবাইকে `android` অংশ পাঠায়। ব্রাউজারের জন্য `webpush.notification.tag`, `webpush.fcm_options.link` (পূর্ণ https ঠিকানা, ব্যক্তির নিজের প্রতিষ্ঠানের host; নিজস্ব ডোমেইন থাকলে সেটি)।
3. "ফোনে পৌঁছেছে, তাই SMS নয়" হিসাবে শুধু ব্রাউজারে পৌঁছানোকে পৌঁছানো ধরবেন না: স্কুলের কম্পিউটার বন্ধ থাকতে পারে।
4. `appPush.js`-এর `forgetAppPhone` ও `PushChoice` ব্রাউজারের জন্যও চলবে, কিন্তু `window.IPSLivePush` থাকলে বা user agent-এ `IPSLiveAndroid` থাকলে ব্রাউজারের অংশ বন্ধ।
5. লগআউটে সার্ভারের টোকেনের সঙ্গে ব্রাউজারের টোকেনও মুছুন (`deleteToken`)। একই ব্রাউজারে অন্য কেউ লগইন করলে আগের জনের বার্তা যেন না আসে।
6. `Notification.requestPermission()` শুধু বোতাম চাপলে। "denied" হলে ব্রাউজারের সেটিংস থেকে চালু করার নিয়ম দেখান।
7. service worker-এ `fetch` handler নয়, cache নয়। থাকলে নতুন ভার্সন আটকে যেতে পারে। চাপলে খোলা ট্যাব থাকলে সেটিই ব্যবহার করুন। `notification_id` UUID কি না দেখে তবেই ঠিকানা বানান।
8. nginx `.js` ফাইল এক বছর রাখতে বলে। নতুন worker ফাইল যেন সঙ্গে সঙ্গে পাওয়া যায়, লাইভে মিলিয়ে দেখুন।
9. manifest প্রতিষ্ঠানভেদে আলাদা: নাম ও লোগো সেটিংস থেকে, `start_url` ও `scope` = `/`। nginx না বদলে `/api/v1/...` থেকে দেওয়া যায়।
10. iPhone-এ Home Screen থেকে না খুললে `PushManager` থাকে না। তখন বোতামের বদলে "Share → Add to Home Screen" নিয়ম দেখান।
11. `.env`-এ নতুন ঘর (web config, VAPID public key) খালি থাকলে কিছু দেখাবে না, ভুলও হবে না। `.env.example`-এ শুধু খালি ঘর।
12. ৯০ দিন না খুললে টোকেন মোছা, UNREGISTERED উত্তর, পাসওয়ার্ড বদল ও নিষ্ক্রিয় করা `platform_push_devices`-এও চলবে।
13. প্যাকেজ শুধু `firebase` (`firebase/app`, `firebase/messaging`), lazy load; মূল bundle বাড়বে না।

## পরীক্ষা
ব্রাউজারের নিবন্ধন, অন্য ব্যক্তির কাছে টোকেন যাওয়া, অন্য প্রতিষ্ঠান থেকে আলাদা থাকা, লগআউট, config খালি, অ্যাপের ভেতরে বন্ধ, কেন্দ্রীয় ব্যবহারকারী। FCM সব পরীক্ষায় নকল।
