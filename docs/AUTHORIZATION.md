# Authentication System Design

## Login Flow
1. React Login পেজ → POST /api/v1/auth/login (`login` + `password`) — `login` = email / phone / student ID (নিচে "Login Identifier (Revision 6)")
2. TenantMiddleware → institution শনাক্ত
3. Sanctum → Token generate
4. Response: { token, user, role, institution }
5. Zustand authStore → সংরক্ষণ
6. Role অনুযায়ী redirect

## Middleware Chain (Every Request)
1. TenantMiddleware → request Host → TenantResolver → currentInstitution bind → fail: 404
2. auth:sanctum → Bearer token → fail: 401
3. SubscriptionCheck → মেয়াদ ও ফিচার লিমিট → fail: 403
4. RoleMiddleware → role check → fail: 403
5. Controller → Response: 200

## Role → Dashboard Redirect
| Role | Redirect |
|------|----------|
| super_admin | /super-admin/dashboard |
| admin | /admin/dashboard |
| teacher | /teacher/dashboard |
| student | /student/dashboard |
| parent | /parent/dashboard |
| accountant | /accountant/dashboard |
| driver | — (শুধু মোবাইল অ্যাপ; ওয়েব লগইন `403 role_not_available_on_web`; D268 (8), D269 (3)) |

## Token Strategy & Session Lifetime (Revision 7)
Bearer token (Sanctum) `localStorage`-এ। XSS হলে token চুরি যায় — তাই ক্ষতি সীমিত রাখতে **মেয়াদ, idle-timeout, সংখ্যা-সীমা ও জোর-করে-বাতিল** আবশ্যক (আগে মেয়াদ ছিল না: হারানো ফোন বা সাবেক কর্মীর token অনির্দিষ্টকাল বৈধ থাকত)। XSS ঠেকানো আলাদা স্তর: `lint:theme`-এর `dangerouslySetInnerHTML` নিষেধ, ও Caddy-র CSP (`infra/Caddyfile`)।

### মেয়াদ (role অনুযায়ী; সবকটি `.env`-এ বদলানো যায়)
| Role | Absolute (লগইন থেকে সর্বোচ্চ) | Idle (শেষ ব্যবহার থেকে) | কেন |
|---|---|---|---|
| super_admin | ৮ ঘণ্টা | ৩০ মিনিট | সব প্রতিষ্ঠানের ডেটা ও টাকা |
| admin, accountant | ১২ ঘণ্টা | ৬০ মিনিট | টাকা, ব্যক্তিগত তথ্য |
| teacher | ২৪ ঘণ্টা | ২ ঘণ্টা | ছাত্র-তথ্য, নম্বর |
| student | ৭ দিন | ২৪ ঘণ্টা | সীমিত নিজস্ব তথ্য |
| parent | ৩০ দিন | ৭ দিন | মোবাইলে মাঝে মাঝে ব্যবহার; ছোট মেয়াদে বারবার OTP/পাসওয়ার্ড বিরক্তিকর |
এগুলো সংরক্ষণশীল শুরুর মান (বাজার/ব্যবহারকারী-প্রতিক্রিয়ায় বদলাবে)। **মোবাইল অ্যাপের token** (RM, D268) প্রতি-ফোন, `mobile_devices`-এ বাঁধা; তার মেয়াদ (`driver`-সহ সব ভূমিকার) RM প্ল্যানে প্রস্তাব, মালিক অনুমোদন দেবেন — এই সারণি তখন বদলাবে (D269 (3))। প্রতি ব্যবহারকারীর সর্বোচ্চ **৫টি** সক্রিয় token (`TOKEN_MAX_PER_USER`); ৬ষ্ঠ লগইনে সবচেয়ে পুরনোটি বাতিল।

**স্থায়ী লগইন (D383 (7), WIFI.4; `App\Services\Auth\LastingLogin`):** প্রতিষ্ঠানের অ্যাপে নিবন্ধিত ফোন (`PUT /push-device`, platform `android`/`ios`) আর শিক্ষক বা কর্মচারীর অনুমোদিত হাজিরার ব্রাউজারে absolute বা idle মেয়াদ নেই। ওই লগইনের token-এর নাম `lasting:<device_uuid>`, `expires_at` নেই, ৫টির সীমায় গোনা হয় না; token-টি HttpOnly কুকি `lasting_login`-এ থাকে (৪০০ দিন, প্রতিবার খুললে নতুন করে), কারণ session নিজে ৭ দিনে শেষ হয়। admin ও accountant-এর জন্য অ্যাপ 1.2.0 বা পরের (ফিঙ্গারপ্রিন্ট/PIN) লাগে। প্রতিটি অনুরোধে ফোন বাতিল হয়েছে কি না দেখা হয়। শেষ হয়: লগআউট, নিচের তালিকার বদল, force logout, ফোন বাতিল, একই ফোনে অন্য কারও লগইন। ব্যতিক্রম: অন্যের ভুল পাসওয়ার্ডে লকআউট হলে এই লগইন শেষ হয় না।

```php
// config/auth_policy.php
return [
    'tokens' => [   // minutes: [absolute, idle]
        'super_admin' => [(int) env('TOKEN_ABS_SUPER_ADMIN', 480),   (int) env('TOKEN_IDLE_SUPER_ADMIN', 30)],
        'admin'       => [(int) env('TOKEN_ABS_ADMIN', 720),         (int) env('TOKEN_IDLE_ADMIN', 60)],
        'accountant'  => [(int) env('TOKEN_ABS_ACCOUNTANT', 720),    (int) env('TOKEN_IDLE_ACCOUNTANT', 60)],
        'teacher'     => [(int) env('TOKEN_ABS_TEACHER', 1440),      (int) env('TOKEN_IDLE_TEACHER', 120)],
        'student'     => [(int) env('TOKEN_ABS_STUDENT', 10080),     (int) env('TOKEN_IDLE_STUDENT', 1440)],
        'parent'      => [(int) env('TOKEN_ABS_PARENT', 43200),      (int) env('TOKEN_IDLE_PARENT', 10080)],
    ],
    'max_tokens_per_user' => (int) env('TOKEN_MAX_PER_USER', 5),
];

// app/Services/Auth/TokenService.php
class TokenService
{
    public function issue(User $user, Request $request): string
    {
        [$abs] = config("auth_policy.tokens.{$user->role}");
        $new = $user->createToken('web', ['*'], now()->addMinutes($abs));     // expiresAt: Sanctum >= 3.x/4 (confirm in the installed version)
        $new->accessToken->forceFill(['device' => Str::limit($request->userAgent(), 120, ''), 'ip_hash' => hash('sha256', $request->ip() . config('app.key'))])->save();

        // keep at most N: delete the oldest beyond the limit
        $ids = $user->tokens()->orderByDesc('id')->pluck('id');
        $user->tokens()->whereIn('id', $ids->slice(config('auth_policy.max_tokens_per_user')))->delete();
        return $new->plainTextToken;
    }

    public function revokeAll(User $user, ?int $exceptTokenId = null): void
    {
        $user->tokens()->when($exceptTokenId, fn ($q) => $q->where('id', '!=', $exceptTokenId))->delete();
    }
}

// app/Providers/AppServiceProvider.php::boot()  - IDLE timeout.
// Must live in Sanctum's authentication callback, NOT in a middleware: Sanctum overwrites last_used_at BEFORE middleware runs, so a
// middleware would always see "just now". The callback receives the token before that update.
\Laravel\Sanctum\Sanctum::authenticateAccessTokensUsing(function ($accessToken, bool $isValid) {
    if (!$isValid) return false;
    $user = $accessToken->tokenable;
    if (!$user || !($user->is_active ?? true)) return false;                          // deactivated users are cut off at once
    [, $idle] = config("auth_policy.tokens.{$user->role}") ?? [null, 60];
    return !($accessToken->last_used_at && $accessToken->last_used_at->lt(now()->subMinutes($idle)));
});
```
`personal_access_tokens` (framework table) পায় দুটি অতিরিক্ত কলাম: `device VARCHAR(120) NULL`, `ip_hash CHAR(64) NULL` (migration `add_session_metadata_to_personal_access_tokens`, `docs/database/migrations.md`) — IP কখনো plain সংরক্ষিত নয়।

### কখন সব token বাতিল (`UserObserver::updated`)
`password` বদলালে (নিজের পাসওয়ার্ড বদলে বর্তমান token বাদে), `role` বদলালে, `is_active=false` হলে (কর্মী চলে গেছেন), 2FA বন্ধ/চালু হলে, Admin "Force logout" করলে, ইমেইল/ফোন (লগইন identifier) বদলালে, লকআউট শুরু হলে। Password reset সফল হলে সব token (হারানো ডিভাইসের জন্য)।

### Session API (ব্যবহারকারী নিজের)
```
GET    /auth/sessions                → [{id, device, created_at, last_used_at, is_current}]     (ip নয়)
DELETE /auth/sessions/{id}           → একটি ডিভাইস থেকে লগআউট (নিজের token হলে)
POST   /auth/logout-all              → সব ডিভাইস (বর্তমানটি সহ)
POST   /admin/users/{id}/force-logout  [admin, শুধু নিজের প্রতিষ্ঠানের user]  → সব token বাতিল
POST   /admin/users/{id}/unlock        [admin]                                 → locked_until = NULL
```
React: 401 (`session_expired` / `unauthenticated`) এ আগের মতো `clearAuth` ও `/login`, কিন্তু বার্তা "সেশন শেষ, আবার লগইন করুন" (বার্তা ভিন্ন করা যাবে না যাতে কোন কারণে বাতিল হলো তা বাইরের কেউ বুঝতে না পারে — শুধু ব্যবহারকারীর UI-তে একটি সাধারণ বার্তা)।

### XSS/CSP (token চুরির বিরুদ্ধে অতিরিক্ত স্তর)
Caddy-তে `Content-Security-Policy` (draft, `Caddyfile`): `default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; font-src 'self' data:; connect-src 'self'; frame-src https://www.facebook.com https://www.google.com https://maps.google.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self'`। ফন্ট গুগল থেকে নয়, অ্যাপের সাথে bundle (`@fontsource/*`) — নইলে `font-src`/`style-src` খুলতে হয় আর অভিভাবকের IP গুগলে যায়। Public site-এর hero ছবি `https:` থেকে আসে (storage), তাই `img-src https:`। গ্লসি হোম পেজের ফেসবুক পেজ ও ম্যাপ ফ্রেমে দেখায় (D370), তাই `frame-src`-এ ওই তিনটি ঠিকানা; CSP চালু করলে এগুলো রাখতেই হবে। প্রথম deploy-তে `Content-Security-Policy-Report-Only` দিয়ে লঙ্ঘন দেখে তারপর enforce।

> **খোলা বিকল্প (spike-এ মূল্যায়ন):** SPA ও API একই origin, তাই Sanctum-এর *cookie-ভিত্তিক SPA auth* (httpOnly session cookie + CSRF) সম্ভব — XSS-এ token চুরি যায় না। Phase 10-এর মোবাইল অ্যাপ তখনও bearer ব্যবহার করবে। এই plan bearer-এ এগোয় (সরল, বিদ্যমান সব কোড তাই), কিন্তু `docs/spike/walking-skeleton.md` ধাপ ৭-এ দুটির তুলনা মাপা হবে।

## Laravel Code
```php
// TenantMiddleware.php — full code: docs/templates/laravel-core-files.md
// Tenant is resolved ONLY from the request Host via TenantResolver
// (subdomain slug or institution_domains). See docs/modules/custom-domain.md
```

## React Code
```javascript
// api/axios.js
const api = axios.create({ baseURL: import.meta.env.VITE_API_URL })
api.interceptors.request.use(config => {
  const token = useAuthStore.getState().token
  if (token) config.headers.Authorization = `Bearer ${token}`
  return config
})
api.interceptors.response.use(null, error => {
  if (error.response?.status === 401) {
    useAuthStore.getState().clearAuth()
    window.location.href = '/login'
  }
  return Promise.reject(error)
})
```

---

## Password Reset Flow
```
১. POST /api/auth/forgot-password { email }
   → DB-তে password_reset_tokens তৈরি (token + expiry 60min)
   → Email পাঠানো (reset link সহ)

২. GET /reset-password?token=xxx&email=yyy
   → React পেজ: নতুন পাসওয়ার্ড ফর্ম

৩. POST /api/auth/reset-password { token, email, password, password_confirmation }
   → Token যাচাই (expired? used?)
   → পাসওয়ার্ড আপডেট
   → Token মুছে ফেলা
   → সফল → Login পেজে redirect
```

**শিক্ষার্থীর আইডি দিয়ে (D381 (6), STPW.2):** একই দুটি endpoint (`login` = আইডি, `token` = কোড)। ৬ অঙ্কের কোড যায় শিক্ষার্থীর তথ্যে থাকা অভিভাবকের ফোনে, প্ল্যাটফর্মের SMS route দিয়ে (প্রতিষ্ঠানের ওয়ালেট থেকে নয়)। কোড ৫ মিনিট চলে, একবারই কাজ করে, ৫ বার ভুল দিলে বাতিল; এক শিক্ষার্থীর জন্য দিনে সর্বোচ্চ ৫টি। উত্তর সবসময় একই: আইডি আছে কি না বা ফোন নম্বর কখনো জানায় না। অভিভাবকের ফোন না থাকলে শিক্ষার্থী প্রতিষ্ঠান থেকে নতুন পাসওয়ার্ড নেয়।

## First Login Password Change
```php
// In users table: must_change_password TINYINT(1) DEFAULT 0
// On new student/teacher creation → must_change_password = 1

// Auth Middleware check:
if (auth()->user()->must_change_password) {
    return response()->json(['error'=>'must_change_password'], 403);
}

// React: when 403 + error=must_change_password
// → redirect to /change-password page
// → submit new password → PATCH /api/auth/change-password
// → must_change_password = 0 → dashboard
```

