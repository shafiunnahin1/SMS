# Notification System

## 3 Channel Types
1. SMS (SSL Wireless) — ইন্টারনেট ছাড়াও কাজ করে
2. Push (Firebase Cloud Messaging **HTTP v1**; token in `mobile_devices`) — Mobile app (RM, D268 (7); see "Firebase FCM Push Notification" below)
3. In-App (DB + Polling) — Web ও App

## Trigger Matrix
| Event | SMS | Push | In-App |
|------|-----|------|--------|
| ছাত্র অনুপস্থিত | ✅ | ✅ | ✅ |
| ফি পরিশোধ | ✅ | ✅ | ✅ |
| বকেয়া রিমাইন্ডার | ✅ | ✅ | ✅ |
| রেজাল্ট পাবলিশ | ✅ | ✅ | ✅ |
| নতুন নোটিশ | ❌ | ✅ | ✅ |
| ভর্তি নিশ্চিতকরণ | ✅ | ✅ | ✅ |
| হোমওয়ার্ক, ছুটির দিন, নতুন রোল, শিক্ষক-কর্মচারীর ছুটি, বদলি ক্লাস | D208 | ✅ | ✅ |

### ঘণ্টার বার্তা (D365, BELL.1)
- In-app সারি SMS বা push চালু-বন্ধের উপর নির্ভর করে না। OTP ও পাসওয়ার্ড রিসেট কখনো ঘণ্টায় নয়।
- `App\Services\Notifications\Bell` সারি লেখে: শুধু একই প্রতিষ্ঠানের সক্রিয় অ্যাকাউন্ট, যাঁর যে ভাষা; মডিউল বন্ধ থাকলে কেউ পান না; একই বার্তা দুবার হয় না।
- কে পান: অনুপস্থিতি, ফি পরিশোধ ও বকেয়া → অভিভাবক; ফলাফল (পরীক্ষা ও ফলাফলপত্র) → ছাত্র ও অভিভাবক, বকেয়ায় আটকানো ছাত্র বাদে, নম্বর ছাড়া; নোটিশ → যাঁদের জন্য লেখা; ছুটির দিন → সবাই; ছুটির আবেদন → মঞ্জুরের অনুমতি যাঁদের আছে, সিদ্ধান্ত → আবেদনকারী, কারণ ছাড়া।
- নোটিশের লক্ষ্যে `staff` (কর্মকর্তা ও কর্মচারী) আছে; এটি সবসময় পুরো প্রতিষ্ঠানের। ভবিষ্যৎ `published_at`-এর নোটিশ সময় হলে একবার জানানো হয় (`notices:announce`, প্রতি মিনিটে)।
- সব ঘটনার তালিকা: `App\Support\NoticeCatalog` (কে পান, বা কেন কেউ পান না)। নতুন audit-ঘটনা এতে না লিখলে পরীক্ষা ব্যর্থ হয়।

### সব বার্তার পাতা ও বার্তা খোলা (D365, BELL.2)
- ঘণ্টায় শেষ ৮টি বার্তা ও "সব দেখুন"; `/notifications` পাতায় পুরোনোগুলোও (প্রতিবার ২০টি)। প্রতিষ্ঠানের ছয় ভূমিকার সবার জন্য, শুধু নিজের বার্তা।
- বার্তার ঠিকানা `/notifications/open/{notification_id}`: পড়া হয়েছে বলে ধরে (`PATCH /notifications/{id}/read`, উত্তরে সারিটি থাকে) ও সংশ্লিষ্ট পাতায় যায়। মোবাইল অ্যাপও push থেকে এই ঠিকানা খুলবে।
- কোন ধরনে কোন পাতা: `frontend/src/features/notifications/target.js`। পাতা খোঁজা হয় ওই ব্যক্তির নিজের মেনুতে, তাই বন্ধ মডিউল বা অনুমতি না থাকা পাতা খোলে না। নতুন বার্তা-ধরন যোগ হলে এখানেও লিখতে হয়; না হলে পরীক্ষা ব্যর্থ হয়।
- লগইন না থাকলে আগে লগইন, তারপর ওই বার্তা। অন্যের বা মুছে যাওয়া বার্তা, অজানা ধরন, বা যার পাতা নেই: `/notifications`।

## SMS Templates
```php
'absent'   => ':name আজ অনুপস্থিত। -:institution',
'fee_paid' => ':name এর :amount টাকা পরিশোধিত। রসিদ: :no',
'result'   => ':name এর :exam ফলাফল প্রকাশিত। GPA: :gpa',
'admit'    => 'ভর্তি সম্পন্ন। ID: :id পাসওয়ার্ড: :pass',
```

## Queue (Background SMS)
```php
// Dispatch bulk SMS to Queue
SendSmsJob::dispatch($phone, $message, app('currentInstitution')->id);
// php artisan queue:work (Supervisor) - the job binds its own tenant (TenantAwareJob)
```

## In-App Notification
```php
$parent->notify(new AbsentAlert($student));
// GET /api/notifications — React polls every 30 seconds
```

## SSL Wireless Integration & Sender ID (Revision 6.2)

### Rule (OD-2, চূড়ান্ত)
- যে প্রতিষ্ঠান নিজের **Sender/Masking ID** সেট করে এবং সেটি `approved` হয়, তার SMS ওই ID থেকে যায়।
- না করলে, বা `pending`/`rejected` থাকলে, SMS প্ল্যাটফর্মের default ID (`SMS_DEFAULT_SENDER`) থেকে যায় এবং message-এর শেষে `-{প্রতিষ্ঠানের সংক্ষিপ্ত নাম}` যোগ হয় (নিজস্ব ID-তে এটি যোগ হয় না — sender নামেই প্রতিষ্ঠান চেনা যায়)।
- Masking ID প্ল্যাটফর্মের SMS gateway account-এর অধীনে নিবন্ধিত হতে হয় (gateway/অপারেটরের নিয়মে, কয়েক দিন লাগতে পারে)। তাই `approved` করেন Super Admin, নিবন্ধন নিশ্চিত হওয়ার পর। কোনো স্বয়ংক্রিয় যাচাই ধরে নেওয়া হয়নি।

