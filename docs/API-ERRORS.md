# API Error Handling

> **Revision 9:** `message` ও `errors` এখন **প্রতি-অনুরোধের ভাষায়** (`bn`/`en`/`ar`, `docs/I18N.md` §৬): `message = __("errors.{$code}")`, `lang/{bn,en,ar}/errors.php`। `error` কোড ভাষা-নিরপেক্ষ ও স্থির — frontend তার উপর শর্ত লেখে, `message`-এর পাঠের উপর নয়। নিচের উদাহরণে বাংলা literal ইতিহাস; নতুন কোডে key।

## Standard Error Response Format
```json
{
  "success": false,
  "error": "error_code",
  "message": "মানুষের বোধগম্য বার্তা",
  "errors": {
    "field_name": ["ভ্যালিডেশন এরর বার্তা"]
  },
  "meta": {
    "request_id": "uuid",
    "timestamp": "2025-01-15T10:30:00Z"
  }
}
```

## HTTP Status Codes
| Code | When | Error Code |
|------|-----|-----------|
| 200 | সফল | — |
| 201 | তৈরি সফল | — |
| 400 | ভুল request | `bad_request` |
| 401 | Token নেই/ভুল | `unauthenticated` |
| 403 | অ্যাক্সেস নেই | `forbidden` / `subscription_expired` / `feature_not_available` / `limit_reached` |
| 404 | পাওয়া যায়নি | `not_found` / `institution_not_found` |
| 422 | Validation ব্যর্থ | `validation_failed` |
| 429 | বেশি request | `too_many_requests` |
| 500 | Server error | `server_error` |

## Laravel Exception Handler
```php
// app/Exceptions/Handler.php
public function register(): void {
    $this->renderable(function (\Illuminate\Auth\AuthenticationException $e) {
        return response()->json([
            'success' => false,
            'error'   => 'unauthenticated',
            'message' => 'লগিন করুন',
        ], 401);
    });

    $this->renderable(function (\Illuminate\Validation\ValidationException $e) {
        return response()->json([
            'success' => false,
            'error'   => 'validation_failed',
            'message' => 'ইনপুট যাচাইয়ে ত্রুটি',
            'errors'  => $e->errors(),
        ], 422);
    });

    $this->renderable(function (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
        return response()->json([
            'success' => false,
            'error'   => 'not_found',
            'message' => 'তথ্য পাওয়া যায়নি',
        ], 404);
    });

    $this->renderable(function (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
        return response()->json([
            'success' => false,
            'error'   => 'server_error',
            'message' => 'সার্ভারে সমস্যা হয়েছে',
        ], $e->getStatusCode());
    });
}
```

## React axios Error Interceptor
```javascript
// api/axios.js
api.interceptors.response.use(
  (response) => response,
  (error) => {
    const { response } = error
    if (!response) {
      addToast('ইন্টারনেট সংযোগ পরীক্ষা করুন', 'error')
      return Promise.reject(error)
    }

    switch (response.status) {
      case 401:
        useAuthStore.getState().clearAuth()
        window.location.href = '/login'
        break
      case 403:
        const errCode = response.data?.error
        if (errCode === 'subscription_expired') {
          window.location.href = '/admin/subscription/expired'
        } else if (errCode === 'feature_not_available') {
          useUiStore.getState().openUpgradeModal({
            feature: response.data?.feature,
            requiredPlan: response.data?.upgrade_to,
          })
        } else if (errCode === 'limit_reached') {
          addToast(`সীমা শেষ হয়েছে: ${response.data?.message}`, 'warning')
        } else {
          addToast('এই কাজ করার অনুমতি নেই', 'error')
        }
        break
      case 422:
        // Validation errors — shown in form via react-hook-form
        break
      case 429:
        addToast('অনেক বেশি অনুরোধ করা হয়েছে। একটু অপেক্ষা করুন।', 'warning')
        break
      case 500:
        addToast('সার্ভারে সমস্যা হয়েছে', 'error')
        break
    }
    return Promise.reject(error)
  }
)
```