## Role-Based Navigation — Authoritative Menu Data (Revision 7)
এটিই `src/nav/menu.js`-এর **সম্পূর্ণ বিষয়বস্তু**। আলাদা role layout নেই (`AppShell` + layout registry, `docs/THEMING.md`); plan নয়, **module** দিয়ে লুকানো (`ModuleGate`, `docs/modules/institution-types.md`)। `label` = `{term:'batches'}` হলে `useTerms()` থেকে, নইলে বাংলা লেবেল (i18n key)। `primary: true` = `mobile-compact`-এর নিচের বারে (প্রতি role-এ সর্বোচ্চ ৪টি)। আইকন `lucide-react` (emoji নয়)।
```javascript
// src/nav/menu.js  (data only - no JSX, no colours)
// The MENU below is copied VERBATIM from docs/AUTHORIZATION.md "Role-Based Navigation — Authoritative Menu Data" (Revision 7). Do not edit it here.
const it = (key, path, label, extra = {}) => ({ key, path, label, ...extra })

// (R16) hide what this build has not shipped. `since` = the first release that contains the screen; the build's release comes from GET /bootstrap -> release.id.
// Items that name a `module` are already hidden by ModuleGate (config/release.php); `since` is for screens that sit inside a shipped module or have no module key.
const ORDER = ['R1', 'R1.1', 'R2', 'R3', 'R4', 'R5', 'R6', 'R7']
export const shipped = (since, current) => !since || ORDER.indexOf(since) <= ORDER.indexOf(current)

export const MENU = {
  admin: [
    it('dashboard', '/admin/dashboard', 'ড্যাশবোর্ড', { icon: 'LayoutDashboard', primary: true }),
    it('profile', '/admin/profile', 'আমার প্রোফাইল', { since: 'R3', icon: 'UserRound' }),   // D292 PRF.1
    // D285 (5) MNU.1: every menu in one order - Registration, Attendance, Class and teaching, Exams and results, Fees and accounts,
    // Communication, Staff and salary, Campus, Specialised; then reports and settings
    { key: 'registration', label: 'নিবন্ধন', icon: 'Users', children: [
      it('students',  '/admin/students',  'ছাত্রছাত্রী', { icon: 'Users', module: 'students', primary: true }),
      it('teachers',  '/admin/teachers',  'শিক্ষক', { icon: 'GraduationCap', roleNeeds: 'teacher' }),
      it('leads',      '/admin/leads',      'ভর্তি-আবেদন', { icon: 'UserPlus', module: 'leads' }),
      it('admission',  '/admin/admission',  'ভর্তি-চক্র (পরীক্ষা/তালিকা/লটারি)', { icon: 'ClipboardList', module: 'admission_cycle' }),
      it('id-cards',   '/admin/students/id-cards', 'আইডি কার্ড', { icon: 'IdCard', module: 'id_cards' }),
      it('certificates', '/admin/certificates', 'সনদ', { module: 'certificates' }),
      it('alumni', '/admin/alumni', 'প্রাক্তন শিক্ষার্থী', { module: 'alumni' }),
    ]},
    { key: 'attendance-group', label: 'উপস্থিতি', icon: 'CalendarCheck', children: [
      it('attendance', '/admin/attendance', 'উপস্থিতি', { icon: 'CalendarCheck', module: 'attendance' }),
      it('period-att', '/admin/attendance/periods', 'Period হাজিরা', { icon: 'ListChecks', module: 'period_attendance' }),
      it('student-leave','/admin/leave/students','ছাত্রের ছুটি', { icon: 'CalendarOff', module: 'student_leave' }),
      it('devices','/admin/devices','উপস্থিতি-ডিভাইস (RFID/QR)', { module: 'attendance_devices' }),
    ]},
    { key: 'academic', label: 'ক্লাস ও পাঠদান', icon: 'Layers', children: [
      it('programs', '/admin/academic/programs', { term: 'programs' }, { hideWhen: s => s.use_programs === false }),
      it('batches',  '/admin/batches',           { term: 'batches' }, { module: 'enrollments', primary: true }),
      it('subjects', '/admin/academic/subjects', 'বিষয়'),
      it('routine',  '/admin/academic/routine',  'রুটিন', { module: 'routine' }),
      it('substitution','/admin/academic/substitutions','বদলি শিক্ষক', { module: 'substitution' }),
      it('calendar', '/admin/academic/calendar', 'একাডেমিক ক্যালেন্ডার', { module: 'academic_calendar' }),
      it('syllabus', '/admin/academic/syllabus', 'সিলেবাস ও পাঠ-পরিকল্পনা', { module: 'syllabus' }),
      it('homework', '/admin/homework', 'হোমওয়ার্ক', { module: 'homework' }),
      it('online-class', '/admin/online-class', 'অনলাইন ক্লাস', { module: 'online_class' }),
      it('promotion','/admin/academic/promotion','প্রমোশন ও TC', { module: 'promotion_tc' }),
    ]},
    // D158 (1): one "পরীক্ষা" group (like the fee group) - every exam/result item and every question-bank item
    { key: 'exam-group', label: 'পরীক্ষা ও ফলাফল', icon: 'FileText', children: [
      it('results',  '/admin/exams/results', 'ফলাফল', { icon: 'Trophy', module: 'exams' }),
      it('exams',      '/admin/exams',      'পরীক্ষা ও ফলাফল', { icon: 'FileText', module: 'exams' }),
      it('question-bank','/admin/question-bank','প্রশ্নব্যাংক', { icon: 'Library', module: 'question_bank' }),
      it('ai','/admin/ai','AI সহকারী', { icon: 'MessageCircle', module: 'ai_assistant' }),   // D164 AI-P1.3
      it('qb-papers','/admin/question-bank/papers','প্রশ্নপত্র', { icon: 'FileText', module: 'question_bank' }),
      it('study-materials','/admin/study-materials','শিক্ষা-উপকরণ', { icon: 'Folder', module: 'question_bank' }),
      it('qb-spending','/admin/question-bank/spending','প্রশ্নব্যাংকের খরচ', { icon: 'Wallet', module: 'question_bank' }),
      it('qb-comments','/admin/question-bank/comments','প্রশ্নের মন্তব্য', { icon: 'MessageCircle', module: 'question_bank' }),
      it('admit-cards','/admin/exams/admit-cards','প্রবেশপত্র', { icon: 'IdCard', module: 'admit_card' }),
      it('merit-list','/admin/exams/merit-list','মেধা তালিকা', { icon: 'Medal', module: 'merit_list' }),
      it('result-sheets','/admin/exams/result-sheets','ফাইনাল ফলাফল ও Tabulation', { icon: 'Trophy', module: 'result_sheets' }),
      it('quiz', '/admin/quiz', 'অনলাইন পরীক্ষা', { module: 'online_quiz' }),
    ]},
    { key: 'fees', label: 'ফি ও হিসাব', icon: 'Wallet', children: [
      it('collect',     '/admin/fees/collect',     'ফি আদায়', { module: 'fees', primary: true }),
      it('dues',        '/admin/fees/dues',        'বকেয়া', { module: 'fees' }),
      it('installments','/admin/fees/installments', 'কিস্তি', { module: 'fee_installment' }),   // D211 INST.2
      it('categories',  '/admin/fees/categories',  'ফি-র খাত', { module: 'fees' }),
      it('waivers',     '/admin/fees/waivers',     'ছাড় ও মওকুফ', { module: 'fees', since: 'R2' }),   // D275 ADF.4: the page
      it('online',      '/admin/payments',         'অনলাইন পেমেন্ট', { module: 'online_payment' }),
      it('refunds',    '/admin/fees/refunds',    'রিফান্ড', { module: 'fees', since: 'R3' }),
      it('scholarships', '/admin/scholarships', 'বৃত্তি', { module: 'scholarships' }),
      it('expenses',   '/admin/expenses',   'আয়-ব্যয়', { icon: 'Receipt', module: 'expenses' }),
      it('cashbook',   '/admin/fees/cashbook',   'ক্যাশবুক',  { module: 'cashbook' }),
      it('teacher_payouts', '/admin/teacher-payouts', 'শিক্ষকের পারিশ্রমিক', { icon: 'Banknote', module: 'teacher_payouts' }),   // D223 TPO.2
      it('payouts',    '/admin/teacher-payouts', 'শিক্ষক পেমেন্ট', { icon: 'Banknote', module: 'teacher_payouts' }),
      it('acc-vouchers', '/admin/accounting/vouchers', 'ভাউচার', { module: 'accounting' }),
      it('acc-accounts', '/admin/accounting/accounts', 'অ্যাকাউন্ট-চার্ট', { module: 'accounting' }),
      it('acc-budgets',  '/admin/accounting/budgets',  'বাজেট', { module: 'accounting' }),
      it('acc-bank',     '/admin/accounting/bank',     'ব্যাংক মিলান', { module: 'accounting' }),
      it('acc-reports',  '/admin/accounting/reports',  'হিসাব-রিপোর্ট', { module: 'accounting' }),
    ]},
    { key: 'communication', label: 'যোগাযোগ', icon: 'Megaphone', children: [
      it('notices', '/admin/notices', 'নোটিশ', { icon: 'Megaphone', module: 'notices' }),
      it('letters', '/admin/letters', 'অফিসিয়াল চিঠি', { icon: 'FileText', module: 'notices' }),   // D210 LTR.1
      it('sms',     '/admin/sms',     'SMS', { icon: 'MessageSquare', module: 'sms' }),
      it('sms-templates', '/admin/sms/templates', 'SMS টেমপ্লেট', { module: 'sms', since: 'R2' }),
      it('sms-campaigns', '/admin/sms/campaigns', 'SMS ক্যাম্পেইন', { module: 'sms', since: 'R2' }),
      it('emergency', '/admin/sms/emergency', 'জরুরি বার্তা', { icon: 'Siren', module: 'sms', since: 'R2' }),
      it('meetings', '/admin/meetings', 'অভিভাবক সভা', { module: 'parent_meeting' }),
      it('events', '/admin/events', 'ইভেন্ট', { module: 'events' }),
    ]},
    { key: 'hr', label: 'কর্মচারী ও বেতন', icon: 'Briefcase', children: [
      it('staff-accounts', '/admin/staff', 'কর্মকর্তা অ্যাকাউন্ট', { since: 'R3', department_admin: true }),
      it('departments', '/admin/departments', 'বিভাগ ও দায়িত্ব', { since: 'R3', department_admin: true }),
      it('people-access', '/admin/access', 'ব্যক্তির দায়িত্ব', { since: 'R3' }),   // D205 PERM.3
      it('handover', '/admin/handover', 'অ্যাডমিন হস্তান্তর', { since: 'R3' }),   // D287 ADH.1
      it('staff-mode', '/admin/staff-mode', 'বিভাগ-মোড', { since: 'R3' }),   // D207 MODE.1
      it('hr-staff',      '/admin/hr/staff',             'কর্মচারী', { module: 'hr_payroll' }),
      it('hr-components', '/admin/hr/salary-components', 'বেতন-উপাদান', { module: 'hr_payroll' }),
      it('hr-revisions',  '/admin/hr/revisions',         'ইনক্রিমেন্ট ও পরিবর্তন', { module: 'hr_payroll' }),
      it('hr-increments', '/admin/hr/increments',        'বাৎসরিক ইনক্রিমেন্ট', { module: 'hr_payroll' }),
      it('hr-bonus',      '/admin/hr/bonus',             'বোনাস', { module: 'hr_payroll' }),
      it('hr-adjustments','/admin/hr/adjustments',       'সমন্বয় (জরিমানা/ওভারটাইম)', { module: 'hr_payroll' }),
      it('hr-advances',   '/admin/hr/advances',          'অগ্রিম ও ঋণ', { module: 'hr_payroll' }),
      it('hr-payroll',    '/admin/hr/payroll',           'বেতন প্রদান (Payroll)', { module: 'hr_payroll' }),
      it('hr-pf',         '/admin/hr/pf',                'ভবিষ্যৎ তহবিল', { module: 'hr_payroll' }),
      it('leave',         '/admin/hr/leave',             'ছুটি', { module: 'hr_payroll' }),
      it('t-att',         '/admin/hr/attendance',        'শিক্ষক-কর্মচারী উপস্থিতি', { module: 'teacher_attendance' }),
      it('hr-reports',    '/admin/hr/reports',           'বেতন-রিপোর্ট', { module: 'hr_payroll' }),
      it('cpd',           '/admin/hr/training',          'শিক্ষক-প্রশিক্ষণ (CPD)', { module: 'cpd' }),
    ]},
    { key: 'campus', label: 'ক্যাম্পাস', icon: 'Building2', children: [
      it('library', '/admin/library', 'লাইব্রেরি', { module: 'library' }),
      it('transport','/admin/transport','পরিবহন', { module: 'transport' }),
      it('gps','/admin/transport/live','বাস ট্র্যাকিং (লাইভ)', { module: 'gps' }),
      it('hostel',  '/admin/hostel',   'হোস্টেল', { module: 'hostel' }),
      it('inventory',  '/admin/inventory',  'স্টোর / ইনভেন্টরি', { icon: 'Package', module: 'inventory' }),
      it('visitors', '/admin/visitors', 'ভিজিটর', { module: 'visitors' }),
    ]},
    { key: 'specialised', label: 'বিশেষ', icon: 'Sparkles', children: [
      it('hifz', '/admin/hifz', 'হিফজ', { module: 'hifz' }),
      it('behavior', '/admin/behavior', 'আচরণ', { module: 'behavior' }), it('health', '/admin/health', 'স্বাস্থ্য', { module: 'health' }),
      it('risk','/admin/risk','সহায়তা প্রয়োজন (ছাত্র-সতর্কতা)', { icon: 'LifeBuoy', module: 'risk_alerts' }),
      it('don-donors',    '/admin/donations/donors',    'দাতা', { module: 'donations' }),
      it('don-funds',     '/admin/donations/funds',     'তহবিল', { module: 'donations' }),
      it('don-campaigns', '/admin/donations/campaigns', 'প্রচারণা', { module: 'donations' }),
      it('don-list',      '/admin/donations',           'দান ও রসিদ', { module: 'donations' }),
      it('analytics','/admin/analytics','বিশ্লেষণ', { icon: 'LineChart', module: 'analytics' }),
      it('ai-help','/admin/ai-help','AI নির্দেশনা', { icon: 'LifeBuoy', module: 'ai_assistant' }),   // D166 AI-Q4 part 2
    ]},
    it('reports', '/admin/reports', 'রিপোর্ট', { icon: 'BarChart3', module: 'reports' }),
    { key: 'settings', label: 'সেটিংস', icon: 'Settings', children: [
      it('general',   '/admin/settings/general',   'সাধারণ'),
      it('branches',  '/admin/settings/branches',  'শাখা/ক্যাম্পাস', { module: 'multi_branch' }),
      it('appearance','/admin/settings/appearance','থিম ও চেহারা', { since: 'R2' }),
      it('website',   '/admin/settings/website',   'ওয়েবসাইট', { module: 'public_site' }),
      it('domain',    '/admin/settings/domain',    'ডোমেইন', { feature: 'custom_domain', since: 'R2' }),   // D270 CDM.2: bootstrap `features.custom_domain` (the gate's view)
      it('payments',  '/admin/settings/payments',  'পেমেন্ট সেটআপ', { module: 'online_payment' }),
      it('sms-sender','/admin/settings/sms',       'SMS Sender ID', { since: 'R2' }),
      it('memo',      '/admin/settings/memo',      'স্মারক নম্বর', { since: 'R3' }),   // D210 MEMO.1
      it('madrasa',   '/admin/settings/madrasa',   'মাদ্রাসা সেটিংস', { since: 'R3' }),   // D214 MAD.1
      it('memo-register','/admin/memo-register',   'স্মারক রেজিস্টার', { since: 'R3' }),
      it('terms',     '/admin/settings/terminology','শব্দ-কোষ'),
      it('imports',  '/admin/settings/imports',  'ডেটা আমদানি (পুরনো সিস্টেম থেকে)', { module: 'data_migration' }),
      it('exports',  '/admin/settings/exports',  'এক্সপোর্ট / ব্যাকআপ', { since: 'R1.1' }),
      it('support',  '/admin/support',           'সাপোর্ট', { icon: 'LifeBuoy', module: 'support' }),
      it('subscription','/admin/subscription',     'সাবস্ক্রিপশন'),
      it('wallet',      '/admin/wallet',           'ওয়ালেট', { since: 'R3' }),   // D218 WAL.1
    ]},
  ],
  institution_staff: [
    it('departments','/staff/departments','আমার বিভাগ',{since: 'R3',icon:'Building2',primary:true,staff_access:true}),
    it('profile','/staff/profile','আমার তথ্য',{since: 'R3',icon:'UserRound',staff_access:true}),
    it('students','/staff/students','ছাত্রছাত্রী',{icon:'Users',module:'students',staffKey:'staff.student.index',staff_access:true}),   // D169 STW.2
    it('leads','/staff/leads','ভর্তি-আবেদন',{icon:'UserPlus',module:'leads',staffKey:'staff.lead.read',staff_access:true}),   // D204 GAP.3
    it('referrals','/staff/referrals','ভর্তির রেফারেল',{icon:'UserPlus',module:'leads',staff_access:true}),   // D203 REF.1: own identity, no duty key
    it('device-cards','/staff/device-cards','কার্ড ও যন্ত্রের ID',{icon:'CreditCard',module:'attendance_devices',staffKey:'staff.student.store',staff_access:true}),   // D249 ADV.3
    it('alumni','/staff/alumni','প্রাক্তন শিক্ষার্থী',{icon:'GraduationCap',module:'alumni',staffKey:'staff.alumni.read',staff_access:true}),   // D243 ALM.2
    it('attendance','/staff/attendance','উপস্থিতি',{icon:'CalendarCheck',module:'attendance',staffKey:'staff.attendance.store',staff_access:true}),   // D169 STW.5
    it('substitutions','/staff/substitutions','বদলি শিক্ষক',{icon:'Users',module:'substitution',staffKey:'staff.leave_substitution.read',staff_access:true}),   // D201 SUBM.3
    it('lesson-plans','/staff/lesson-plans','পাঠ-পরিকল্পনা',{icon:'ListTree',module:'syllabus',staffKey:'staff.lesson_plan.read',staff_access:true}),   // D225
    it('online-class','/staff/online-class','অনলাইন ক্লাস',{icon:'Video',module:'online_class',staffKey:'staff.online_class.read',staff_access:true}),   // D231 OCL.2
    it('quiz','/staff/quiz','অনলাইন পরীক্ষা',{icon:'ClipboardCheck',module:'online_quiz',staffKey:'staff.online_quiz.read',staff_access:true}),   // D247 OQZ.2
    it('fees','/staff/fees/collect','ফি আদায়',{icon:'Wallet',module:'fees',staffKey:'staff.fee.collect',staff_access:true}),   // D169 STW.4
    it('waivers','/staff/fees/waivers','ছাড় ও মওকুফ',{icon:'Tags',module:'fees',staffKey:'staff.fee_waiver.index',staff_access:true}),   // D275 ADF.4
    it('scholarships','/staff/scholarships','বৃত্তি',{icon:'Medal',module:'scholarships',staffKey:'staff.scholarship.read',staff_access:true}),   // D236 SCH.3
    it('events','/staff/events','ইভেন্ট',{icon:'Trophy',module:'events',staffKey:'staff.event.read',staff_access:true}),   // D242 EVT.2
    it('meetings','/staff/meetings','অভিভাবক সভা',{icon:'Users',module:'parent_meeting',staffKey:'staff.meeting.read',staff_access:true}),   // D235 MTG.2
    it('cpd','/staff/training','শিক্ষক-প্রশিক্ষণ (CPD)',{icon:'GraduationCap',module:'cpd',staffKey:'staff.cpd.read',staff_access:true}),   // D244 CPD.2
    it('library','/staff/library','লাইব্রেরি',{icon:'Library',module:'library',staffKey:'staff.library.read',staff_access:true}),   // D227 LIB.2
    it('transport','/staff/transport','পরিবহন',{icon:'Bus',module:'transport',staffKey:'staff.transport.read',staff_access:true}),   // D229 TRN.2
    it('hostel','/staff/hostel','হোস্টেল',{icon:'Building2',module:'hostel',staffKey:'staff.hostel.read',staff_access:true}),   // D233 HST.2
    it('visitors','/staff/visitors','দর্শনার্থী-খাতা',{icon:'UserRound',module:'visitors',staffKey:'staff.visitor.read',staff_access:true}),   // D240 VIS.2
    it('behavior','/staff/behavior','আচরণ-লগ',{icon:'Smile',module:'behavior',staffKey:'staff.behavior.read',staff_access:true}),   // D235 BHV.2
    it('health','/staff/health','স্বাস্থ্য-রেকর্ড',{icon:'HeartPulse',module:'health',staffKey:'staff.health.read',staff_access:true}),   // D235 HLT.2
    it('ai','/staff/ai','AI সহকারী',{icon:'MessageCircle',module:'ai_assistant',staff_access:true}),   // D168 AI-Q4S: the help guide
  ],
  teacher: [
    it('dashboard','/teacher/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true}),
    it('profile','/teacher/profile','আমার প্রোফাইল',{since: 'R3',icon:'UserRound'}),   // D292 PRF.1
    it('students','/teacher/students','ছাত্রছাত্রী',{icon:'Users',module:'students'}),   // D287 TSA.1
    it('referrals','/teacher/referrals','ভর্তির রেফারেল',{icon:'UserPlus',module:'leads',teacherFeature:'referrals'}),   // D203 REF.1
    it('attendance','/teacher/attendance','উপস্থিতি',{icon:'CalendarCheck',module:'attendance',primary:true,teacherFeature:'attendance'}),
    it('periods','/teacher/periods','আমার period',{icon:'ListChecks',module:'period_attendance',teacherFeature:'period_attendance'}),
    it('student-leave','/teacher/leave/students','ছাত্রের ছুটি',{icon:'CalendarOff',module:'student_leave',teacherFeature:'student_leave'}),
    it('device-cards','/teacher/device-cards','কার্ড ও যন্ত্রের ID',{icon:'CreditCard',module:'attendance_devices'}),   // D249 ADV.3
    it('batches','/teacher/batches',{term:'batches'},{icon:'Layers',primary:true}),
    it('routine','/teacher/routine','রুটিন',{icon:'Clock',module:'routine'}),
    it('calendar','/teacher/calendar','একাডেমিক ক্যালেন্ডার',{icon:'CalendarCheck',module:'academic_calendar'}),   // D213 CAL.2
    it('homework','/teacher/homework','হোমওয়ার্ক',{icon:'BookOpen',module:'homework'}),
    it('syllabus','/teacher/syllabus','সিলেবাস-অগ্রগতি',{icon:'ListTree',module:'syllabus'}),
    it('online-class','/teacher/online-class','অনলাইন ক্লাস',{icon:'Video',module:'online_class'}),   // D231 OCL.2
    it('materials','/teacher/materials','শিক্ষা-উপকরণ', {icon:'Folder', since: 'R2' }),
    it('substitutions','/teacher/substitutions','বদলি ক্লাস',{icon:'Users',module:'substitution',teacherFeature:'substitution'}),   // D200 SUBL.5
    { key: 'exam-group', label: 'পরীক্ষা', icon: 'FileText', children: [   // D158 (1)
      it('marks','/teacher/marks','নম্বর এন্ট্রি',{icon:'FileText',module:'exams',primary:true,teacherFeature:'marks'}),
      it('question-bank','/teacher/question-bank','প্রশ্নব্যাংক',{icon:'Library',module:'question_bank',teacherFeature:'question_bank'}),
      it('ai','/teacher/ai','AI সহকারী',{icon:'MessageCircle',module:'ai_assistant',teacherFeature:'ai_assistant'}),   // D164 AI-P1.3
      it('qb-papers','/teacher/question-bank/papers','প্রশ্নপত্র',{icon:'FileText',module:'question_bank',teacherFeature:'question_bank'}),
    ]},
    it('quiz','/teacher/quiz','অনলাইন পরীক্ষা',{icon:'ClipboardCheck',module:'online_quiz'}),   // D247 OQZ.2
    it('messages','/teacher/messages','বার্তা', {icon:'MessageCircle', since: 'R2' }),
    it('notices','/notices','নোটিশ',{icon:'Megaphone',module:'notices',teacherFeature:'notices'}),
    it('meetings','/teacher/meetings','অভিভাবক সভা',{icon:'Users',module:'parent_meeting'}),   // D235 MTG.2
    it('salary','/teacher/salary','আমার বেতন',{icon:'Banknote',module:'hr_payroll',teacherFeature:'salary'}),
    it('leave','/teacher/leave','ছুটি',{icon:'Plane',module:'hr_payroll',teacherFeature:'own_leave'}),
    it('payouts','/teacher/payouts','আমার পারিশ্রমিক',{icon:'Banknote',module:'teacher_payouts'}),   // D223 TPO.2
    it('training','/teacher/training','আমার প্রশিক্ষণ',{icon:'GraduationCap',module:'cpd'}),   // D244 CPD.2
    it('library','/accountant/library','লাইব্রেরি জরিমানা',{icon:'Library',module:'library'}),   // D227 LIB.2
    it('hifz','/teacher/hifz','হিফজ',{icon:'BookOpen',module:'hifz'}),
    it('behavior','/teacher/behavior','আচরণ-লগ',{icon:'Smile',module:'behavior'}),   // D235 BHV.2
    it('health','/teacher/health','শিক্ষার্থীর জরুরি স্বাস্থ্য-তথ্য',{icon:'HeartPulse',module:'health'}),   // D235 HLT.2
    it('risk','/teacher/risk','সহায়তা প্রয়োজন',{icon:'LifeBuoy',module:'risk_alerts'}),
    it('analytics','/teacher/analytics','বিশ্লেষণ',{icon:'LineChart',module:'analytics'}),   // D248 ANL.2
  ],
  self_teacher: [   // D390 TCH.1: a self-registered teacher (institution type `teachers`); the server opens nothing else for them
    it('wallet','/teacher/wallet','ওয়ালেট',{icon:'Wallet',primary:true}),
    it('question-bank','/teacher/question-bank','প্রশ্নব্যাংক',{icon:'Library',module:'question_bank',tab:'qb',primary:true}),   // TCH.2
    it('qb-papers','/teacher/question-bank/papers','প্রশ্নপত্র',{icon:'FileText',module:'question_bank',tab:'qb',primary:true}),
    it('profile','/teacher/profile','আমার প্রোফাইল',{since: 'R3',icon:'UserRound',primary:true}),
  ],
  student: [
    it('dashboard','/student/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true, since: 'R1.1' }),
    it('my-class','/student/my-class','আমার শ্রেণি',{icon:'GraduationCap',module:'question_bank'}),   // D165 ST.1/ST.5: class (learners) or batch only (an institution's student)
    it('attendance','/student/attendance','উপস্থিতি',{icon:'CalendarCheck',module:'attendance', since: 'R1.1' }),
    it('routine','/student/routine','রুটিন',{icon:'Clock',module:'routine',primary:true, since: 'R1.1' }),
    it('calendar','/student/calendar','একাডেমিক ক্যালেন্ডার',{icon:'CalendarCheck',module:'academic_calendar'}),   // D213 CAL.2
    it('homework','/student/homework','হোমওয়ার্ক',{icon:'BookOpen',module:'homework', since: 'R1.1' }),
    it('syllabus','/student/syllabus','সিলেবাস',{icon:'ListTree',module:'syllabus',hideWhen:s=>!s.syllabus?.show_parents}),   // D224 SYL.3; D246: only while the institution shows it
    it('online-class','/student/online-class','অনলাইন ক্লাস',{icon:'Video',module:'online_class'}),   // D231 OCL.2
    it('materials','/student/materials','শিক্ষা-উপকরণ',{icon:'Folder', since: 'R1.1' }),
    it('results','/student/results','ফলাফল',{icon:'FileText',module:'exams',primary:true, since: 'R1.1' }),
    it('question-bank','/student/question-bank','প্রশ্নব্যাংক',{icon:'Library',module:'question_bank'}),
    it('qb-quizzes','/student/quizzes','কুইজ',{icon:'ClipboardCheck',module:'quiz'}),
    it('practice','/student/practice','প্র্যাক্টিস',{icon:'ListChecks',module:'question_bank'}),   // D165 ST.4
    it('mistakes','/student/mistakes','আমার ভুলগুলো',{icon:'ListChecks',module:'question_bank'}),   // D238 MST.2
    it('quiz','/student/quiz','অনলাইন পরীক্ষা',{icon:'ClipboardCheck',module:'online_quiz', since: 'R1.1' }),   // D247 OQZ.3
    it('ai','/student/ai','AI সহকারী',{icon:'Sparkles',module:'ai_assistant'}),   // D165 ST.6
    it('fees','/student/fees','ফি',{icon:'Wallet',module:'fees',primary:true, since: 'R1.1' }),
    it('wallet','/student/wallet','ওয়ালেট',{icon:'Wallet'}),   // D218 WAL.3
    it('scholarships','/student/scholarships','বৃত্তি',{icon:'Medal',module:'scholarships'}),   // D236 SCH.3
    it('awards','/student/awards','পুরস্কার',{icon:'Trophy',module:'events'}),   // D242 EVT.2
    it('notices','/notices','নোটিশ',{icon:'Megaphone',module:'notices', since: 'R1.1' }),
    it('library','/student/library','লাইব্রেরি',{icon:'Library',module:'library', since: 'R1.1' }),
    it('transport','/student/transport','পরিবহন',{icon:'Bus',module:'transport'}),   // D229 TRN.2
    it('hostel','/student/hostel','হোস্টেল',{icon:'Building2',module:'hostel'}),   // D233 HST.2
    it('analytics','/student/analytics','বিশ্লেষণ',{icon:'LineChart',module:'analytics'}),   // D248 ANL.2
  ],
  parent: [
    it('dashboard','/parent/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true}),
    it('attendance','/parent/attendance','উপস্থিতি',{icon:'CalendarCheck',module:'attendance',primary:true}),
    it('leave','/parent/leave','ছুটির আবেদন',{icon:'CalendarOff',module:'student_leave'}),
    it('homework','/parent/homework','হোমওয়ার্ক',{icon:'BookOpen',module:'homework'}),
    it('calendar','/parent/calendar','একাডেমিক ক্যালেন্ডার',{icon:'CalendarCheck',module:'academic_calendar'}),   // D213 CAL.2
    it('syllabus','/parent/syllabus','সিলেবাস',{icon:'ListTree',module:'syllabus',hideWhen:s=>!s.syllabus?.show_parents}),   // D224 SYL.3; D246: only while the institution shows it
    it('online-class','/parent/online-class','অনলাইন ক্লাস',{icon:'Video',module:'online_class'}),   // D231 OCL.2
    it('results','/parent/results','ফলাফল',{icon:'FileText',module:'exams',primary:true}),
    it('quiz','/parent/quiz','অনলাইন পরীক্ষা',{icon:'ClipboardCheck',module:'online_quiz'}),   // D247 OQZ.3
    it('ai','/parent/ai','AI সহকারী',{icon:'MessageCircle',module:'ai_assistant'}),   // D166 AI-Q4: the help guide
    it('fees','/parent/fees','ফি ও পেমেন্ট',{icon:'Wallet',module:'fees',primary:true}),
    it('scholarships','/parent/child/scholarships','বৃত্তি',{icon:'Medal',module:'scholarships'}),   // D236 SCH.3
    it('awards','/parent/child/awards','পুরস্কার',{icon:'Trophy',module:'events'}),   // D242 EVT.2
    it('messages','/parent/messages','বার্তা', {icon:'MessageCircle', since: 'R2' }),
    it('testimonial','/parent/testimonial','মতামত দিন',{icon:'MessageSquare',module:'public_site'}),   // D286 WEB.3
    it('notices','/notices','নোটিশ',{icon:'Megaphone',module:'notices'}),
    it('meetings','/parent/meetings','সভা',{icon:'Users',module:'parent_meeting'}),
    it('library','/parent/library','লাইব্রেরি',{icon:'Library',module:'library'}),   // D227 LIB.2
    it('transport','/parent/transport','পরিবহন',{icon:'Bus',module:'transport'}),
    it('hostel','/parent/hostel','হোস্টেল',{icon:'Building2',module:'hostel'}),   // D233 HST.2
    it('hifz','/parent/hifz','হিফজ',{icon:'BookOpen',module:'hifz'}),   // D214 MAD.1
    it('behavior','/parent/child/behavior','আচরণ',{icon:'Smile',module:'behavior'}),
    it('health','/parent/child/health','স্বাস্থ্য',{icon:'HeartPulse',module:'health'}),
    it('analytics','/parent/analytics','বিশ্লেষণ',{icon:'LineChart',module:'analytics'}),   // D248 ANL.2
  ],
  accountant: [
    it('dashboard','/accountant/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true}),
    it('admission','/accountant/admission','ভর্তির আবেদন-ফি',{icon:'ClipboardList',module:'admission_cycle'}),   // D209 ACY.2
    it('collect','/accountant/fees/collect','ফি আদায়',{icon:'Wallet',module:'fees',primary:true}),
    it('dues','/accountant/fees/dues','বকেয়া',{icon:'AlertCircle',module:'fees',primary:true}),
    it('waivers','/accountant/fees/waivers','ছাড় ও মওকুফ',{icon:'Tags',module:'fees'}),   // D275 ADF.4
    it('installments','/accountant/fees/installments','কিস্তি',{icon:'CalendarCheck',module:'fee_installment'}),   // D211 INST.2
    it('online','/accountant/payments','অনলাইন পেমেন্ট',{icon:'CreditCard',module:'online_payment'}),   // D217 OPAY.3: the accountant's own area
    it('refunds','/accountant/refunds','রিফান্ড',{icon:'Receipt',module:'fees'}),
    it('expenses','/accountant/expenses','আয়-ব্যয়',{icon:'Receipt',module:'expenses'}),
    it('cashbook','/accountant/cashbook','ক্যাশবুক',{icon:'BookOpenCheck',module:'cashbook'}),
    it('teacher_payouts','/accountant/teacher-payouts','শিক্ষকের পারিশ্রমিক',{icon:'Banknote',module:'teacher_payouts'}),   // D223 TPO.2
    it('accounting','/accountant/accounting','হিসাব-খাতা',{icon:'Landmark',module:'accounting'}),
    it('donations','/accountant/donations','দান ও অনুদান',{icon:'HandHeart',module:'donations'}),
    it('payroll','/accountant/hr/payroll','বেতন প্রদান',{icon:'Banknote',module:'hr_payroll'}),
    it('hr-advances','/accountant/hr/advances','অগ্রিম',{icon:'Banknote',module:'hr_payroll'}),
    it('hr-adjustments','/accountant/hr/adjustments','সমন্বয়',{icon:'SlidersHorizontal',module:'hr_payroll'}),
    it('hr-revisions','/accountant/hr/revisions','ইনক্রিমেন্ট প্রস্তাব',{icon:'TrendingUp',module:'hr_payroll'}),
    it('inventory','/accountant/inventory','স্টোর',{icon:'Package',module:'inventory'}),
    it('ai','/accountant/ai','AI সহকারী',{icon:'MessageCircle',module:'ai_assistant'}),   // D166 AI-Q4: the help guide
    it('reports','/accountant/reports','রিপোর্ট',{icon:'BarChart3',module:'reports',primary:true}),
    it('analytics','/accountant/analytics','ফি বিশ্লেষণ',{icon:'LineChart',module:'analytics'}),   // D248 ANL.2
  ],
  content_writer: [
    it('dashboard','/writer/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard'}),
    it('questions','/writer/questions','প্রশ্ন',{icon:'FileText'}),
    it('finder','/writer/finder','প্রশ্ন খুঁজুন',{icon:'Search'}),
    it('imports','/writer/imports','JSON/TOON আমদানি',{icon:'Upload'}),
    it('concepts','/writer/concepts','কনসেপ্ট',{icon:'Sparkles'}),
    it('resources','/writer/resources','স্লাইড, বই ও PDF',{icon:'Folder'}),
    it('earnings','/writer/earnings','আয় ও টাকা তোলা',{icon:'Wallet'}),
    it('question-comments','/writer/comments','প্রশ্নের মন্তব্য',{icon:'MessageCircle'}),   // D389 QBL.4
    it('ai-reviews','/writer/ai-reviews','AI উত্তর যাচাই',{icon:'MessageCircle'}),   // D164 AI-P1.4
  ],
  content_moderator: [
    it('dashboard','/writer/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard'}),
    it('review','/writer/questions','প্রশ্ন যাচাই',{icon:'ClipboardCheck'}),
    it('finder','/writer/finder','প্রশ্ন খুঁজুন',{icon:'Search'}),
    it('review-concepts','/writer/concepts','কনসেপ্ট যাচাই',{icon:'Sparkles'}),
    it('review-resources','/writer/resources','স্লাইড, বই ও PDF যাচাই',{icon:'Folder'}),
    it('question-comments','/writer/comments','প্রশ্নের মন্তব্য',{icon:'MessageCircle'}),   // D389 QBL.4
    it('ai-reviews','/writer/ai-reviews','AI উত্তর যাচাই',{icon:'MessageCircle'}),   // D164 AI-P1.4
  ],
  super_admin: [
    it('dashboard','/super-admin/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard'}),
    it('institutions','/super-admin/institutions','প্রতিষ্ঠান',{icon:'Building2'}),
    it('branches','/super-admin/branches','প্রধান অফিস ও শাখা',{icon:'Building2', since: 'R3'}),   // D250 MB.3
    it('wallet-recharges','/super-admin/wallet-recharges','ওয়ালেট রিচার্জ',{icon:'Wallet', since: 'R3'}),   // D218 WAL.1
    it('online','/super-admin/online-payments','অনলাইন ফি পেমেন্ট', {icon:'CreditCard', since: 'R2' }),
    it('payouts','/super-admin/payout-accounts','Payout অ্যাকাউন্ট', {icon:'Landmark', since: 'R2' }),
    it('settlements','/super-admin/settlements','Settlement', {icon:'Handshake', since: 'R2' }),
    it('senders','/super-admin/sms-senders','SMS Sender ID', {icon:'MessageSquare', since: 'R2' }),
    it('domains','/super-admin/domains','কাস্টম ডোমেইন', {icon:'Globe', since: 'R2' }),
    it('presets','/super-admin/theme-presets','থিম প্রিসেট', {icon:'Palette', since: 'R2' }),
    it('support','/super-admin/support','সাপোর্ট টিকিট', {icon:'LifeBuoy', since: 'R1.1' }),
    it('coupons','/super-admin/coupons','কুপন', {icon:'Ticket', since: 'R5' }),
    it('exports','/super-admin/exports','প্রতিষ্ঠান export / backup / import', {icon:'Archive', since: 'R1.1' }),
    it('reports','/super-admin/reports','রিপোর্ট', {icon:'BarChart3', since: 'R5' }),
    it('qb-curriculum','/super-admin/qb/curriculum','প্রশ্নব্যাংক: পাঠ্যক্রম',{icon:'BookOpen'}),
    it('qb-writers','/super-admin/qb/writers','প্রশ্নব্যাংক: লেখক',{icon:'Users'}),
    it('qb-questions','/writer/questions','প্রশ্নব্যাংক: প্রশ্ন',{icon:'FileText'}),
    it('qb-finder','/writer/finder','প্রশ্নব্যাংক: প্রশ্ন খুঁজুন',{icon:'Search', since: 'R1'}),
    it('qb-imports','/writer/imports','প্রশ্নব্যাংক: JSON/TOON আমদানি',{icon:'Upload', since: 'R1'}),
    it('qb-updates','/super-admin/qb/updates','প্রশ্নব্যাংক: ফাইল থেকে হালনাগাদ',{icon:'Upload', since: 'R3'}),   // D391 QBUP.1
    it('qb-concepts','/writer/concepts','প্রশ্নব্যাংক: কনসেপ্ট',{icon:'Sparkles'}),
    it('qb-resources','/writer/resources','প্রশ্নব্যাংক: স্লাইড, বই ও PDF',{icon:'Folder'}),
    it('qb-pricing','/super-admin/qb/pricing','প্রশ্নব্যাংক: দাম ও নিয়ম',{icon:'Tags'}),
    it('qb-blueprints','/super-admin/qb/blueprints','প্রশ্নব্যাংক: ব্লুপ্রিন্ট',{icon:'ListChecks', since: 'R1'}),
    it('qb-quizzes','/super-admin/qb/quizzes','প্রশ্নব্যাংক: কুইজ ও প্যাকেজ',{icon:'ClipboardCheck'}),
    it('qb-withdrawals','/super-admin/qb/withdrawals','প্রশ্নব্যাংক: লেখকের টাকা তোলা',{icon:'Wallet'}),
    it('qb-exam-batches','/super-admin/qb/exam-batches','প্রশ্নব্যাংক: পরীক্ষা-ব্যাচ (SSC/HSC)',{icon:'CalendarCheck', since: 'R1'}),   // D165 ST.2
    it('qb-student-sources','/super-admin/qb/student-sources','প্রশ্নব্যাংক: শিক্ষার্থী যে উৎসের প্রশ্ন দেখবে',{icon:'ListChecks', since: 'R3'}),   // D382 QBSRC.2
    it('ai-help','/super-admin/ai-help','AI সহকারী: নির্দেশনা',{icon:'LifeBuoy', since: 'R1'}),   // D166 AI-Q4 part 2
    it('ai-platform','/super-admin/ai','AI সহকারী: সেটিং ও রিপোর্ট',{icon:'Sparkles', since: 'R1'}),   // D164 AI-P1.5
    it('subscriptions','/super-admin/subscriptions','সাবস্ক্রিপশন',{icon:'CreditCard', since: 'R3'}),   // D187 SUB.3
    it('module-prices','/super-admin/module-prices','মডিউলের মূল্য',{icon:'Tags', since: 'R3'}),
    it('online-quiz-fees','/super-admin/online-quiz-fees','অনলাইন পরীক্ষার ক্যামেরা-ফি',{icon:'Video', since: 'R3'}),   // D247 OQZ.2
    it('coupons','/super-admin/coupons','কুপন',{icon:'Ticket', since: 'R3'}),
    it('settings','/super-admin/settings','সেটিংস',{icon:'Settings'}),
  ],
}
```
`buildNav()` (`docs/THEMING.md`) এটি পড়ে: `module` → `modules.includes()`, `feature` → `plan.features[...]` (module নয়, কারণ `custom_subdomain` একটি flag), `roleNeeds` → `config.roles` অনুযায়ী (private_batch-এ `teacher` role নেই), `hideWhen(settings)`। কোনো menu item-এর path-এর জন্য page না থাকলে Phase-এর Done When-এ ধরা পড়ে ("প্রতিটি role দিয়ে প্রতিটি menu item খোলে")।