### Status Flow (`institutions.sms_sender_status`)
```
none ──(Admin submits an ID)──▶ pending ──(Super Admin registers it with the gateway, then approves)──▶ approved
                                   └──────────(Super Admin rejects + reason in sms_sender_note)──────▶ rejected
approved/rejected ──(Admin changes the ID)──▶ pending      (the old approved ID is NOT used while the new one is pending)
Admin clears the ID ──▶ none
```
- Validation: `^[A-Za-z0-9]{3,11}$` (max দৈর্ঘ্য `SMS_SENDER_MAX_LEN`, default 11) — gateway ভিন্ন সীমা দিলে `.env`-এ বদলান। শূন্যস্থান/চিহ্ন নয়। Reserved: প্ল্যাটফর্মের default ID ও `reserved_slugs` তালিকার নাম নেওয়া যাবে না। একই ID দুটি প্রতিষ্ঠানে `approved` থাকতে পারবে না (Super Admin approve-এর সময় চেক)।
- একটি প্রতিষ্ঠানের জন্য একটিই ID।

### API
```
GET  /admin/settings/sms-sender                         → { sender_id, status, note, default_sender, effective_sender }
PUT  /admin/settings/sms-sender         { sender_id }   → status = pending; Super Admin-কে in-app notification
DELETE /admin/settings/sms-sender                       → none
GET  /super/sms-senders?status=pending                  → approval queue
POST /super/institutions/{id}/sms-sender/approve
POST /super/institutions/{id}/sms-sender/reject  { reason }
```
Institution Admin UI: `/admin/settings/sms` — ID ইনপুট, status badge, "এখন কোন ID থেকে SMS যাচ্ছে" (effective sender), pending হলে "অনুমোদনের অপেক্ষায়; ততদিন {default} থেকে যাবে"। Plan gating নেই (সব plan)।

### Services/SmsService.php — Full Code
```php
<?php
namespace App\Services;

use App\Models\{Institution, SmsLog};
use Illuminate\Support\Facades\Http;

class SmsService
{
    /** ['sid' => string, 'own' => bool] */
    public function senderFor(Institution $i): array
    {
        if ($i->sms_sender_status === 'approved' && $i->sms_sender_id) {
            return ['sid' => $i->sms_sender_id, 'own' => true];
        }
        return ['sid' => config('services.ssl_wireless.sid'), 'own' => false];
    }

    /** Adds the institution suffix only when the platform sender is used */
    public function compose(string $message, array $sender, Institution $i): string
    {
        return $sender['own'] ? $message : $message . ' -' . ($i->settings['sms_short_name'] ?? \Str::limit($i->name, 30, ''));
    }

    public function send(string $phone, string $message, ?int $sentBy = null): bool
    {
        $i      = app('currentInstitution');
        $sender = $this->senderFor($i);
        $text   = $this->compose($message, $sender, $i);

        $ok = $this->post($phone, $text, $sender['sid']);
        $fallback = false; $error = null;

        // The institution's own ID failed (not registered yet / blocked): retry ONCE with the platform sender so the message is not lost.
        // Never flips the stored status automatically — a transient failure must not "reject" an approved ID.
        if (!$ok && $sender['own']) {
            $default  = ['sid' => config('services.ssl_wireless.sid'), 'own' => false];
            $ok       = $this->post($phone, $this->compose($message, $default, $i), $default['sid']);
            $fallback = true;
            $sender   = $default;
        }
        if (!$ok) $error = 'gateway_error';

        SmsLog::create([
            'to_phone' => $phone, 'message' => $text, 'status' => $ok ? 'sent' : 'failed',
            'sender_id' => $sender['sid'], 'fallback_used' => $fallback, 'error' => $error, 'sent_by' => $sentBy,
        ]);
        $this->chargeOne($i);        // quota / prepaid credit — docs/modules/coaching-private-batch.md "SMS Credits"
        return $ok;
    }

    private function post(string $phone, string $text, string $sid): bool
    {
        $r = Http::timeout(15)->post('https://sms.sslwireless.com/api/v3/send-sms', [
            'api_token' => config('services.ssl_wireless.token'),
            'sid'       => $sid,                          // the sender / masking ID
            'msisdn'    => $phone,
            'sms'       => $text,
            'csmsid'    => uniqid(),
        ]);
        return $r->ok();                                  // confirm the exact success field against the gateway's current API docs
    }

    public function sendAbsentAlert(Student $student): void
    {
        $this->send($student->guardian_phone,
            "প্রিয় অভিভাবক, আপনার সন্তান {$student->user->name} আজ " . now()->format('d/m/Y') . " অনুপস্থিত।");
    }

    public function sendBulk(array $phones, string $message): void
    {
        foreach ($phones as $phone) SendSmsJob::dispatch($phone, $message, app('currentInstitution')->id);
    }
}
```
- **Revision 9 — ভাষা ও খরচ (`docs/I18N.md` §৭):** বাংলা ও আরবি SMS Unicode (একক ৭০ অক্ষর, জোড়ায় ৬৭ প্রতি অংশ; GSM-7 ১৬০/১৫৩)। `SmsService` বার্তা গঠনের পর `SmsSegments::count()` দিয়ে অংশ গোনে এবং **অংশ অনুযায়ী** quota/credit কাটে (`sms_logs.segments`, `encoding`); আগের "প্রতি SMS ১" ভুল। প্রাপকের ভাষায় template (`lang/*/sms.php`)। **প্ল্যাটফর্ম-sender-এর নাম-suffix মাপা ফলে বাংলা/আরবিতে এক-লাইনের হাজিরা SMS ১ থেকে ২ অংশ করে দেয়** (ইংরেজি ১-ই) — তাই নিজস্ব approved sender ID (suffix নেই) এই ভাষাগুলোতে সরাসরি সাশ্রয়। Gateway-র unicode ফ্ল্যাগ আমি যাচাই করিনি: `TODO(OD-sms-unicode)`।
- **Message-এ আর `-{institution}` হাতে লেখা যাবে না** — সব SMS template থেকে নামের suffix সরিয়ে `compose()`-এ এক জায়গায় রাখা হয়েছে। (পুরনো উদাহরণে `-{$institution}` দেখলে বাদ দিন।)
- `SendSmsJob` constructor-এ `institutionId` নেয় এবং `handle()`-এর শুরুতেই `currentInstitution` bind করে (queue-তে request নেই)।
- Student-এর নাম `students` নয়, `users.name` থেকে (`$student->user->name`)।
- **Monitoring:** Super Admin Dashboard-এ "Sender ID সমস্যা" কার্ড — গত ২৪ ঘণ্টায় যেসব প্রতিষ্ঠানের `fallback_used` অনুপাত ২০% এর বেশি; Super Admin দেখে ID ঠিক আছে কি না যাচাই করে ম্যানুয়ালি `rejected` করতে পারে।
- Quota/credit গণনা আগের মতোই (প্রতি SMS ১টি), sender যা-ই হোক।