## Custom Business Logic Errors
```php
// app/Exceptions/BusinessException.php
class BusinessException extends \Exception {
    public function __construct(
        string $message,
        private string $errorCode = 'business_error',
        int $statusCode = 400
    ) {
        parent::__construct($message, $statusCode);
    }
}

// Usage
throw new BusinessException('বইটি বর্তমানে পাওয়া যাচ্ছে না', 'book_unavailable');
throw new BusinessException('ছাত্রের সংখ্যা সীমা পৌঁছে গেছে', 'student_limit_reached', 403);
```

## Admission fee and discounts (D275)
একই error-আকার; `message` অনুরোধের ভাষায় (`errors.{code}`)। বিস্তারিত: `docs/modules/fees-advanced.md` "Admission fee and discounts (D275)"।

| Code | কখন | Error Code |
|------|-----|-----------|
| 403 | বার্তা (D374): অন্য পক্ষ এখন সন্তানের শিক্ষক / শিক্ষার্থীর অভিভাবক নন | `message_not_allowed` |
| 403 | ভর্তি অসম্পূর্ণ ছাত্র বা তার অভিভাবকের login / portal-এর অনুরোধ (ভর্তি ফি পরিশোধ বা মওকুফ হয়নি) | `admission_incomplete` |
| 403 | admin ছাড়া কেউ `POST /fees/collect`-এ লাইনে `discount` পাঠাল (অনুরোধ করতে হবে) | `discount_needs_approval` |
| 422 | `monthly` category-কে "ভর্তি চূড়ান্ত করতে লাগে" চিহ্ন | `completes_admission_frequency` |
| 422 | `once`/`yearly` category-তে `period` ছাড়া ছাড় | `waiver_period_required` |
| 422 | `pending` নয় এমন ছাড়ের অনুমোদন বা প্রত্যাখ্যান | `waiver_not_pending` |
| 422 | অনুমোদনের অঙ্ক অনুরোধের চেয়ে বেশি | `waiver_exceeds_request` |
| 422 | চালু নয় (অনুমোদিত নয় বা আগেই শেষ) এমন ছাড় শেষ করা (`PATCH /fees/waivers/{id}/end`) | `waiver_not_active` |

## RM mobile (`/api/mobile/v1`; D268, D269 — spec only)
একই error-আকার (`success`, `error`, `message`, `errors`, `meta`); `message` অনুরোধের ভাষায় (`errors.{code}`)।

| Code | কখন | Error Code |
|------|-----|-----------|
| 401 | বাতিল-করা ফোনের token (`mobile_devices.revoked_at`); অ্যাপ স্থানীয় ডেটা মোছে | `device_revoked` |
| 403 | শুধু-ওয়েব ভূমিকা অ্যাপে লগইন (Super Admin, `content_writer`, `content_moderator`) | `role_not_available_on_mobile` |
| 403 | শুধু-অ্যাপ ভূমিকা (`driver`) ওয়েবে লগইন | `role_not_available_on_web` |
| 409 | একই `client_uuid`, ভিন্ন payload | `client_uuid_reused` |
| 409 | আগেই নিষ্পত্তি হওয়া দ্বন্দ্বে আবার সিদ্ধান্ত | `conflict_already_resolved` |
| 410 | `sync/changes`-এর cursor খুব পুরনো; আবার snapshot | `cursor_expired` |
| 426 | অ্যাপ ন্যূনতম সংস্করণের নিচে, বা `payload_version` গ্রহণ-সময়সীমার বাইরে | `app_update_required` |

`POST /sync/operations` নিজে সফল হলে (`200`) প্রতিটি অপারেশনের আলাদা ফল আসে (`accepted` / `duplicate` / `rejected` / `needs_review`) আর `result_code`; তালিকা `docs/API.md` "RM mobile API"। এগুলো HTTP error নয় — একটি খারাপ অপারেশন বাকিগুলোকে আটকায় না।