### Role x module x page (D285 (5), MNU.1)
Generated from the menu above. A page whose module the institution has not bought (or switched off) is hidden from the menu and its API answers `403 module_disabled` (`402 module_read_only` for writes after the trial or grace); `students`/`enrollments` pages bill as `student_reg` (D285 (1)). `-` = no module key (always shown, or hidden by `since` / role rules).

| Role | Group | Page | Path | Module |
|---|---|---|---|---|
| admin | - | ড্যাশবোর্ড | `/admin/dashboard` | - |
| admin | - | আমার প্রোফাইল | `/admin/profile` | - |
| admin | নিবন্ধন | ছাত্রছাত্রী | `/admin/students` | `students` |
| admin | নিবন্ধন | শিক্ষক | `/admin/teachers` | - |
| admin | নিবন্ধন | ভর্তি-আবেদন | `/admin/leads` | `leads` |
| admin | নিবন্ধন | ভর্তি-চক্র (পরীক্ষা/তালিকা/লটারি) | `/admin/admission` | `admission_cycle` |
| admin | নিবন্ধন | আইডি কার্ড | `/admin/students/id-cards` | `id_cards` |
| admin | নিবন্ধন | সনদ | `/admin/certificates` | `certificates` |
| admin | নিবন্ধন | প্রাক্তন শিক্ষার্থী | `/admin/alumni` | `alumni` |
| admin | উপস্থিতি | উপস্থিতি | `/admin/attendance` | `attendance` |
| admin | উপস্থিতি | Period হাজিরা | `/admin/attendance/periods` | `period_attendance` |
| admin | উপস্থিতি | ছাত্রের ছুটি | `/admin/leave/students` | `student_leave` |
| admin | উপস্থিতি | উপস্থিতি-ডিভাইস (RFID/QR) | `/admin/devices` | `attendance_devices` |
| admin | ক্লাস ও পাঠদান | {programs} | `/admin/academic/programs` | - |
| admin | ক্লাস ও পাঠদান | {batches} | `/admin/batches` | `enrollments` |
| admin | ক্লাস ও পাঠদান | বিষয় | `/admin/academic/subjects` | - |
| admin | ক্লাস ও পাঠদান | রুটিন | `/admin/academic/routine` | `routine` |
| admin | ক্লাস ও পাঠদান | বদলি শিক্ষক | `/admin/academic/substitutions` | `substitution` |
| admin | ক্লাস ও পাঠদান | একাডেমিক ক্যালেন্ডার | `/admin/academic/calendar` | `academic_calendar` |
| admin | ক্লাস ও পাঠদান | সিলেবাস ও পাঠ-পরিকল্পনা | `/admin/academic/syllabus` | `syllabus` |
| admin | ক্লাস ও পাঠদান | হোমওয়ার্ক | `/admin/homework` | `homework` |
| admin | ক্লাস ও পাঠদান | অনলাইন ক্লাস | `/admin/online-class` | `online_class` |
| admin | ক্লাস ও পাঠদান | প্রমোশন ও TC | `/admin/academic/promotion` | `promotion_tc` |
| admin | পরীক্ষা ও ফলাফল | ফলাফল | `/admin/exams/results` | `exams` |
| admin | পরীক্ষা ও ফলাফল | পরীক্ষা ও ফলাফল | `/admin/exams` | `exams` |
| admin | পরীক্ষা ও ফলাফল | প্রশ্নব্যাংক | `/admin/question-bank` | `question_bank` |
| admin | পরীক্ষা ও ফলাফল | AI সহকারী | `/admin/ai` | `ai_assistant` |
| admin | পরীক্ষা ও ফলাফল | প্রশ্নপত্র | `/admin/question-bank/papers` | `question_bank` |
| admin | পরীক্ষা ও ফলাফল | শিক্ষা-উপকরণ | `/admin/study-materials` | `question_bank` |
| admin | পরীক্ষা ও ফলাফল | প্রশ্নব্যাংকের খরচ | `/admin/question-bank/spending` | `question_bank` |
| admin | পরীক্ষা ও ফলাফল | প্রবেশপত্র | `/admin/exams/admit-cards` | `admit_card` |
| admin | পরীক্ষা ও ফলাফল | মেধা তালিকা | `/admin/exams/merit-list` | `merit_list` |
| admin | পরীক্ষা ও ফলাফল | ফাইনাল ফলাফল ও Tabulation | `/admin/exams/result-sheets` | `result_sheets` |
| admin | পরীক্ষা ও ফলাফল | অনলাইন পরীক্ষা | `/admin/quiz` | `online_quiz` |
| admin | ফি ও হিসাব | ফি আদায় | `/admin/fees/collect` | `fees` |
| admin | ফি ও হিসাব | বকেয়া | `/admin/fees/dues` | `fees` |
| admin | ফি ও হিসাব | কিস্তি | `/admin/fees/installments` | `fee_installment` |
| admin | ফি ও হিসাব | ফি-র খাত | `/admin/fees/categories` | `fees` |
| admin | ফি ও হিসাব | ছাড় ও মওকুফ | `/admin/fees/waivers` | `fees` |
| admin | ফি ও হিসাব | অনলাইন পেমেন্ট | `/admin/payments` | `online_payment` |
| admin | ফি ও হিসাব | রিফান্ড | `/admin/fees/refunds` | `fees` |
| admin | ফি ও হিসাব | বৃত্তি | `/admin/scholarships` | `scholarships` |
| admin | ফি ও হিসাব | আয়-ব্যয় | `/admin/expenses` | `expenses` |
| admin | ফি ও হিসাব | ক্যাশবুক | `/admin/fees/cashbook` | `cashbook` |
| admin | ফি ও হিসাব | শিক্ষকের পারিশ্রমিক | `/admin/teacher-payouts` | `teacher_payouts` |
| admin | ফি ও হিসাব | শিক্ষক পেমেন্ট | `/admin/teacher-payouts` | `teacher_payouts` |
| admin | ফি ও হিসাব | ভাউচার | `/admin/accounting/vouchers` | `accounting` |
| admin | ফি ও হিসাব | অ্যাকাউন্ট-চার্ট | `/admin/accounting/accounts` | `accounting` |
| admin | ফি ও হিসাব | বাজেট | `/admin/accounting/budgets` | `accounting` |
| admin | ফি ও হিসাব | ব্যাংক মিলান | `/admin/accounting/bank` | `accounting` |
| admin | ফি ও হিসাব | হিসাব-রিপোর্ট | `/admin/accounting/reports` | `accounting` |
| admin | যোগাযোগ | নোটিশ | `/admin/notices` | `notices` |
| admin | যোগাযোগ | অফিসিয়াল চিঠি | `/admin/letters` | `notices` |
| admin | যোগাযোগ | SMS | `/admin/sms` | `sms` |
| admin | যোগাযোগ | SMS টেমপ্লেট | `/admin/sms/templates` | `sms` |
| admin | যোগাযোগ | SMS ক্যাম্পেইন | `/admin/sms/campaigns` | `sms` |
| admin | যোগাযোগ | জরুরি বার্তা | `/admin/sms/emergency` | `sms` |
| admin | যোগাযোগ | অভিভাবক সভা | `/admin/meetings` | `parent_meeting` |
| admin | যোগাযোগ | ইভেন্ট | `/admin/events` | `events` |
| admin | কর্মচারী ও বেতন | কর্মকর্তা অ্যাকাউন্ট | `/admin/staff` | - |
| admin | কর্মচারী ও বেতন | বিভাগ ও দায়িত্ব | `/admin/departments` | - |
| admin | কর্মচারী ও বেতন | ব্যক্তির দায়িত্ব | `/admin/access` | - |
| admin | কর্মচারী ও বেতন | অ্যাডমিন হস্তান্তর | `/admin/handover` | - |
| admin | কর্মচারী ও বেতন | বিভাগ-মোড | `/admin/staff-mode` | - |
| admin | কর্মচারী ও বেতন | কর্মচারী | `/admin/hr/staff` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | বেতন-উপাদান | `/admin/hr/salary-components` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | ইনক্রিমেন্ট ও পরিবর্তন | `/admin/hr/revisions` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | বাৎসরিক ইনক্রিমেন্ট | `/admin/hr/increments` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | বোনাস | `/admin/hr/bonus` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | সমন্বয় (জরিমানা/ওভারটাইম) | `/admin/hr/adjustments` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | অগ্রিম ও ঋণ | `/admin/hr/advances` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | বেতন প্রদান (Payroll) | `/admin/hr/payroll` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | ভবিষ্যৎ তহবিল | `/admin/hr/pf` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | ছুটি | `/admin/hr/leave` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | শিক্ষক-কর্মচারী উপস্থিতি | `/admin/hr/attendance` | `teacher_attendance` |
| admin | কর্মচারী ও বেতন | বেতন-রিপোর্ট | `/admin/hr/reports` | `hr_payroll` |
| admin | কর্মচারী ও বেতন | শিক্ষক-প্রশিক্ষণ (CPD) | `/admin/hr/training` | `cpd` |
| admin | ক্যাম্পাস | লাইব্রেরি | `/admin/library` | `library` |
| admin | ক্যাম্পাস | পরিবহন | `/admin/transport` | `transport` |
| admin | ক্যাম্পাস | বাস ট্র্যাকিং (লাইভ) | `/admin/transport/live` | `gps` |
| admin | ক্যাম্পাস | হোস্টেল | `/admin/hostel` | `hostel` |
| admin | ক্যাম্পাস | স্টোর / ইনভেন্টরি | `/admin/inventory` | `inventory` |
| admin | ক্যাম্পাস | ভিজিটর | `/admin/visitors` | `visitors` |
| admin | বিশেষ | হিফজ | `/admin/hifz` | `hifz` |
| admin | বিশেষ | আচরণ | `/admin/behavior` | `behavior` |
| admin | বিশেষ | স্বাস্থ্য | `/admin/health` | `health` |
| admin | বিশেষ | সহায়তা প্রয়োজন (ছাত্র-সতর্কতা) | `/admin/risk` | `risk_alerts` |
| admin | বিশেষ | দাতা | `/admin/donations/donors` | `donations` |
| admin | বিশেষ | তহবিল | `/admin/donations/funds` | `donations` |
| admin | বিশেষ | প্রচারণা | `/admin/donations/campaigns` | `donations` |
| admin | বিশেষ | দান ও রসিদ | `/admin/donations` | `donations` |
| admin | বিশেষ | বিশ্লেষণ | `/admin/analytics` | `analytics` |
| admin | বিশেষ | AI নির্দেশনা | `/admin/ai-help` | `ai_assistant` |
| admin | - | রিপোর্ট | `/admin/reports` | `reports` |
| admin | সেটিংস | সাধারণ | `/admin/settings/general` | - |
| admin | সেটিংস | শাখা/ক্যাম্পাস | `/admin/settings/branches` | `multi_branch` |
| admin | সেটিংস | থিম ও চেহারা | `/admin/settings/appearance` | - |
| admin | সেটিংস | ওয়েবসাইট | `/admin/settings/website` | `public_site` |
| admin | সেটিংস | ডোমেইন | `/admin/settings/domain` | - |
| admin | সেটিংস | পেমেন্ট সেটআপ | `/admin/settings/payments` | `online_payment` |
| admin | সেটিংস | SMS Sender ID | `/admin/settings/sms` | - |
| admin | সেটিংস | স্মারক নম্বর | `/admin/settings/memo` | - |
| admin | সেটিংস | মাদ্রাসা সেটিংস | `/admin/settings/madrasa` | - |
| admin | সেটিংস | স্মারক রেজিস্টার | `/admin/memo-register` | - |
| admin | সেটিংস | শব্দ-কোষ | `/admin/settings/terminology` | - |
| admin | সেটিংস | ডেটা আমদানি (পুরনো সিস্টেম থেকে) | `/admin/settings/imports` | `data_migration` |
| admin | সেটিংস | এক্সপোর্ট / ব্যাকআপ | `/admin/settings/exports` | - |
| admin | সেটিংস | সাপোর্ট | `/admin/support` | `support` |
| admin | সেটিংস | সাবস্ক্রিপশন | `/admin/subscription` | - |
| admin | সেটিংস | ওয়ালেট | `/admin/wallet` | - |
| institution_staff | - | আমার বিভাগ | `/staff/departments` | - |
| institution_staff | - | আমার তথ্য | `/staff/profile` | - |
| institution_staff | - | ছাত্রছাত্রী | `/staff/students` | `students` |
| institution_staff | - | ভর্তি-আবেদন | `/staff/leads` | `leads` |
| institution_staff | - | ভর্তির রেফারেল | `/staff/referrals` | `leads` |
| institution_staff | - | কার্ড ও যন্ত্রের ID | `/staff/device-cards` | `attendance_devices` |
| institution_staff | - | প্রাক্তন শিক্ষার্থী | `/staff/alumni` | `alumni` |
| institution_staff | - | উপস্থিতি | `/staff/attendance` | `attendance` |
| institution_staff | - | বদলি শিক্ষক | `/staff/substitutions` | `substitution` |
| institution_staff | - | পাঠ-পরিকল্পনা | `/staff/lesson-plans` | `syllabus` |
| institution_staff | - | অনলাইন ক্লাস | `/staff/online-class` | `online_class` |
| institution_staff | - | অনলাইন পরীক্ষা | `/staff/quiz` | `online_quiz` |
| institution_staff | - | ফি আদায় | `/staff/fees/collect` | `fees` |
| institution_staff | - | ছাড় ও মওকুফ | `/staff/fees/waivers` | `fees` |
| institution_staff | - | বৃত্তি | `/staff/scholarships` | `scholarships` |
| institution_staff | - | ইভেন্ট | `/staff/events` | `events` |
| institution_staff | - | অভিভাবক সভা | `/staff/meetings` | `parent_meeting` |
| institution_staff | - | শিক্ষক-প্রশিক্ষণ (CPD) | `/staff/training` | `cpd` |
| institution_staff | - | লাইব্রেরি | `/staff/library` | `library` |
| institution_staff | - | পরিবহন | `/staff/transport` | `transport` |
| institution_staff | - | হোস্টেল | `/staff/hostel` | `hostel` |
| institution_staff | - | দর্শনার্থী-খাতা | `/staff/visitors` | `visitors` |
| institution_staff | - | আচরণ-লগ | `/staff/behavior` | `behavior` |
| institution_staff | - | স্বাস্থ্য-রেকর্ড | `/staff/health` | `health` |
| institution_staff | - | AI সহকারী | `/staff/ai` | `ai_assistant` |
| teacher | - | ড্যাশবোর্ড | `/teacher/dashboard` | - |
| teacher | - | আমার প্রোফাইল | `/teacher/profile` | - |
| teacher | - | ওয়ালেট (শুধু নিজে অ্যাকাউন্ট খোলা শিক্ষক, D390 TCH.1; তাঁর মেনুতে আর থাকে প্রশ্নব্যাংক, প্রশ্নপত্র ও প্রোফাইল, TCH.2) | `/teacher/wallet` | - |
| teacher | - | ছাত্রছাত্রী | `/teacher/students` | `students` |
| teacher | - | ভর্তির রেফারেল | `/teacher/referrals` | `leads` |
| teacher | - | উপস্থিতি | `/teacher/attendance` | `attendance` |
| teacher | - | আমার period | `/teacher/periods` | `period_attendance` |
| teacher | - | ছাত্রের ছুটি | `/teacher/leave/students` | `student_leave` |
| teacher | - | কার্ড ও যন্ত্রের ID | `/teacher/device-cards` | `attendance_devices` |
| teacher | - | {batches} | `/teacher/batches` | - |
| teacher | - | রুটিন | `/teacher/routine` | `routine` |
| teacher | - | একাডেমিক ক্যালেন্ডার | `/teacher/calendar` | `academic_calendar` |
| teacher | - | হোমওয়ার্ক | `/teacher/homework` | `homework` |
| teacher | - | সিলেবাস-অগ্রগতি | `/teacher/syllabus` | `syllabus` |
| teacher | - | অনলাইন ক্লাস | `/teacher/online-class` | `online_class` |
| teacher | - | শিক্ষা-উপকরণ | `/teacher/materials` | - |
| teacher | - | বদলি ক্লাস | `/teacher/substitutions` | `substitution` |
| teacher | পরীক্ষা | নম্বর এন্ট্রি | `/teacher/marks` | `exams` |
| teacher | পরীক্ষা | প্রশ্নব্যাংক | `/teacher/question-bank` | `question_bank` |
| teacher | পরীক্ষা | AI সহকারী | `/teacher/ai` | `ai_assistant` |
| teacher | পরীক্ষা | প্রশ্নপত্র | `/teacher/question-bank/papers` | `question_bank` |
| teacher | - | অনলাইন পরীক্ষা | `/teacher/quiz` | `online_quiz` |
| teacher | - | বার্তা | `/teacher/messages` | - |
| teacher | - | নোটিশ | `/notices` | `notices` |
| teacher | - | অভিভাবক সভা | `/teacher/meetings` | `parent_meeting` |
| teacher | - | আমার বেতন | `/teacher/salary` | `hr_payroll` |
| teacher | - | ছুটি | `/teacher/leave` | `hr_payroll` |
| teacher | - | আমার পারিশ্রমিক | `/teacher/payouts` | `teacher_payouts` |
| teacher | - | আমার প্রশিক্ষণ | `/teacher/training` | `cpd` |
| teacher | - | লাইব্রেরি জরিমানা | `/accountant/library` | `library` |
| teacher | - | হিফজ | `/teacher/hifz` | `hifz` |
| teacher | - | আচরণ-লগ | `/teacher/behavior` | `behavior` |
| teacher | - | শিক্ষার্থীর জরুরি স্বাস্থ্য-তথ্য | `/teacher/health` | `health` |
| teacher | - | সহায়তা প্রয়োজন | `/teacher/risk` | `risk_alerts` |
| teacher | - | বিশ্লেষণ | `/teacher/analytics` | `analytics` |
| student | - | ড্যাশবোর্ড | `/student/dashboard` | - |
| student | - | আমার শ্রেণি | `/student/my-class` | `question_bank` |
| student | - | উপস্থিতি | `/student/attendance` | `attendance` |
| student | - | রুটিন | `/student/routine` | `routine` |
| student | - | একাডেমিক ক্যালেন্ডার | `/student/calendar` | `academic_calendar` |
| student | - | হোমওয়ার্ক | `/student/homework` | `homework` |
| student | - | সিলেবাস | `/student/syllabus` | `syllabus` |
| student | - | অনলাইন ক্লাস | `/student/online-class` | `online_class` |
| student | - | শিক্ষা-উপকরণ | `/student/materials` | - |
| student | - | ফলাফল | `/student/results` | `exams` |
| student | - | প্রশ্নব্যাংক | `/student/question-bank` | `question_bank` |
| student | - | কুইজ | `/student/quizzes` | `quiz` |
| student | - | প্র্যাক্টিস | `/student/practice` | `question_bank` |
| student | - | আমার ভুলগুলো | `/student/mistakes` | `question_bank` |
| student | - | অনলাইন পরীক্ষা | `/student/quiz` | `online_quiz` |
| student | - | AI সহকারী | `/student/ai` | `ai_assistant` |
| student | - | ফি | `/student/fees` | `fees` |
| student | - | ওয়ালেট | `/student/wallet` | - |
| student | - | বৃত্তি | `/student/scholarships` | `scholarships` |
| student | - | পুরস্কার | `/student/awards` | `events` |
| student | - | নোটিশ | `/notices` | `notices` |
| student | - | লাইব্রেরি | `/student/library` | `library` |
| student | - | পরিবহন | `/student/transport` | `transport` |
| student | - | হোস্টেল | `/student/hostel` | `hostel` |
| student | - | বিশ্লেষণ | `/student/analytics` | `analytics` |
| parent | - | ড্যাশবোর্ড | `/parent/dashboard` | - |
| parent | - | উপস্থিতি | `/parent/attendance` | `attendance` |
| parent | - | ছুটির আবেদন | `/parent/leave` | `student_leave` |
| parent | - | হোমওয়ার্ক | `/parent/homework` | `homework` |
| parent | - | একাডেমিক ক্যালেন্ডার | `/parent/calendar` | `academic_calendar` |
| parent | - | সিলেবাস | `/parent/syllabus` | `syllabus` |
| parent | - | অনলাইন ক্লাস | `/parent/online-class` | `online_class` |
| parent | - | ফলাফল | `/parent/results` | `exams` |
| parent | - | অনলাইন পরীক্ষা | `/parent/quiz` | `online_quiz` |
| parent | - | AI সহকারী | `/parent/ai` | `ai_assistant` |
| parent | - | ফি ও পেমেন্ট | `/parent/fees` | `fees` |
| parent | - | বৃত্তি | `/parent/child/scholarships` | `scholarships` |
| parent | - | পুরস্কার | `/parent/child/awards` | `events` |
| parent | - | বার্তা | `/parent/messages` | - |
| parent | - | মতামত দিন | `/parent/testimonial` | `public_site` |
| parent | - | নোটিশ | `/notices` | `notices` |
| parent | - | সভা | `/parent/meetings` | `parent_meeting` |
| parent | - | লাইব্রেরি | `/parent/library` | `library` |
| parent | - | পরিবহন | `/parent/transport` | `transport` |
| parent | - | হোস্টেল | `/parent/hostel` | `hostel` |
| parent | - | হিফজ | `/parent/hifz` | `hifz` |
| parent | - | আচরণ | `/parent/child/behavior` | `behavior` |
| parent | - | স্বাস্থ্য | `/parent/child/health` | `health` |
| parent | - | বিশ্লেষণ | `/parent/analytics` | `analytics` |
| accountant | - | ড্যাশবোর্ড | `/accountant/dashboard` | - |
| accountant | - | ভর্তির আবেদন-ফি | `/accountant/admission` | `admission_cycle` |
| accountant | - | ফি আদায় | `/accountant/fees/collect` | `fees` |
| accountant | - | বকেয়া | `/accountant/fees/dues` | `fees` |
| accountant | - | ছাড় ও মওকুফ | `/accountant/fees/waivers` | `fees` |
| accountant | - | কিস্তি | `/accountant/fees/installments` | `fee_installment` |
| accountant | - | অনলাইন পেমেন্ট | `/accountant/payments` | `online_payment` |
| accountant | - | রিফান্ড | `/accountant/refunds` | `fees` |
| accountant | - | আয়-ব্যয় | `/accountant/expenses` | `expenses` |
| accountant | - | ক্যাশবুক | `/accountant/cashbook` | `cashbook` |
| accountant | - | শিক্ষকের পারিশ্রমিক | `/accountant/teacher-payouts` | `teacher_payouts` |
| accountant | - | হিসাব-খাতা | `/accountant/accounting` | `accounting` |
| accountant | - | দান ও অনুদান | `/accountant/donations` | `donations` |
| accountant | - | বেতন প্রদান | `/accountant/hr/payroll` | `hr_payroll` |
| accountant | - | অগ্রিম | `/accountant/hr/advances` | `hr_payroll` |
| accountant | - | সমন্বয় | `/accountant/hr/adjustments` | `hr_payroll` |
| accountant | - | ইনক্রিমেন্ট প্রস্তাব | `/accountant/hr/revisions` | `hr_payroll` |
| accountant | - | স্টোর | `/accountant/inventory` | `inventory` |
| accountant | - | AI সহকারী | `/accountant/ai` | `ai_assistant` |
| accountant | - | রিপোর্ট | `/accountant/reports` | `reports` |
| accountant | - | ফি বিশ্লেষণ | `/accountant/analytics` | `analytics` |
| content_writer | - | ড্যাশবোর্ড | `/writer/dashboard` | - |
| content_writer | - | প্রশ্ন | `/writer/questions` | - |
| content_writer | - | প্রশ্ন খুঁজুন | `/writer/finder` | - |
| content_writer | - | JSON/TOON আমদানি | `/writer/imports` | - |
| content_writer | - | কনসেপ্ট | `/writer/concepts` | - |
| content_writer | - | স্লাইড, বই ও PDF | `/writer/resources` | - |
| content_writer | - | আয় ও টাকা তোলা | `/writer/earnings` | - |
| content_writer | - | প্রশ্নের মন্তব্য | `/writer/comments` | - |
| content_writer | - | AI উত্তর যাচাই | `/writer/ai-reviews` | - |
| content_moderator | - | ড্যাশবোর্ড | `/writer/dashboard` | - |
| content_moderator | - | প্রশ্ন যাচাই | `/writer/questions` | - |
| content_moderator | - | প্রশ্ন খুঁজুন | `/writer/finder` | - |
| content_moderator | - | কনসেপ্ট যাচাই | `/writer/concepts` | - |
| content_moderator | - | স্লাইড, বই ও PDF যাচাই | `/writer/resources` | - |
| content_moderator | - | প্রশ্নের মন্তব্য | `/writer/comments` | - |
| content_moderator | - | AI উত্তর যাচাই | `/writer/ai-reviews` | - |
| super_admin | - | ড্যাশবোর্ড | `/super-admin/dashboard` | - |
| super_admin | - | প্রতিষ্ঠান | `/super-admin/institutions` | - |
| super_admin | - | প্রধান অফিস ও শাখা | `/super-admin/branches` | - |
| super_admin | - | ওয়ালেট রিচার্জ | `/super-admin/wallet-recharges` | - |
| super_admin | - | অনলাইন ফি পেমেন্ট | `/super-admin/online-payments` | - |
| super_admin | - | Payout অ্যাকাউন্ট | `/super-admin/payout-accounts` | - |
| super_admin | - | Settlement | `/super-admin/settlements` | - |
| super_admin | - | SMS Sender ID | `/super-admin/sms-senders` | - |
| super_admin | - | কাস্টম ডোমেইন | `/super-admin/domains` | - |
| super_admin | - | থিম প্রিসেট | `/super-admin/theme-presets` | - |
| super_admin | - | সাপোর্ট টিকিট | `/super-admin/support` | - |
| super_admin | - | কুপন | `/super-admin/coupons` | - |
| super_admin | - | প্রতিষ্ঠান export / backup / import | `/super-admin/exports` | - |
| super_admin | - | রিপোর্ট | `/super-admin/reports` | - |
| super_admin | - | প্রশ্নব্যাংক: পাঠ্যক্রম | `/super-admin/qb/curriculum` | - |
| super_admin | - | প্রশ্নব্যাংক: লেখক | `/super-admin/qb/writers` | - |
| super_admin | - | প্রশ্নব্যাংক: প্রশ্ন | `/writer/questions` | - |
| super_admin | - | প্রশ্নব্যাংক: প্রশ্ন খুঁজুন | `/writer/finder` | - |
| super_admin | - | প্রশ্নব্যাংক: JSON/TOON আমদানি | `/writer/imports` | - |
| super_admin | - | প্রশ্নব্যাংক: ফাইল থেকে হালনাগাদ | `/super-admin/qb/updates` | - |
| super_admin | - | প্রশ্নব্যাংক: কনসেপ্ট | `/writer/concepts` | - |
| super_admin | - | প্রশ্নব্যাংক: স্লাইড, বই ও PDF | `/writer/resources` | - |
| super_admin | - | প্রশ্নব্যাংক: দাম ও নিয়ম | `/super-admin/qb/pricing` | - |
| super_admin | - | প্রশ্নব্যাংক: ব্লুপ্রিন্ট | `/super-admin/qb/blueprints` | - |
| super_admin | - | প্রশ্নব্যাংক: কুইজ ও প্যাকেজ | `/super-admin/qb/quizzes` | - |
| super_admin | - | প্রশ্নব্যাংক: লেখকের টাকা তোলা | `/super-admin/qb/withdrawals` | - |
| super_admin | - | প্রশ্নব্যাংক: পরীক্ষা-ব্যাচ (SSC/HSC) | `/super-admin/qb/exam-batches` | - |
| super_admin | - | প্রশ্নব্যাংক: শিক্ষার্থী যে উৎসের প্রশ্ন দেখবে | `/super-admin/qb/student-sources` | - |
| super_admin | - | AI সহকারী: নির্দেশনা | `/super-admin/ai-help` | - |
| super_admin | - | AI সহকারী: সেটিং ও রিপোর্ট | `/super-admin/ai` | - |
| super_admin | - | সাবস্ক্রিপশন | `/super-admin/subscriptions` | - |
| super_admin | - | মডিউলের মূল্য | `/super-admin/module-prices` | - |
| super_admin | - | অনলাইন পরীক্ষার ক্যামেরা-ফি | `/super-admin/online-quiz-fees` | - |
| super_admin | - | কুপন | `/super-admin/coupons` | - |
| super_admin | - | সেটিংস | `/super-admin/settings` | - |