## Firebase FCM Push Notification — Revision RM-1 (D268 (7))

> **বদল:** আগের `PushNotificationService` নমুনা পুরনো `https://fcm.googleapis.com/fcm/send` ও `server_key` ব্যবহার করত — Google এটি বন্ধ করেছে, **ব্যবহার নিষিদ্ধ** (D268 (7))। নতুন নিয়ম নিচে: **FCM HTTP v1 API**। অ্যাপের কাঠামো ও ফোন-নিবন্ধন: `docs/modules/mobile-app.md` §৩, §১০, §১৩।

### P.1 push-token কোথায় থাকে
- push-token থাকে **`mobile_devices`**-এ (প্রতি লগইন-করা ফোনে একটি সারি; এক ব্যবহারকারীর একাধিক ফোন)। লগইনের পর ও token বদলালে অ্যাপ সার্ভারে জানায়; লগআউট, ফোন বাতিল বা token অচল হলে সারিতে token মুছে দেওয়া হয় ও বাতিল-সময় লেখা হয়।
- **`users.fcm_token` আর ব্যবহার হয় না।** কলামটি একটি merged migration-এ আছে, তাই মোছা বা বদলানো হয় না (G6); নতুন কোড এতে লেখে না, পড়েও না। tenant export-এ এটি আগের মতোই বাদ (D38)। কলাম সরানো লাগলে পরে নতুন migration, আলাদা সিদ্ধান্তে।
- push-token একটি গোপন মান: লগে, export-এ, API উত্তরে (নিজের ফোনের তালিকাতেও) কখনো পুরো token নয় (G9, D38)।

### P.2 পাঠানো (FCM HTTP v1)
- endpoint: `POST https://fcm.googleapis.com/v1/projects/{project_id}/messages:send`, OAuth 2.0 access token দিয়ে (Firebase **service account** থেকে, স্বল্পমেয়াদি; cache-এ মেয়াদ পর্যন্ত রাখা)।
- service account-এর JSON ফাইল ও `project_id` শুধু server-এর পরিবেশে (config → `services.fcm.project_id`, `services.fcm.credentials` ফাইলের পথ); **কখনো repository-তে নয়**, `.env.example`-এ শুধু placeholder (G17, D268 (11))। কোন Google library লাগবে তা G7-অনুমোদনসাপেক্ষ; না পেলে Laravel `Http` দিয়ে সরাসরি।
- **একটি বার্তা = একটি ফোন।** সার্ভার ব্যবহারকারীর সব সক্রিয় `mobile_devices` সারিতে আলাদা আলাদা পাঠায়।
- পাঠানো queue-তে: `SendPushJob` (`TenantAwareJob` + `institutionId`, D25), `afterCommit()` — ঘটনাটি DB-তে লেখা হলে তবেই push (D199-এর ধারা: বিজ্ঞপ্তি ঘটনার সাথে লেখা DB সারি)।
- **শব্দ ও কম্পন (D386 (3), SND.1):** Android অ্যাপ 1.2.0 বা পরের হলে `android.notification.channel_id` = `ips_alerts` (শব্দ, কম্পন, পর্দার ওপরে ভেসে ওঠা; Android 8-এর আগের ফোনের জন্য `sound`, `default_vibrate_timings`, `notification_priority`); পুরোনো অ্যাপে আগের মতো `ips_general`। সংস্করণ `mobile_devices.app_version` থেকে (`MobileDevice::hasAlerts()`)। ফোনের সাইলেন্ট ও "বিরক্ত করবেন না" বহাল। ব্রাউজারে `push-sw.js` কম্পন চায়; শব্দ ব্রাউজারের, কিছু ব্রাউজার কম্পন মানে না। অ্যাপের অংশ: `owner/sound-alarm-session-brief.md`।
- **সকালের অ্যালার্ম (D386 (4), WAKE.1):** `SendAlarmsJob` শব্দহীন, শুধু-`data` বার্তা পাঠায়: `type=alarms`, `at` = সামনের ১৪ দিনের মুহূর্তের JSON তালিকা (নাম নয়; ফাঁকা তালিকা = অ্যালার্ম বন্ধ), `priority` NORMAL, `collapse_key` = `alarms`। শুধু `MobileDevice::hasAlerts()` ফোনে। কখন: সময়সূচি, ছুটি, অনুমোদিত ছুটি বা পছন্দ বদলালে (এক মিনিট পরে, একবারে), আর প্রতি শুক্রবার (`alarms:send`)। পুশের সুইচ বন্ধ থাকলেও যায়, কারণ এটি বার্তা নয়।
- FCM-এর উত্তর:
  - সফল → পাঠানো হয়েছে ধরা হয় (FCM "পৌঁছেছে/পড়েছে" জানায় না; সেটির দাবি করা হয় না)।
  - `UNREGISTERED` / `INVALID_ARGUMENT` (token অচল) → সেই `mobile_devices`-এর token মুছে দেওয়া; আর চেষ্টা নয়।
  - `UNAVAILABLE` / `INTERNAL` / `429` → সীমিত বার পুনরায় চেষ্টা, বাড়তে-থাকা বিরতিতে (সংখ্যা config-এ); শেষে ব্যর্থ লেখা।