## Custom domain (`/admin/domains`; D270, CDM.1)
`message` অনুরোধের ভাষায় (`errors.{code}`)। ফিল্ড-ভুল (`domain`) সাধারণ `422` validation আকারে আসে (`errors.domain`)।

| Code | কখন | Error Code |
|------|-----|-----------|
| 403 | প্রতিষ্ঠানে `custom_domain` মডিউল চালু নেই | `feature_not_available` |
| 422 | ঠিকানা ডোমেইন নয় / প্ল্যাটফর্মের নিজের বা সংরক্ষিত নাম / অন্য কোথাও আছে / সীমা পূর্ণ (`errors.domain`) | `domain_invalid` · `domain_platform` · `domain_taken` · `domain_limit` (বার্তা) |
| 422 | Super Admin অনুমোদন: ডোমেইন এখনো `dns_verified` নয় | `domain_not_verified` |
| 422 | Primary করা: ডোমেইন `active` নয় | `domain_not_active` |
| 503 | Cloudflare পাওয়া যাচ্ছে না; কিছুই সংরক্ষিত/মোছা হয়নি, পরে আবার চেষ্টা | `domain_provider_unavailable` |

**ডোমেইন কেনা (`/admin/domain-purchases`; D281, CDM.3):**

| Code | কখন | Error Code |
|------|-----|-----------|
| 422 | কেনা বন্ধ, বা ডলারের রেট বসানো নেই | `domain_purchase_off` |
| 422 | ডোমেইন কেনা যায় না (`.bd`, API-তে নেই, premium, অন্যের) — `reason` সহ | `domain_not_available` |
| 422 | ওয়ালেটে যথেষ্ট টাকা নেই; কিছু কাটা হয়নি | `wallet_balance_too_low` |
| 409 | দেখানো দাম আর এখনকার দাম আলাদা; কিছু কাটা হয়নি | `domain_price_changed` |
| 503 | Cloudflare পাওয়া যাচ্ছে না; টাকা কাটা হলে পুরোটা ফেরত | `domain_provider_unavailable` |

`failure_reason`-এ (error নয়) বাংলা কারণ: `domain_dns_pending` (CNAME এখনো দেখা যায়নি), `domain_ssl_pending` (certificate তৈরি হচ্ছে), `domain_feature_off` (মডিউল বন্ধ বা প্রতিষ্ঠান স্থগিত — ডোমেইন `disabled`), সাথে Cloudflare-এর নিজের `verification_errors`।

**SMS ক্যাম্পেইন ও জরুরি বার্তা (`/sms/campaigns`, `/sms/emergency`; D374 (5), (6)):**

| Code | কখন | Error Code |
|------|-----|-----------|
| 422 | তালিকায় পাঠানোর মতো কেউ নেই | `sms_campaign_empty` |
| 409 | খসড়া আর খসড়া নেই, বা শেষ হওয়া ক্যাম্পেইন বাতিল করা যায় না, বা "সব ঠিক আছে" আগেই গেছে | `sms_campaign_state` |
| 402 / 409 | ওয়ালেটে টাকা কম / SMS বন্ধ | `sms_quota_exceeded` / `sms_disabled` |
| 409 | একই জরুরি বার্তা ২ মিনিটের মধ্যে আবার | `sms_emergency_repeated` |
| 409 | একই শিক্ষার্থীদের বকেয়ার রিমাইন্ডার ২ মিনিটের মধ্যে আবার (`/fees/reminders`, D377) | `fee_reminder_repeated` |
| 409 | নবম/একাদশের বাকি ফি চালু করার সময় দেখা সংখ্যা বা মোট আর মেলে না (`/fees/examinees/first-stage`, D397), আর আগের শিক্ষাবর্ষের বাকি ফি চালু করার সময় (`/fees/past-years/{id}`, D399) | `examinee_dues_changed` |
| 409 | "এখন কার্যকর করুন" চাপার সময় দেখা সংখ্যা আর মেলে না (`/academic/years/{id}/moves`, D399) | `year_moves_changed` |
| 422 | যে শিক্ষাবর্ষ শুরু হয়নি তা কার্যকর করা (D399) | `year_not_started` |
| 422 | পরীক্ষার ব্যাচ বদলালে নম্বর দেওয়া কেউ বাইরে পড়ে যায় (`/exams/batches`, D398) | `exam_batch_marks_outside` |
| 422 | ওই শ্রেণির বা শাখার জন্য এই শিক্ষাবর্ষ বাছা যায় না (D397) | `exam_batch_not_offered` |
| 422 | এখন কোনো SSC/HSC পরীক্ষার্থী নেই (D397 BRD.3) | `no_examinees` |
| 422 | মাসের সব দিন ছুটি, হাজিরা শিটের কোনো দিন নেই (D403 ATS.1) | `no_class_days` |
| 422 | শাখার ধারণক্ষমতার চেয়ে বেশি শিক্ষার্থী নেওয়া (`/academic/years/{id}/sections/*`, D399) | `section_full` |
| 422 | বিভাগের সব শাখার রোল এক ক্রমে থাকলে শাখার রোল ১ থেকে দেওয়া (`/academic/years/{id}/sections/rolls`, D399) | `section_rolls_one_sequence` |