## Password Policy (Revision 7 — role-ভিত্তিক)
আগের নিয়ম ("বড় হাত + সংখ্যা + বিশেষ চিহ্ন" সবার জন্য) ১০ বছরের ছাত্র ও গ্রামের অভিভাবকের জন্য অব্যবহার্য এবং বাস্তবে "Abcd@1234"-এর মতো অনুমেয় পাসওয়ার্ড তৈরি করে। এখন দৈর্ঘ্য-প্রধান, আর যে ভূমিকার ক্ষতি বেশি তার নিয়ম কড়া:
| Role | ন্যূনতম | বাড়তি নিয়ম |
|---|---|---|
| super_admin | ১২ অক্ষর | অক্ষর+সংখ্যা; 2FA **বাধ্যতামূলক** |
| admin, accountant | ১০ অক্ষর | অক্ষর+সংখ্যা; 2FA প্রস্তাবিত (Pro+ `two_factor`) |
| teacher | ৮ অক্ষর | অক্ষর+সংখ্যা |
| student, parent | ৬ অক্ষর | অক্ষর বা সংখ্যা; |
সবার জন্য: ব্যবহারকারীর নাম/ফোন/ইমেইল/`username`/Student ID-এর সমান বা তা ধারণকারী নয়; সাধারণ তালিকার (`123456`, `password`, `qwerty`, ফোন-নম্বরের অংশ …) ~১০০০ প্রবেশ সংবলিত `storage/app/common-passwords.txt`-এ নেই। ঐচ্ছিক `PASSWORD_CHECK_BREACHED=false` (true করলে Laravel-এর `uncompromised()` — বাইরের k-anonymity API ডাকে, তাই default বন্ধ)। বিশেষ-চিহ্ন বাধ্যতামূলক নয়।