- লগে শুধু ঘটনার ধরন, device-এর id ও ফল — শিরোনাম, বার্তা, নাম, ফোন, টাকার অঙ্ক নয় (G9)।

### P.3 বার্তায় কী যায়
- `notification` অংশে ছোট শিরোনাম ও বার্তা, ব্যবহারকারীর ভাষায় (`users.locale` → প্রতিষ্ঠানের `default_locale`, `docs/I18N.md`); RTL আরবি অ্যাপ নিজে সামলায়।
- **লক-স্ক্রিনে সংবেদনশীল তথ্য নয়:** টাকার অঙ্ক, নম্বর/GPA, বেতন (D33), স্বাস্থ্য, হাজিরার কারণ — push-এর লেখায় যায় না; লেখা থাকে "ফি পরিশোধের রসিদ এসেছে", "ফলাফল প্রকাশিত"। বিস্তারিত অ্যাপ খুলে, লগইন ও অ্যাপ-লকের পরে (`mobile-app.md` §৩)।
- `data` অংশে শুধু ঘটনার ধরন ও সংশ্লিষ্ট id (যেমন `type=result_published`, `exam_id`) — অ্যাপ তা দিয়ে সার্ভার থেকে আসল তথ্য আনে; ফোনে push-এর ভেতর ব্যক্তিগত তথ্য জমে না।
- প্রতিটি push-এর সাথে একই বিজ্ঞপ্তি in-app সারি হিসেবেও থাকে (in-app সবসময়), তাই push হারালেও তথ্য হারায় না।

### P.4 SMS, push না দুটোই (D268 (7), D208)
- **ডিফল্ট:** আগের মতো — SMS-এর নিয়ম (D208: প্রতিটি SMS-ঘটনায় প্রতিষ্ঠানের `off / auto / manual`) অপরিবর্তিত; অ্যাপ থাকলে push **অতিরিক্ত** যায়।
- **push দিয়ে SMS-এর বদল শুধু প্রতিষ্ঠান বেছে নিলে:** প্রতিষ্ঠান-সেটিংসে ঘটনা-অনুযায়ী "অ্যাপ থাকলে SMS-এর বদলে push"। চালু থাকলে: প্রাপকের অন্তত একটি সক্রিয় ফোনে push সফলভাবে FCM-এ গেলে SMS যায় না; সক্রিয় ফোন না থাকলে বা সব push ব্যর্থ হলে SMS আগের নিয়মে যায়।
- **কখনো বদল নয়:** OTP, পাসওয়ার্ড-রিসেট, লগইন-সংক্রান্ত ও আইনত-প্রয়োজনীয় বার্তা সবসময় SMS (বা তাদের নিজস্ব চ্যানেল); push এগুলোর বিকল্প নয়।
- ব্যবহারকারীর পছন্দ `users.notification_preferences`-এ `push` চাবি (`true` ডিফল্ট) ও ঘটনা-চাবি, SMS-এর মতোই মানা হয়। অভিভাবক push বন্ধ করলে এবং প্রতিষ্ঠান "SMS-এর বদলে push" রাখলে — SMS যায় (তথ্য থেকে বঞ্চিত নয়)।
- SMS-সম্মতি (`consents.type = sms`) push-কে প্রভাবিত করে না; push-এর অনুমতি ফোনের Android অনুমতি (`POST_NOTIFICATIONS`, `mobile-app.md` §১১) ও ব্যবহারকারীর পছন্দ।
- কোটা: push SMS-কোটা থেকে কাটে না।

### P.5 কোন ঘটনায় push (Trigger Matrix-এর "Push" কলাম)
প্রথম সংস্করণে Trigger Matrix-এর ✅-চিহ্নিত ঘটনাগুলো, আর মোবাইল-নির্দিষ্ট:
| ঘটনা | কে পায় |
|---|---|
| সিঙ্কে অপারেশন `needs_review` বা `rejected` | যিনি লিখেছিলেন (নিজের অফলাইন কাজ) |
| অস্থায়ী রসিদ চূড়ান্ত নম্বর পেল | আদায়কারী; অভিভাবক (যদি রসিদের বিজ্ঞপ্তি চালু) |
| দ্বন্দ্ব-তালিকায় নতুন সারি | যাঁর যাচাইয়ের দায়িত্ব |
| WiFi-হাজিরার ফাঁক অনুমোদন চাই / অনুমোদিত / বাতিল | প্রধান শিক্ষক / সংশ্লিষ্ট শিক্ষক (`mobile-app.md` §৯) |
| সন্তান বাসে উঠেছে / নেমেছে | অভিভাবক, প্রতিষ্ঠান-সেটিং চালু থাকলে (`advanced-features.md` §3.4) |
| অ্যাপের ন্যূনতম সংস্করণ বেড়েছে | সংশ্লিষ্ট ফোন (silent `data` push; অ্যাপ নিজে আপডেট বলে) |

শিক্ষকের WiFi চেক-ইন / চেক-আউট / পুনরায় চেক-ইন বার্তা push নয় — ফোনের নিজস্ব (local) নোটিফিকেশন, অফলাইনেও (`mobile-app.md` §৯-১১); সার্ভারের সংশোধনী বার্তা (যেমন নেটওয়ার্ক বন্ধ ছিল) push/in-app।

