# D378: ব্রাউজারে পুশ, আর অ্যাপে ক্র্যাশ রিপোর্ট (Crashlytics)

মালিকের নির্দেশ, ২০২৬-১২-২৬: Firebase-এর তিনটি ফ্রি সুবিধা নেওয়া হবে। অ্যাপের পুশ D365-এ অনুমোদিত। এই সিদ্ধান্ত বাকি দুটির জন্য, সঙ্গে প্রাইভেসি পাতার নতুন লেখা।
`owner/decision-D378.ps1` চালালে সিদ্ধান্ত ও নিচের লেখা অনুমোদিত হয়।

## কাজ (ক্রমে)
| কাজ | কী হবে | কে করবে |
|---|---|---|
| PRIV.1 | প্রাইভেসি পাতায় নিচের লেখা বসবে। অ্যাপ 1.1.0 ছাড়ার আগে এটি লাইভ থাকতে হবে | গিটহাব সেশন |
| WPUSH.1 | সার্ভার: ব্রাউজারের টোকেন রাখা ও পাঠানো | গিটহাব সেশন |
| WPUSH.2 | প্রতিষ্ঠানের সাইটে "এই ব্রাউজারে নোটিফিকেশন চালু করুন" বোতাম; iPhone-এ Home Screen-এ যোগ করার নিয়ম | গিটহাব সেশন |
| WPUSH.3 | snlms.com-এ লেখক, মডারেটর ও সুপার অ্যাডমিনের ব্রাউজার পুশ | গিটহাব সেশন |
| Crashlytics | অ্যাপ 1.1.0-এর ভেতরে | অ্যাপের সেশন |

## প্রাইভেসি পাতার নতুন লেখা (`frontend/public/ips-live/privacy/index.html`)
শুধু এই লাইনগুলো বদলাবে, বাকি পাতা হুবহু থাকবে। PRIV.1 প্রকাশের দিনের তারিখ "কার্যকর" ঘরে বসাবে।

**অংশ ২, "কোনো বিজ্ঞাপন নেই" লাইনের বদলে:**
```html
  <li>অ্যাপে <strong>কোনো বিজ্ঞাপন নেই, কোনো অ্যানালিটিক্স বা বিজ্ঞাপনের ট্র্যাকিং টুল নেই</strong>। অ্যাপ আপনার অবস্থান, কন্টাক্ট, ক্যামেরা বা মাইক্রোফোনের তথ্য নেয় না।</li>
  <li><strong>নোটিফিকেশন:</strong> ফোনে নোটিফিকেশন পাঠাতে অ্যাপ Google-এর Firebase Cloud Messaging ব্যবহার করে। এজন্য অ্যাপের একটি নোটিফিকেশন-টোকেন, অ্যাপের জন্য বানানো একটি এলোমেলো আইডি ও অ্যাপের ভার্সন আমাদের সার্ভারে রাখা হয়। বার্তায় টাকার অঙ্ক, নম্বর, স্বাস্থ্য বা কোনো কারণ লেখা থাকে না। আপনি ফোনের সেটিংস বা পোর্টাল থেকে যেকোনো সময় এটি বন্ধ করতে পারেন। লগআউট করলে টোকেন মুছে যায়।</li>
  <li><strong>ক্র্যাশ রিপোর্ট:</strong> অ্যাপ হঠাৎ বন্ধ হয়ে গেলে সমস্যা ঠিক করার জন্য Google-এর Firebase Crashlytics-এ একটি রিপোর্ট যায়। এতে থাকে ফোনের মডেল, Android ও অ্যাপের ভার্সন, ভুলের কারিগরি বিবরণ এবং একটি এলোমেলো ইনস্টলেশন আইডি। আপনার নাম, ফোন নম্বর, অ্যাকাউন্ট বা পোর্টালের কোনো তথ্য এতে থাকে না। রিপোর্ট ৯০ দিন রাখা হয়।</li>
```
```html
  <li>The app contains <strong>no ads and no analytics or advertising tracking tools</strong>. It does not access your location, contacts, camera or microphone.</li>
  <li><strong>Notifications:</strong> the app uses Google's Firebase Cloud Messaging to send notifications to your phone. For this, a notification token, a random ID made for the app, and the app version are kept on our server. The messages never contain amounts, marks, health information or reasons. You can turn them off at any time in the phone's settings or in the portal. Signing out deletes the token.</li>
  <li><strong>Crash reports:</strong> if the app closes unexpectedly, a report is sent to Google's Firebase Crashlytics so that we can fix the problem. It holds the phone model, the Android and app versions, technical details of the error and a random installation ID. It does not hold your name, phone number, account or any portal data. Reports are kept for 90 days.</li>
```