**শিক্ষার্থীর প্রথম পাসওয়ার্ড (D381, STPW.1):** Student ID নয়; সিস্টেম ৮ অঙ্কের এলোমেলো পাসওয়ার্ড বানায়, প্রথম লগইনে বদলানো বাধ্যতামূলক নয়। শিক্ষার্থী নিজে না বদলানো পর্যন্ত তা `users.issued_password`-এ এনক্রিপ্ট করে রাখা থাকে; শিক্ষার্থীকে সম্পাদনা করতে পারেন এমন ব্যক্তি (অ্যাডমিন, "সম্পাদনা" টিক পাওয়া ব্যক্তি, অনুমতি পাওয়া কর্মী, নিজের শ্রেণির শিক্ষক) `POST /students/{id}/password/show` দিয়ে দেখেন, `POST /students/{id}/password` দিয়ে নতুন বানান। নিজে বদলালে ঘরটি খালি হয়।

```php
// app/Rules/PolicyPassword.php (used by ChangePasswordRequest, ResetPasswordRequest, user-create requests)
public function __construct(private User|string $roleOrUser) {}
public function passes($attr, $value): bool
{
    $role = is_string($this->roleOrUser) ? $this->roleOrUser : $this->roleOrUser->role;
    [$min, $needs] = match ($role) {
        'super_admin' => [12, 'both'], 'admin', 'accountant' => [10, 'both'], 'teacher' => [8, 'both'], default => [6, 'any'],
    };
    if (mb_strlen($value) < $min) return false;
    if ($needs === 'both' && !(preg_match('/\p{L}/u', $value) && preg_match('/\d/', $value))) return false;
    $lower = mb_strtolower($value);
    foreach (array_filter([$user->name ?? null, $user->phone ?? null, $user->email ?? null, $user->username ?? null]) as $bad) {
        if (mb_strlen($bad) >= 4 && str_contains($lower, mb_strtolower($bad))) return false;
    }
    return !in_array($lower, $this->commonPasswords(), true);          // cached file read
}
// Default password = Student ID: allowed ONLY with must_change_password = 1 (forced change on first login, `docs/AUTHORIZATION.md` "First Login Password Change")
```
Student/parent-এর জন্য ছোট পাসওয়ার্ডের ঝুঁকি কমাতে আছে: লকআউট (নিচে), IP-ভিত্তিক rate limit, এবং তাদের ডেটা সীমিত (নিজের/সন্তানের)।