নতুন ঘটনা যোগ = এই তালিকায় spec-বদল; কোডে নিজে থেকে নয় (G16)।

### P.6 গ্রহণ-পরীক্ষা (সারাংশ; RM প্ল্যানে টাস্ক-অনুযায়ী)
- পুরনো `fcm/send` URL বা `server_key` কোডে নেই (স্থির পরীক্ষা)।
- এক ব্যবহারকারীর দুই সক্রিয় ফোন → দুটি push; বাতিল ফোনে নয়।
- `UNREGISTERED` উত্তর → token মুছে যায়, পরের বার সেই ফোনে চেষ্টা নয়।
- "SMS-এর বদলে push" বন্ধ → SMS ও push দুটোই; চালু + সক্রিয় ফোন → শুধু push; চালু + ফোন নেই → শুধু SMS।
- OTP/পাসওয়ার্ড-রিসেট সবসময় SMS, সেটিং যা-ই হোক।
- push-এর লেখায় টাকার অঙ্ক/নম্বর/বেতন নেই; লগে token/বার্তা নেই।
- ঘটনার transaction rollback হলে push যায় না (`afterCommit`)।
- অন্য প্রতিষ্ঠানের ব্যবহারকারীর ফোনে কখনো নয় (D25)।

### P.6ক সার্ভারে যেভাবে বানানো (RM.5, D365)
- `App\Services\Push\Push::tell()` ঠিক করে কে পাবেন: প্রতিষ্ঠানে push চালু (`institutions.settings.push.enabled`, ডিফল্ট চালু, D372), Firebase-এর দুটি মান সার্ভারে আছে, মডিউল চালু, ব্যক্তি সক্রিয় ও push বন্ধ করেননি।
- লেখা প্রতি ঘটনায় একটিই ছোট নির্দিষ্ট লেখা: `lang/{bn,en}/push.php`, ভেতরে কোনো মান বসে না। `Push::EVENTS`-এর তালিকায় না থাকা ধরনের push যায় না।
- "SMS-এর বদলে push": `institutions.settings.push.instead_of_sms` (ঘটনার তালিকা, ডিফল্ট খালি)। তখন SMS ধরে রাখা হয়; কোনো ফোনে না পৌঁছালে আগের নিয়মে যায়।
- `SendPushJob` ব্যস্ত উত্তরে শুধু ওই ফোনে আবার চেষ্টা করে (`services.fcm.retry_after`: ৬০ ও ৩০০ সেকেন্ড পরে)। `INVALID_ARGUMENT` বার্তার নিজের ভুলে এলে (token-এর নয়) ফোনের token মোছে না।

### P.6খ সাইট-অ্যাপের ফোন জমা ও ঘটনার সুইচ (PUSH.1, D365)
- IPS Live অ্যাপ সাইটটিই ভেতরে খোলে, তাই ফোন জমা হয় ওয়েব-লগইন দিয়ে: `PUT /api/v1/push-device` ও `DELETE /api/v1/push-device` (`docs/API.md`)। মোবাইল API (`/api/mobile/v1`) আগের মতোই।
- একটি push-token একজনেরই: একই ফোনে অন্য কেউ ঢুকলে আগের জনের সারি (যেকোনো প্রতিষ্ঠানের) থেকে token মোছে। বাতিল করা ফোন জমা হয় না (`409 device_revoked`), সাইটের লগইন থাকে।
- token মোছে: সাইট থেকে লগআউট (ওই ফোনের), সব লগইন বাতিল, প্রধানের force logout, লগইন-তালিকা থেকে কোনো লগইন শেষ করা (ওই ব্যক্তির সব ফোন), পাসওয়ার্ড / ফোন / ইমেইল / ইউজারনেম / ভূমিকা / 2FA বদল, অ্যাকাউন্ট বন্ধ, ফোন বাতিল, token অচল, আর ৯০ দিন অ্যাপ না খুললে (`push:forget-idle`, প্রতিদিন)।
- token মোছে **না**: ওয়েব-লগইনের মেয়াদ শেষে, আর ভুল পাসওয়ার্ডে অ্যাকাউন্ট সাময়িক আটকালে (নইলে যে কেউ অন্যের push বন্ধ করতে পারত)।
- push যায় ঘণ্টার **নতুন** সারি লেখার সঙ্গে (`Bell::tell`, রোল প্রকাশ, বদলি ক্লাস), তাই একই বার্তা দুইবার নয়; যাঁর জমা দেওয়া ফোন আছে শুধু তাঁর জন্যই কাজ তৈরি হয়।
- প্রধানের সুইচ (`GET|PUT /admin/settings/push`, SMS সেটিং পাতায়): পুরো push চালু-বন্ধ (ডিফল্ট চালু, D372; প্রধান বন্ধ করলে বন্ধই থাকে), আর প্রতিটি ঘটনা আলাদা (ডিফল্ট চালু) → `institutions.settings.push.events`।