**রাউটারের হাজিরা (`/presence/*`, D383 WIFI.1):**

| Code | কখন | Error Code |
|------|-----|-----------|
| 401 | হাজিরার চাবি আর চলে না; অ্যাপ চাবিটি মুছে ফেলে | `unauthenticated` |
| 403 | শিক্ষক বা কর্মচারীর রেকর্ড নেই | `presence_not_staff` |
| 422 | নিয়ম পড়ে রাজি জানানো হয়নি | `presence_consent_needed` |
| 409 | ফোনটি অন্য একজনের হাজিরার ফোন | `presence_phone_taken` |
| 409 | ফাঁকটির সিদ্ধান্ত আগেই হয়েছে | `presence_already_decided` |
| 409 | এই দিনের একটি অনুরোধ আগেই অপেক্ষায় (`/presence/requests`, WIFI.6) | `attendance_request_waiting` |
| 422 | শিক্ষার্থীর তালিকার সীমা ৫০টি, এক তালিকায় ৫০০ প্রশ্ন, পছন্দের তালিকা বদলায় না (`/student/qb/lists`, QBL.1) | `qb_lists_full`, `qb_list_full`, `qb_list_fixed` |
| 403 | প্রতিষ্ঠানে মন্তব্য বন্ধ; বা প্রশ্নের উত্তর এই ব্যক্তির কাছে খোলা নয় (`…/questions/{id}/comments`, QBL.3) | `qb_comments_off`, `qb_comments_locked` |
| 429 | এক দিনে ৩০টির বেশি মন্তব্য | `qb_comments_day` |
| 422 | নিজের মন্তব্যে রিপোর্ট | `qb_comment_own` |
| 422 | গিফট কুপন নেওয়া হয়নি (`…/gift-coupon`, D390 GIFT.2) | `gift_coupon_unknown`, `gift_coupon_stopped`, `gift_coupon_expired`, `gift_coupon_not_for_you`, `gift_coupon_used`, `gift_coupon_finished` |
| 422 | শুরুর ব্যালেন্সের অফার (`/super/wallet/welcome-offers`, D390 GIFT.3) | `welcome_offer_overlap`, `welcome_offer_finished` |
| 429 | পরপর ৫টি ভুল কুপন, ১৫ মিনিট বন্ধ | `gift_coupon_wait` |
| 422 | লিংক থেকে ফাইল আনা যায়নি (`/uploads/from-link`, D394 UPL.3) | `link_https`, `link_not_allowed`, `link_unreachable`, `link_login`, `link_not_file`, `link_type`, `link_too_big`, `link_slow` |
| 429 | এক মিনিটে ১০টির বেশি লিংক | - |