## Login Attempt Lockout (Revision 7)
আগের কোড `User::where('email', …)` ধরত (শুধু ইমেইল, tenant ছাড়া — একই ইমেইল দুই প্রতিষ্ঠানে থাকতে পারে, এবং ফোন/Student ID-তে লগইন চলত না) ও লক হলে ভিন্ন বার্তা দিত (অ্যাকাউন্ট আছে কি না ফাঁস)। এখন: identifier-ভিত্তিক, tenant-সীমিত, একই বার্তা।
```php
// LoginController::login (identifier resolution as in "Login Identifier (Revision 6)")
$user = $this->findUser($request->input('login'));            // User::inTenant() on a tenant host, User::platform() on the central host

$generic = ['error' => 'invalid_credentials', 'message' => 'লগইন তথ্য ভুল, অথবা অ্যাকাউন্ট সাময়িকভাবে বন্ধ। কিছুক্ষণ পরে চেষ্টা করুন।'];

if ($user?->locked_until && now()->lt($user->locked_until)) return response()->json($generic, 401);   // same answer as a wrong password

if (!$user || !Hash::check($request->input('password'), $user->password) || !$user->is_active) {
    Hash::check($request->input('password'), $this->dummyHash);     // constant-time-ish: same work whether or not the user exists
    if ($user) {
        $user->increment('failed_login_attempts');
        if ($user->failed_login_attempts >= 5) {                    // 5 wrong -> 30 minutes
            $user->update(['locked_until' => now()->addMinutes(30)]);
            app(TokenService::class)->revokeAll($user);
            AuditLog::record('auth.locked', $user);
        }
    }
    return response()->json($generic, 401);
}

$user->update(['failed_login_attempts' => 0, 'locked_until' => null, 'last_login_at' => now()]);
// 2FA / must_change_password branches as in the sections above, then:
return response()->json(['token' => app(TokenService::class)->issue($user, $request), 'user' => new UserResource($user)]);
```
- সঙ্গে IP+identifier throttle `throttle:login` (৫/মিনিট) — লকআউটের আগেই বাইরে থেকে ধীর করে।
- **লকআউট দিয়ে অন্যকে আটকে দেওয়ার (DoS) ঝুঁকি আছে:** আক্রমণকারী ৫ বার ভুল দিয়ে যে কারও অ্যাকাউন্ট ৩০ মিনিট বন্ধ করতে পারে। সীমিত করা: ৩০ মিনিট (বেশি নয়), IP throttle, Admin-এর `unlock`, এবং 2FA/Password reset (OTP) তখনও খোলা।
- লগইন ব্যর্থতার সংখ্যা/lock `audit_logs`-এ (`auth.failed` ব্যাচ আকারে নয়, শুধু `auth.locked`); ব্যর্থ পাসওয়ার্ড কখনো log-এ নয়।