### P.6গ সাইট-অ্যাপের সংযোগ ও নিজের সুইচ (PUSH.2, D365 (8))
- সংযোগ: `frontend/src/features/push/appPush.js`; নামগুলো (`window.IPSLivePush`, `ipslive-push`) `owner/push-github-session-brief.md`-এর চুক্তি। `window.IPSLivePush` না থাকলে (ব্রাউজার, পুরোনো অ্যাপ) কিছুই হয় না।
- ফোন জমা হয় লগইনের পরে, অ্যাপ খুললে, পাসওয়ার্ড বদলের পরে ও অ্যাপ event পাঠালে; ব্যর্থ হলে কোনো বার্তা দেখায় না, পরের বার আবার চেষ্টা হয়। লগআউটের ঠিক আগে ফোন মোছা হয় (সর্বোচ্চ ৩ সেকেন্ড অপেক্ষা; ব্যর্থ হলেও লগআউট হয়)। token পাতায় রাখা, দেখানো বা লগ করা হয় না।
- নিজের সুইচ (`GET|PUT /push-preference` → `users.notification_preferences.push`, ডিফল্ট চালু): "সব বার্তা" পাতায় ছয় ভূমিকার জন্য, আর প্রোফাইলে (প্রধান, শিক্ষক, কর্মী)। প্রতিষ্ঠানে push বন্ধ থাকলে দেখায় না। অ্যাপের ভেতরে ফোনের অনুমতি না থাকলে তা-ও বলে।
- হেড অফিসের প্রধান শাখায় ঢুকলে সেখানে তাঁর ফোন জমা বা পছন্দ বদল হয় না।

### P.6ঘ বাকি ঘটনা (PUSH.3, D365 (4a))
- ঘণ্টায় যে সারি যায় তার push নিজে থেকেই যায় (`Push::rowWritten`, Laravel-এর `NotificationSent` ধরে)। একসঙ্গে বহু জনকে পাঠালে প্রেরক নিজে ফোন খোঁজে ও `pushedBySender()` বলে।
- একই বিষয়ের কয়েক ধরনের বার্তার সুইচ ও লেখা একটিই: `Push::EVENT_OF` (যেমন সভার আট ধরন → `meeting`)।
- বেতন, সম্মানী, ফি ফেরত, আচরণ ও ঝুঁকির push-এ শুধু "একটি বার্তা আছে"।
- বেতন পরিশোধ (`salary_paid`, অঙ্ক ছাড়া) ও ফি ফেরত (`fee_refund`) এখন ঘণ্টাতেও যায়।
- ঘণ্টায় আগে ছিল না এমন ঘটনা (তালিকার গ ও ঘ) এক জায়গায়: `App\Services\Notifications\Announcer`; কে পায় ও কোন লেখা তা সেখানে। সব queue-তে, কাজ সেভ হওয়ার পরে।
  - পরীক্ষার রুটিন: সব বিষয়ের তারিখ বসলে "তৈরি", পরে বদলালে "বদলেছে", পরীক্ষা মুছলে "বাতিল"। ক্লাস রুটিন ও ছুটির বদলের মতো এটিও দশ মিনিটের সব পরিবর্তন মিলিয়ে একটি বার্তা।
  - অনুষ্ঠান বা ছুটির তারিখ পেরিয়ে গেলে, বা শুধু বিবরণ বদলালে বার্তা নেই।
  - আগামী বছরের শাখা বদল শুধু তাঁরা জানেন, যাঁরা প্রকাশিত রোলের তালিকায় আগের শাখা জেনেছেন।
  - সংশোধিত রসিদের আলাদা বার্তা নেই; নতুন রসিদ "ফি পরিশোধ" হিসেবে যায়।
  - SMS ব্যালেন্স: ১০০টি SMS-এর দামের নিচে নামার সময় একবার।
  - `birthdays:greet` সকাল ৮:০০ (২৯ ফেব্রুয়ারি অন্য বছরে ২৮ তারিখে)। `attendance:missing` স্কুল-কলেজে বেলা ৩:০০, কোচিং ও ব্যাচে রাত ৯:০০ (`--evening`); ছুটির দিনে নয়, আর গত ১৪ দিনে একবারও হাজিরা না নিলে নয়।
- তালিকার ঙ: শিক্ষার্থী ও অভিভাবকের ঘটনা `StudentAnnouncer`-এ, অফিস ও নিজের অ্যাকাউন্টের ঘটনা `OfficeAnnouncer`-এ।
  - ফলাফল সংশোধন: বকেয়ার জন্য ফল আটকানো থাকলে বার্তা নেই, প্রকাশের সময়ের মতোই। বার্তায় নম্বর নেই।
  - অনলাইন পরীক্ষার খাতা দেখা শেষ: ফল যদি পরীক্ষার সময় শেষে খোলে, বার্তাও তখন যায়।
  - আসন: দশ মিনিট পরে প্রত্যেকে নিজের কক্ষ ও আসন জানে (`AnnounceSeatPlanJob`)।
  - `reminders:tomorrow` সন্ধ্যা ৬:৩০: আগামীকালের পরীক্ষা ও অনুষ্ঠান, বই ফেরত, আর যে নোটিশ নিশ্চিত করার শেষ দিন আগামীকাল কিন্তু তিনি এখনো নিশ্চিত করেননি।
  - আবেদন (ফি ফেরত, বৃত্তি, মন্তব্য, প্রশিক্ষণ): অ্যাডমিন ও যাঁর ঐ পাতায় সম্পাদনার টিক আছে; আবেদনকারী নিজে নন।
  - স্টক: `reorder_level`-এ বা তার নিচে নামার সময় একবার।
  - নতুন অ্যাডমিন: নতুন জন বাদে সব অ্যাডমিন, যিনি যোগ করেছেন তিনিও।
  - নিজের অ্যাকাউন্ট: লকের বার্তা দিনে একবার; প্রথম লগইনের বাধ্যতামূলক পাসওয়ার্ড বদলে বার্তা নেই। পাসওয়ার্ড, ফোন বা ইমেইল বদলালে ফোনের অ্যাপ লগআউট হয়, তাই তখন শুধু ঘণ্টায় বার্তা থাকে, পুশ যায় না।