**অংশ ৫, "সেবাদাতা" লাইনের বদলে:**
```html
  <li>সেবাদাতা: SMS পাঠানো, নোটিফিকেশন ও ক্র্যাশ রিপোর্ট (Google Firebase), অনলাইন পেমেন্ট ও সার্ভার-হোস্টিং সেবাদাতা, শুধু সেবা দিতে যতটুকু দরকার।</li>
```
```html
  <li>Service providers for SMS, notifications and crash reports (Google Firebase), online payments and server hosting, only as needed to provide the service.</li>
```

## সিদ্ধান্তের সারি

| D378 | Browser push, crash reports in the IPS Live app, and the privacy text for both (owner, 2026-12-26; amends D365 (9), (11) and its "Browser web push and iOS are not part of this decision", and D282 (1)) | Owner approved (2026-12-26). (1) PRIV.1: the privacy page gets exactly the text in `owner/decision-D378-browser-push-crashlytics-draft.md`, Bangla and English, with the day of publishing as its effective date; nothing else on the page changes. It is live before the app version with push is released. (2) WPUSH.1, server: `mobile_devices.platform` gains the value `web` (append-only migration and `schema.sql`); `PUT` / `DELETE /push-device` accept it, with a random `device_uuid` made by the browser and kept in that browser. Every rule of D365 (2), (3), (5), (7) and D372 holds for a browser as for a phone. `FcmClient` sends the same fixed short texts and the same `data` (`notification_id`, `type`) through FCM HTTP v1, with a `webpush` part for a browser: a tag, and the link `/notifications/open/{id}` on the person's own institution host. (3) WPUSH.2, an institution's site: push starts only when the person presses "turn on in this browser" and the browser agrees; it is never asked on page load, and the button says to use it on one's own device only. The npm package `firebase` is added, only its app and messaging parts, loaded only when needed. Analytics and every other Firebase product stay out. The public web config and VAPID public key come from the server's `.env` through the API; empty means the button is not shown. One service worker file handles push and the tap only: it has no fetch handler and caches nothing. Nothing of this runs inside the IPS Live app, which has its own push. (4) iPhone and iPad: a web manifest per institution (its own name and logo, `display: standalone`) and a short help text on adding the site to the Home Screen, since Safari allows web push only there. There is no iOS app in this decision. (5) WPUSH.3, the central host: the same button for question-bank writers, moderators and the super admin, for the messages BELL.3 already writes. Platform users have no institution, so their browsers are kept in a new table `platform_push_devices` (user, device_uuid, app_version, push_token, last seen, revoked), never in a tenant's rows; the opened link stays on the central host. (6) Push tokens are never returned or logged (D38); the service-account key stays on the server only. (7) The IPS Live app (own repository) also uses Firebase Crashlytics: without Analytics, off in debug builds, with no user id, name, phone, page address or portal data added to a report. (8) The Play Data safety form is updated for the notification token and crash data before that version is released. (9) No other Firebase product is used. Tasks in order: PRIV.1, WPUSH.1, WPUSH.2, WPUSH.3. Commits carry their `Task:` and `Change-Request: D378`. |