## Two-Factor Authentication (Optional — Phase 3+)
```php
// SMS OTP via SSL Wireless
// In users table: two_factor_enabled TINYINT(1) DEFAULT 0

// If 2FA is enabled after login:
// 1. Generate OTP → send SMS
// 2. Redirect to /verify-otp page
// 3. Verify OTP → issue token

// otp_tokens table:
// user_id, otp, expires_at (5 min), used_at
```

---

## Login Identifier (Revision 6)
বাংলাদেশে অনেক অভিভাবক, কোচিং শিক্ষার্থী ও প্রাইভেট শিক্ষকের ইমেইল নেই। তাই `users.email` আর বাধ্যতামূলক বা globally unique নয়; identifier প্রতিষ্ঠানের ভেতরে unique (`schema.sql` → `users`)।

| Role | Logs in with | Stored in |
|---|---|---|
| super_admin | email (শুধু `SUPER_ADMIN_DOMAIN`-এ) | `users.email` |
| admin, teacher, accountant | phone বা email | `users.phone` / `users.email` |
| parent | phone | `users.phone` |
| student | student ID | `users.username` (= `students.student_id`); `users.phone` NULL |

```php
// LoginController — resolve the user inside the CURRENT tenant only
$login = trim($request->input('login'));
$field = str_contains($login, '@') ? 'email'
       : (preg_match('/^(\+?88)?01[3-9]\d{8}$/', $login) ? 'phone' : 'username');
if ($field === 'phone') $login = substr(preg_replace('/\D/', '', $login), -11);   // normalise to 01XXXXXXXXX

// Tenant host -> User::inTenant() (fail-closed, current institution only); central host -> User::platform() (Super Admin only)
$query = app()->bound('currentInstitution') ? User::inTenant() : User::platform();
$user  = $query->where($field, $login)->first();
// then: is_active check, lockout check, Hash::check, 2FA — unchanged (sections above)
```
- Phone সবসময় `01XXXXXXXXX` (১১ digit) আকারে সংরক্ষণ — `User` model-এর mutator-এ normalise করুন; SMS পাঠানোর সময় `88` যোগ হয়।
- Validation: user তৈরিতে `email` বা `phone` বা `username` — অন্তত একটি থাকতেই হবে; প্রতিটি `Rule::unique('users')->where('institution_id', …)`।
- Password reset: ইমেইল থাকলে ইমেইল লিংক; না থাকলে phone-এ OTP (`otp_tokens`, বিদ্যমান 2FA OTP mechanism)। Student-এর password Admin/Teacher reset করে দেয় (default = student ID, `must_change_password = 1`)।
- Central host-এ (`currentInstitution` bind নেই) শুধু `institution_id IS NULL` user অর্থাৎ super_admin মেলে; tenant host-এ super_admin কখনো মেলে না।


---

## UserObserver — what revokes tokens (Revision 7)
```php
class UserObserver
{
    public function updated(User $u): void
    {
        $revoke = $u->wasChanged(['password', 'role', 'is_active', 'two_factor_enabled', 'email', 'phone', 'username']) || ($u->wasChanged('locked_until') && $u->locked_until);
        if (!$revoke) return;
        // a user changing their OWN password keeps the token they are using
        $keep = ($u->wasChanged('password') && auth()->id() === $u->id) ? optional($u->currentAccessToken())->id : null;
        app(\App\Services\Auth\TokenService::class)->revokeAll($u, $keep);
        \App\Models\AuditLog::record('auth.tokens_revoked', $u, ['changed' => array_keys($u->getChanges())]);
    }
    public function deleted(User $u): void { app(\App\Services\Auth\TokenService::class)->revokeAll($u); }
}
```
Register in `AppServiceProvider::boot()`: `User::observe(UserObserver::class)`. Note: user-list endpoints must use `User::inTenant()` (fail-closed) - never `User::all()`.