- তালিকার চ: `LedgerAnnouncer` ও `AnnounceAttendanceJob`।
  - উপস্থিত বা দেরি: শুধু অভিভাবক, শুধু ঘণ্টা ও পুশ, SMS কখনো নয়। হাজিরার পাতা ও হাজিরা মেশিন দুটো থেকেই। স্ট্যাটাস বদলালে আবার যায়, একই স্ট্যাটাস আবার সেভ করলে যায় না। আগের কোনো দিনের হাজিরা পরে লিখলে বার্তা নেই, তার সংশোধনে আছে। পিরিয়ড থেকে হিসাব করা দৈনিক হাজিরায় বার্তা নেই।
  - হিফজ: আজকের পড়া লিখলে সন্তান-প্রতি দিনে একবার, শুধু অভিভাবক।
  - ক্যাশবুক বন্ধ/খোলা ও ভাউচার উল্টানো: অ্যাডমিন ও হিসাবরক্ষক, টাকার অঙ্ক ও কারণ ছাড়া।
  - `finance:daily-count` রাত ৮টা: আগের ২৪ ঘণ্টায় হাতে লেখা খরচ ও ভাউচারের সংখ্যা; কিছু না থাকলে বার্তা নেই।
  - সেটিংস বদল: `AuditLog`-এর সারি থেকে, সব অ্যাডমিনকে, কে ও কোন পাতা; একই পাতা দশ মিনিটে একবার। প্ল্যাটফর্ম বদলালে ব্যক্তির নাম নয়, "প্ল্যাটফর্ম কর্তৃপক্ষ"। নতুন সেটিংসের action যোগ করলে `LedgerAnnouncer::SETTING_PAGES`-এও লিখতে হয়।

### P.6ঙ মূল সাইটের ঘণ্টা (BELL.3, D365 (4a))
- প্রশ্নব্যাংকের লেখক, যাচাইকারী ও super admin মূল সাইটে একই ঘণ্টা ও "সব দেখুন" পাতা পান। ঠিকানা `GET /writer/notifications`, `PATCH /writer/notifications/read-all`, `PATCH /writer/notifications/{id}/read`; শুধু নিজের সারি। অ্যাপে পুশ নেই (অ্যাপ শুধু একটি প্রতিষ্ঠান খোলে); ব্রাউজারের পুশ P.6জ-এ।
- কে কী পায় তা `App\Services\Notifications\CentralAnnouncer`-এ, অডিট লগ ধরে; লেখা `lang/*/bell.php`-এর `central_*`। যিনি কাজটি করেছেন তিনি নিজে বার্তা পান না।
  - লেখক: পাঠানো প্রশ্ন, কনসেপ্ট বা স্লাইড/বই/PDF প্রকাশিত বা ফেরত (প্রতি ধরনে দশ মিনিটের সব মিলিয়ে একটি), টাকা তোলার আবেদন পরিশোধ বা নামঞ্জুর, লেখকের ভাগ বা সর্বনিম্ন সীমা বদল, নিজের অ্যাকাউন্টের তথ্য বদল।
  - যাচাইকারী: যাচাইয়ের জন্য নতুন কিছু জমা হলে, প্রতি ধরনে চার ঘণ্টায় একটি বার্তা, সময়টি শেষ হলে।
  - super admin: নতুন প্রতিষ্ঠান বা শাখা, ওয়ালেট রিচার্জের আবেদন, অনলাইন পেমেন্ট মেলেনি, সাপোর্ট টিকিট (জরুরি টিকিটের আগের বার্তাই থাকে), ডোমেইন কেনা (আগে থেকেই), লেখকের টাকা তোলার আবেদন, প্রতিষ্ঠানে নতুন অ্যাডমিন।
- বার্তায় টাকার অঙ্ক, অ্যাকাউন্ট, ফেরতের কারণ বা টিকিটের বিষয় নেই।

### P.6চ ব্রাউজারে পুশ: সার্ভার (WPUSH.1, D378 (2))
- ব্রাউজারও `PUT|DELETE /push-device` দিয়ে জমা হয়, `platform: web` ও ব্রাউজারে বানানো এলোমেলো `device_uuid` দিয়ে; সারি `mobile_devices`-এই। token-এর সব নিয়ম (P.6খ) ফোনের মতোই। মোবাইল API (`/api/mobile/v1`) `web` নেয় না, ফোনের তালিকাতেও ব্রাউজার দেখায় না।
- বার্তা ফোনের মতোই: একই ছোট লেখা, একই `data`। ব্রাউজারে `android`-এর বদলে `webpush` যায়: `tag` = ঘণ্টার সারি, `link` = ওই ব্যক্তির প্রতিষ্ঠানের নিজের ঠিকানায় `/notifications/open/{id}` (নিজস্ব ডোমেইন মূল হলে সেটিতে)।
- "SMS-এর বদলে push": শুধু ব্রাউজারে পৌঁছালে তা "পৌঁছেছে" ধরা হয় না, SMS যায় (স্কুলের কম্পিউটার অনেকের হতে পারে)। কোনো ফোনে আবার চেষ্টা বাকি থাকলে তবেই SMS অপেক্ষা করে।

### P.6ছ ব্রাউজারে পুশ: বোতাম (WPUSH.2, D378 (3)-(4))
- "সব বার্তা" পাতা ও প্রোফাইলের পুশ-ঘরে (`PushChoice`) "এই ব্রাউজারে চালু করুন"। চাপার আগে কিছুই চাওয়া বা জমা হয় না। কোড: `frontend/src/features/push/browserPush.js`; Firebase (`firebase/app`, `firebase/messaging`) শুধু `firebasePush.js`-এ, দরকার হলে তবেই নামে।
- চারটি প্রকাশ্য মান `.env`-এ (`FCM_WEB_API_KEY`, `FCM_WEB_APP_ID`, `FCM_WEB_SENDER_ID`, `FCM_WEB_VAPID_KEY`; বসানো: `owner/set-web-push.sh`), সাইট পায় `GET /push-preference`-এর `web`-এ। একটি খালি থাকলেও বোতাম দেখায় না।
- ব্রাউজারে থাকে শুধু এলোমেলো `device_uuid` ও কে চালু করেছেন; token রাখা হয় না। একই ব্যক্তি পরে সাইট খুললে বা আবার লগইন করলে নিজে থেকে নতুন করে জমা হয়। লগআউটে, বা অন্য কেউ লগইন করলে, আগের জনের বার্তা ওই ব্রাউজারে বন্ধ হয়।
- `frontend/public/push-sw.js`: শুধু বার্তা দেখানো ও চাপলে খোলা; `fetch` handler ও cache নেই। `.js` ফাইল এক বছর রাখা হয় বলে ফাইলটি বদলালে `browserPush.js`-এর `?v=` বাড়াতে হবে (`PushWorker.test.js` মনে করিয়ে দেয়)।
- IPS Live অ্যাপের ভেতরে (`window.IPSLivePush` বা user agent-এ `IPSLiveAndroid`) এর কিছুই চলে না।
- iPhone/iPad: `GET /public/manifest`-এ `display: standalone`; Home Screen থেকে না খুললে বোতামের বদলে "Share → Add to Home Screen" নিয়ম দেখায়।