## D90 — approved institution staff/activation policy

`docs/architecture/staff-account-contract.md` and `docs/department-permission-contract.json` govern R3.6a/b. institution_staff is a login identity for school/college/coaching/private_batch, never a role-derived duty. Future foundation registers it in cumulative R3 roles/type/token policy under tests: 720 minutes absolute / 60 idle; retain existing max-token, revocation and old-role policies. Historical R1 config samples remain unchanged; actual runtime configuration is not changed by this canonical checkpoint.

First-principal public activation needs contact proof plus explicit central review; Super Admin provisioning records approval but recipient contact/password setup is still mandatory. Pending institution/account inactive, no tenant token/access. Purpose/contact/generation-bound locked atomic OTP consume; verified proof survives review wait while its contact fingerprint matches. A rejected/manually deactivated account cannot be reactivated by old invitations or generic toggle/reset.

Ten existing active-identity self routes need own identity/session/notification checks without department duties; new own profile edit has the same boundary and a name/avatar-only allowlist. Shared programs/batches are business reads needing explicit staff keys. Principal bootstraps departments through explicit authority while preserving tenant/module/D33/maker-checker rules. Exact staff action + active effective membership + assigned active duty + resource scope is required; no wildcard, role spoofing, implicit legacy mapping or broad transition/report grant. Central/student/parent/public branches retain their current boundaries. Remaining implementation and verification is mandatory before route access or feature completion.
## D91 staff business-request context

The owner-finalized context contract is `docs/architecture/staff-account-contract.md`, section D91; separate owner-directed registry checkpoint 4b29f90. An institution_staff business request requires one positive-decimal X-Department-Id header; it is an untrusted selector, not a grant. Reject missing/empty/malformed/multiple/comma-separated/array-like selectors. Fresh tenant/account, selected active department, own effective membership, active assignment/duty and exact action key must all pass alongside resource/real Teacher/payee ownership, module/feature, D33 and principal/maker-checker checks. A key in another department grants nothing in the selected context. No implicit first/sole selection, cross-department union, body/query override, old role/text fallback, cached grant or persisted selection/token claim. Identity-only endpoints retain their existing boundaries. No new route/schema/UI or tenant rollout/mapping acceptance is introduced; each business route stays closed until its integration is verified.


## D92 subject-index ownership boundary

The authoritative narrow contract is docs/architecture/staff-account-contract.md section D92, separately recorded by owner direction in 4cac920. For institution_staff GET|HEAD /subjects, require D91 selected-department checks, exact staff.subject.index and fresh active unambiguous own Teacher identity, then independently restrict subjects to that Teacher's explicit nonzero batch_teachers assignment in own-tenant upcoming/running batches with matching subject/batch program. Deduplicate; program_id cannot broaden scope. Return only subject id/name and program id/name. Direct subjects.teacher_id, zero sentinel, teacher_subjects and class-teacher ownership alone are not grants for this first read. Preserve legacy consumers/admin response and all unrelated route/security boundaries. No write/detail/export/student privilege, mapping, tenant switch or UI is implied; keep runtime default-deny until integration checks pass.


## D93 subject-show ownership boundary

Follow docs/architecture/staff-account-contract.md section D93, separate owner-directed registry checkpoint 8cf6f8f. GET|HEAD /subjects/{id} for institution_staff requires D91 selected-department authorization, independently exact staff.subject.show and fresh active unambiguous own Teacher. Use only D92's explicit nonzero batch_teachers assignment in own-tenant upcoming/running batches with matching subject/batch program. Direct subjects.teacher_id, zero sentinel, teacher_subjects and class-teacher ownership alone grant nothing. Return only subject id/name and program id/name; preserve admin response and legacy data/consumers. Index/show keys are independent. Invalid context/duty/Teacher is denied403; foreign/nonexistent/non-owned path subject is404 after valid prerequisites. Query/body IDs cannot override numeric path ownership. Preserve independent security/module boundaries and other-action default-deny; no marks/teacher identity disclosure, write/export/student access, mapping, tenant switch, schema, new endpoint or UI. Keep staff show closed until verified integration; R3.6b stays incomplete.


## D94 teacher-index authorization

The existing `/teachers` index may serve `institution_staff` only with D91 selected-department checks, exact `staff.teacher.index`, and the actor's fresh active unambiguous linked Teacher. It returns that one profile's ID and linked User name. Filters cannot broaden ownership; legacy roles remain alongside the department check until this route's enforcement test passes. Admin behavior stays unchanged, and every other teacher route remains closed to staff.

## D99 receipt access boundary (design only)

An operation receipt grants no permission or standalone read endpoint. Before replay, recheck fresh tenant, actor, applicable D91 selected department/membership/duty/module/resource conditions and the eventual exact action capability. A revoked actor cannot replay cached data. Applicant nomination, reviewer actions and target acceptance/decline remain separate under D96; receipt lookup never permits self-review or access to another target's offer. Server binds actor/context; body/query overrides are not accepted. Event-to-operation composite FK includes institution and user, preventing cross-tenant or different-actor lineage. No runtime key/catalog/route is added here; exact action mapping remains pending.


## D96 slot-action capability mapping (design only)

No capability is registered in runtime by this section. Exact future institution_staff keys are independent: `staff.leave_substitution.nominate`, `staff.leave_substitution.clear_nomination`, `staff.leave_substitution.offer`, `staff.leave_substitution.clear_offer`, `staff.leave_substitution.accept`, `staff.leave_substitution.decline`. No key implies any other action, candidate/list read, export, leave approval or period-attendance write. Staff requires D91 X-Department-Id with own active membership and exact active duty/key, current module/resource checks, and fresh identity on every action/replay. No old-role fallback, sole-admin exception, generic HR role or body/query context override.

Nominate/clear_nomination require the applicant's own pending Teacher leave and a unique real active linked Teacher. Accept/decline require the current target's own unique real active linked Teacher; a reviewer cannot accept for a target. Cover offer/clear requires tenant principal authority or the exact selected-department staff duty above, an approved bound leave and no self-review: actor must not be the applicant, regardless of key/role. Department duty is not proof of a Teacher's eligibility or a cross-tenant grant; actual target/source/leave relationships and all existing department/resource boundaries must be validated. Where a resource cannot be bound to the selected department by an approved rule, deny rather than infer scope. Completing that resource-binding rule remains an exposure gate.

Legacy teacher self branches remain own-profile only; principal authority is limited to cover-review actions unless a separate real own Teacher identity satisfies target acceptance rules. Existing D90/D85 leave approve/reject remains principal-only: the new cover keys do not widen `/hr/leaves/{id}/{action}`. Reviewer who is also a valid non-applicant target accepts through their own Teacher identity and fresh offer, never by review privilege. D33/platform impersonation restrictions remain; no student/parent/accountant-only access is added. Exact future middleware/catalog integration requires separate implementation approval and tests.


## D96 refresh-source capability boundary (design only)

Future `staff.leave_substitution.refresh_source` is independent of the six existing-slot action keys, reads, leave approval and period attendance. It applies only to a selected-department exact reviewer duty with all D91 membership/module/resource checks, or a tenant principal's bounded cover-review authority; never the applicant reviewing their own source. It does not grant source routine CRUD, change date/original Teacher, revive a cancelled leave or accept for a substitute. Refresh creates a fresh unassigned version and cannot carry old attendance authority. Missing approved department/resource binding fails closed. No runtime catalog/middleware/role or duty assignment is changed. See `docs/API.md` for the still-gated event/history/read prerequisites; capability design alone does not authorize exposure.


## D199 leave-linked substitution: who may read and act (first implementation)

The reads in `docs/API.md` D199 add no capability key. First implementation exposure: (1) the tenant principal (`admin`) is the only reviewer for offer, clear_offer, refresh_source, the slots-needing-cover list and the approved-leave picker; (2) the applicant reaches only their own leave's slot list, picker and nomination actions, through their own real active Teacher identity; (3) the target reaches only `GET /teacher/substitution-offers` and accept/decline for their own current offer. The D96 `staff.leave_substitution.*` duty keys stay defined but closed: an `institution_staff` request is 403 until the owner approves a rule binding a leave to a selected department (D96's "deny rather than infer scope"). No self-review, no accept on behalf, no student/parent/accountant access. A confirmed slot gives its target - and only while it stays confirmed - the period-attendance write for that routine on that date (`POST /period-attendance`); the routine's own Teacher and the admin keep theirs; nothing else (marks, routine edits, other dates) follows from a cover.

## D268/D269 — `driver` role (RM, spec only; not built)
- **What it is:** an institution role (`users.role = driver`) for a bus driver (or a helper the admin pairs the same way). Mobile app only; no web panel, no menu (web login `403 role_not_available_on_web`).
- **Binding:** a driver acts only on the bus(es) paired to them (`vehicles.driver_user_id`) and those buses' routes (`transport_routes.vehicle_id`). Anything else is `403`; another institution's bus is `404` (D25).
- **May:** read own buses, routes, stops and the passenger list of the own route (student name and stop only — `GET /api/mobile/v1/transport/my-vehicles`); start/end a trip on an own bus; send location only while that trip is active and only from the phone that started it; mark board/leave on the own route's passenger list (`method = driver_list`). See `docs/modules/advanced-features.md` section 3.
- **May not:** see any other student data (results, fees, contacts, address, health), guardian phones, other buses or trip history, attendance, money, settings; approve anything; send location outside an active trip.
- **Consent:** before the first trip the driver acknowledges that the phone's location goes to the institution during trips (`audit_logs`, `docs/legal/privacy-and-consent.md` section 3.1); without it no trip starts.
- **Token lifetime:** left to the RM plan (D269 (3)); until then no `driver` login exists.
- **Who manages:** the institution admin creates the driver user and pairs it to a bus; revoking the user or unpairing ends access at the next request.

## D287 — teacher student access (TSA.1)
| Route | admin | institution_staff | teacher |
|---|---|---|---|
| GET /students, GET /students/{id} | ✓ | ✓ (department key) | ✓ all students; list opens with `mine=1` (own active-enrollment batches) |
| POST /students (admit) | ✓ | ✓ (department key) | ✗ |
| PUT /students/{id} | ✓ | ✗ | ✓ only a student of an own batch (batch teacher or subject teacher, upcoming/running), only `name`, `photo`, `address`, `date_of_birth`, `guardian_phone`; any other key or another batch → 403 `forbidden`; each change audit-logged as `student.updated_by_teacher` (field names only, no values) |
| DELETE, enrollment/class change, admission cancel, fees | ✓ | as before | ✗ |

## D287 (3) / D292 — own profile (PRF.1)
| Route | admin | teacher | institution_staff | others |
|---|---|---|---|---|
| GET /profile | ✓ own | ✓ own | ✓ own | ✗ |
| PUT /profile | ✓ own: photo (`avatar`), `address`, `qualification`, `bio` | ✓ same + `public_fields` (subset of qualification / bio / phone) | ✓ same as admin | ✗ |
| POST /profile/contact, POST /profile/contact/verify | ✓ | ✓ | ✓ | ✗ |

Any other key on PUT /profile (designation, salary, joining date, employee ID, phone, email, name) → 403 `forbidden`. A teacher's qualification is `teachers.qualification`; staff and admin use `users.qualification`. A new phone or email is saved only after the OTP sent to the NEW address (phone SMS on the institution's SMS credit; no credit → 402); the old address gets a notice; the change signs the user out everywhere (UserObserver). A Super Admin impersonating a user cannot use these routes. Audit: `profile.updated` (field names only), `profile.contact_changed` (`phone` or `email`, no values). `PATCH /staff/profile` (D90 name/avatar) is unchanged; the staff profile page shows both.

## D287 (4) — admin handover (ADH.1)

| Route | Roles | Rule |
|---|---|---|
| `GET /admin/handover` | admin | Lists active admins and whether the caller may step down. |
| `POST /admin/handover/new-admin` | admin (throttle 10/10 min) | Creates another admin; phone or email required and unique; temporary password, must change at first login. Audit `admin.handover.created`. |
| `POST /admin/handover/step-down` | admin | Requires `confirm`. Deactivates the caller's own account (never deleted, tokens revoked). Refused with 409 `last_admin` when the caller is the last active admin (row-locked check). Audit `admin.handover.stepped_down`. |
| `GET /super/institutions/{id}/admin-handovers` | super_admin | Read-only list of the handover audit rows for that institution. |

Impersonated tokens cannot use the handover routes. Two admins may exist during a handover.

## D294 — student admission form (SAF.1)

| Route | Roles | Rule |
|---|---|---|
| `PUT /students/{id}` | admin; teacher; institution_staff with `staff.student.update` in the selected department | The admin changes everything as before. A teacher (any student, replacing D287 TSA.1's own-class, five-field rule) and staff with the key change the profile fields (name, alt name, photo, address, date of birth, guardian phone, parents' names, gender, blood group, religion, studying at) and every admission-form field; status, admission date, class, deletion and fees stay with the admin (403). No new field is required; a filled one is type-checked. Audit `student.updated_by_teacher` / `student.updated_by_staff` with the changed field names only. |
| `GET /students/{id}` | as before | Returns the admission form, parents' monthly income included (owner's choice: whoever may see the profile). |

Erasure (Step 8.1) clears every admission-form field; the parent's data export includes them.