### P.6জ মূল সাইটে ব্রাউজারের পুশ (WPUSH.3, D378 (5))
- প্রশ্নব্যাংকের লেখক, যাচাইকারী ও super admin মূল সাইটের "সব বার্তা" পাতায় একই বোতাম পান (P.6ছ)। ঠিকানা `PUT|DELETE /writer/push-device`, `GET|PUT /writer/push-preference`; শুধু `platform: web`।
- তাঁদের কোনো প্রতিষ্ঠান নেই, তাই ব্রাউজার থাকে আলাদা টেবিলে, `platform_push_devices` (`institution_id` নেই); কখনো কোনো প্রতিষ্ঠানের সারিতে নয়। প্রতিষ্ঠানের মানুষ এই টেবিলে কখনো নয়। কোড: `App\Services\Push\PlatformPush`, `SendPlatformPushJob`।
- ঘণ্টায় নতুন সারি লেখা হলে তবেই পুশ যায় (P.6ঙ-এর বার্তা ও জরুরি সাপোর্ট টিকিট)। লেখা নির্দিষ্ট, `lang/*/push_platform.php`; নাম, প্রতিষ্ঠান, টাকার অঙ্ক বা কারণ নেই। চাপলে মূল সাইটেই `/notifications/open/{id}` খোলে।
- প্রতিষ্ঠানের পুশ-সুইচ এখানে খাটে না; লাগে সার্ভারের Firebase মান ও নিজের পছন্দ (না বদলালে চালু)।
- token মোছে একই নিয়মে: লগআউট, পাসওয়ার্ড বদল, অ্যাকাউন্ট বন্ধ, ৯০ দিন না খোলা (`push:forget-idle`), Google-এর UNREGISTERED উত্তর, বা একই ব্রাউজারে অন্য কেউ চালু করলে।
- মূল সাইটের manifest নেই, তাই iPhone/iPad-এ এখানে বোতাম বা "Add to Home Screen" নিয়ম দেখায় না।

### P.7 মালিকের খোলা সিদ্ধান্ত
- Firebase project ও service account (মালিকের Google অ্যাকাউন্টে; key repository-তে নয়)।
- পুনরায়-চেষ্টার সংখ্যা ও বিরতি।
- কোন ঘটনায় "SMS-এর বদলে push" অপশন দেখানো হবে (সব D208-ঘটনায়, নাকি বাছাই করা)।

## In-App Notification API
```
GET  /api/notifications           → unread list (React polling 30s)
PATCH /api/notifications/{id}/read → mark as read
PATCH /api/notifications/read-all  → mark all as read
```

## React Notification Bell
```jsx
const {data} = useQuery({
  queryKey: ['notifications'],
  queryFn: getNotifications,
  refetchInterval: 30000,  // ৩০ সেকেন্ডে রিফ্রেশ
})
// Bell icon + unread count badge in Header
// Notification list in dropdown
```

## অভিভাবক ও শিক্ষকের বার্তা (D374 (3), D375; MSG.1)
- পাতা: `/parent/messages`, `/teacher/messages`। অভিভাবক লেখেন সন্তানকে **এখন** পড়ান এমন শিক্ষককে (শ্রেণির বিষয়-শিক্ষক বা দায়িত্বপ্রাপ্ত শিক্ষক); শিক্ষক লেখেন এমন শিক্ষার্থীর অভিভাবককে। আর কেউ নয়।
- শুধু লেখা, সর্বোচ্চ ১,০০০ অক্ষর; পাঠানো বার্তা বদলানো বা মোছা যায় না। সম্পর্ক শেষ হলে পুরোনো কথোপকথন পড়া যায়, উত্তর দেওয়া যায় না।
- অন্য পক্ষ বেল ও পুশে জানেন (`message_new`), বার্তার লেখা ছাড়া; SMS কখনো নয়। আগেরটি না পড়া অবস্থায় ১০ মিনিটের মধ্যে আরেকটি এলে বেল আর বাজে না।
- চালু/বন্ধ: অভিভাবক পোর্টালের সেটিংসে "বার্তা" (শুরুতে চালু)। "বন্ধ" দুই পক্ষের মেনু ও API বন্ধ করে; "শুধু দেখা" হলে অভিভাবক শুধু পড়েন।
- অভিযোগ (D375): একই সেটিংস পাতায় প্রতিষ্ঠানের নিজের অ্যাডমিন অভিভাবক ও শিক্ষক বেছে কারণ লিখে শুধু ওই কথোপকথনটি খোলেন, শুধু পড়ার জন্য। প্রতিবার কারণ লাগে ও অডিট লগে থাকে (লেখা ছাড়া); দুই পক্ষ খোলার তারিখ দেখেন, কারণ নয়।

## Scheduled Reminders
```php
// 1st of every month — due fee SMS
// Daily 8AM — subscription expiry warning
// 3 days before exam — reminder
```
