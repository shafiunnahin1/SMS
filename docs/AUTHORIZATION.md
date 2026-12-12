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
Caddy-তে `Content-Security-Policy` (draft, `Caddyfile`): `default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https:; font-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'`। ফন্ট গুগল থেকে নয়, অ্যাপের সাথে bundle (`@fontsource/*`) — নইলে `font-src`/`style-src` খুলতে হয় আর অভিভাবকের IP গুগলে যায়। Public site-এর hero ছবি `https:` থেকে আসে (storage), তাই `img-src https:`। প্রথম deploy-তে `Content-Security-Policy-Report-Only` দিয়ে লঙ্ঘন দেখে তারপর enforce।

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
const it = (key, path, label, extra = {}) => ({ key, path, label, ...extra })

// (R16) hide what this build has not shipped. `since` = the first release that contains the screen; the build's release comes from GET /bootstrap -> release.id.
// Items that name a `module` are already hidden by ModuleGate (config/release.php); `since` is for screens that sit inside a shipped module or have no module key.
const ORDER = ['R1', 'R1.1', 'R2', 'R3', 'R4', 'R5', 'R6', 'R7']
export const shipped = (since, current) => !since || ORDER.indexOf(since) <= ORDER.indexOf(current)

export const MENU = {
  admin: [
    it('dashboard', '/admin/dashboard', 'ড্যাশবোর্ড', { icon: 'LayoutDashboard', primary: true }),
    it('profile', '/admin/profile', 'আমার প্রোফাইল', { since: 'R3', icon: 'UserRound' }),   // D292 PRF.1
    it('students',  '/admin/students',  'ছাত্রছাত্রী', { icon: 'Users', module: 'students', primary: true }),
    it('teachers',  '/admin/teachers',  'শিক্ষক', { icon: 'GraduationCap', roleNeeds: 'teacher' }),
    { key: 'academic', label: 'একাডেমিক', icon: 'Layers', children: [
      it('programs', '/admin/academic/programs', { term: 'programs' }, { hideWhen: s => s.use_programs === false }),
      it('batches',  '/admin/batches',           { term: 'batches' }, { module: 'enrollments', primary: true }),
      it('subjects', '/admin/academic/subjects', 'বিষয়'),
      it('routine',  '/admin/academic/routine',  'রুটিন', { module: 'routine' }),
      it('substitution','/admin/academic/substitutions','বদলি শিক্ষক', { module: 'substitution' }),
      it('calendar', '/admin/academic/calendar', 'একাডেমিক ক্যালেন্ডার', { module: 'academic_calendar' }),
      it('syllabus', '/admin/academic/syllabus', 'সিলেবাস ও পাঠ-পরিকল্পনা', { module: 'syllabus' }),
      it('promotion','/admin/academic/promotion','প্রমোশন ও TC', { module: 'promotion_tc' }),
    ]},
    it('attendance', '/admin/attendance', 'উপস্থিতি', { icon: 'CalendarCheck', module: 'attendance' }),
    it('period-att', '/admin/attendance/periods', 'Period হাজিরা', { icon: 'ListChecks', module: 'period_attendance' }),
    it('exams',      '/admin/exams',      'পরীক্ষা ও ফলাফল', { icon: 'FileText', module: 'exams' }),
    it('question-bank','/admin/question-bank','প্রশ্নব্যাংক', { icon: 'Library', module: 'question_bank' }),
    it('study-materials','/admin/study-materials','শিক্ষা-উপকরণ', { icon: 'Folder', module: 'question_bank' }),
    it('qb-spending','/admin/question-bank/spending','প্রশ্নব্যাংকের খরচ', { icon: 'Wallet', module: 'question_bank' }),
    it('qb-papers','/admin/question-bank/papers','প্রশ্নপত্র', { icon: 'FileText', module: 'question_bank' }),
    it('admit-cards','/admin/exams/admit-cards','প্রবেশপত্র', { icon: 'IdCard', module: 'admit_card' }),
    it('merit-list','/admin/exams/merit-list','মেধা তালিকা', { icon: 'Medal', module: 'merit_list' }),
    it('result-sheets','/admin/exams/result-sheets','ফাইনাল ফলাফল ও Tabulation', { icon: 'Trophy', module: 'result_sheets' }),
    it('student-leave','/admin/leave/students','ছাত্রের ছুটি', { icon: 'CalendarOff', module: 'student_leave' }),
    { key: 'fees', label: 'ফি', icon: 'Wallet', module: 'fees', children: [
      it('collect',     '/admin/fees/collect',     'ফি আদায়', { primary: true }),
      it('dues',        '/admin/fees/dues',        'বকেয়া'),
      it('categories',  '/admin/fees/categories',  'ফি-র খাত'),
      it('waivers',     '/admin/fees/waivers',     'মওকুফ', { since: 'R2' }),
      it('installments','/admin/fees/installments','কিস্তি', { module: 'fee_installment' }),
      it('online',      '/admin/payments',         'অনলাইন পেমেন্ট', { module: 'online_payment' }),
      it('cashbook',   '/admin/fees/cashbook',   'ক্যাশবুক',  { module: 'cashbook' }),
      it('refunds',    '/admin/fees/refunds',    'রিফান্ড', { since: 'R3' }),
    ]},
    it('expenses',   '/admin/expenses',   'আয়-ব্যয়', { icon: 'Receipt', module: 'expenses' }),
    it('inventory',  '/admin/inventory',  'স্টোর / ইনভেন্টরি', { icon: 'Package', module: 'inventory' }),
    it('id-cards',   '/admin/students/id-cards', 'আইডি কার্ড', { icon: 'IdCard', module: 'id_cards' }),
    it('leads',      '/admin/leads',      'ভর্তি-আবেদন', { icon: 'UserPlus', module: 'leads' }),
    it('admission',  '/admin/admission',  'ভর্তি-চক্র (পরীক্ষা/তালিকা/লটারি)', { icon: 'ClipboardList', module: 'admission_cycle' }),
    it('payouts',    '/admin/teacher-payouts', 'শিক্ষক পেমেন্ট', { icon: 'Banknote', module: 'teacher_payouts' }),
    { key: 'staff-access', label: 'কর্মকর্তা ও বিভাগ', icon: 'Users', children: [
      it('staff-accounts', '/admin/staff', 'কর্মকর্তা অ্যাকাউন্ট', { since: 'R3', department_admin: true }),
      it('handover', '/admin/handover', 'অ্যাডমিন হস্তান্তর', { since: 'R3' }),   // D287 ADH.1
      it('departments', '/admin/departments', 'বিভাগ ও দায়িত্ব', { since: 'R3', department_admin: true }),
    ]},
    { key: 'hr', label: 'HR ও বেতন', icon: 'Briefcase', module: 'hr_payroll', children: [
      it('hr-staff',      '/admin/hr/staff',             'কর্মচারী'),
      it('hr-components', '/admin/hr/salary-components', 'বেতন-উপাদান'),
      it('hr-revisions',  '/admin/hr/revisions',         'ইনক্রিমেন্ট ও পরিবর্তন'),
      it('hr-increments', '/admin/hr/increments',        'বাৎসরিক ইনক্রিমেন্ট'),
      it('hr-bonus',      '/admin/hr/bonus',             'বোনাস'),
      it('hr-adjustments','/admin/hr/adjustments',       'সমন্বয় (জরিমানা/ওভারটাইম)'),
      it('hr-advances',   '/admin/hr/advances',          'অগ্রিম ও ঋণ'),
      it('hr-payroll',    '/admin/hr/payroll',           'বেতন প্রদান (Payroll)'),
      it('hr-pf',         '/admin/hr/pf',                'ভবিষ্যৎ তহবিল'),
      it('leave',         '/admin/hr/leave',             'ছুটি'),
      it('t-att',         '/admin/hr/attendance',        'শিক্ষক-কর্মচারী উপস্থিতি', { module: 'teacher_attendance' }),
      it('hr-reports',    '/admin/hr/reports',           'বেতন-রিপোর্ট'),
      it('cpd',           '/admin/hr/training',          'শিক্ষক-প্রশিক্ষণ (CPD)', { module: 'cpd' }),
    ]},
    { key: 'accounting', label: 'হিসাব-খাতা', icon: 'Landmark', module: 'accounting', children: [
      it('acc-vouchers', '/admin/accounting/vouchers', 'ভাউচার'),
      it('acc-accounts', '/admin/accounting/accounts', 'অ্যাকাউন্ট-চার্ট'),
      it('acc-budgets',  '/admin/accounting/budgets',  'বাজেট'),
      it('acc-bank',     '/admin/accounting/bank',     'ব্যাংক মিলান'),
      it('acc-reports',  '/admin/accounting/reports',  'হিসাব-রিপোর্ট'),
    ]},
    { key: 'donations', label: 'দান ও অনুদান', icon: 'HandHeart', module: 'donations', children: [
      it('don-donors',    '/admin/donations/donors',    'দাতা'),
      it('don-funds',     '/admin/donations/funds',     'তহবিল'),
      it('don-campaigns', '/admin/donations/campaigns', 'প্রচারণা'),
      it('don-list',      '/admin/donations',           'দান ও রসিদ'),
    ]},
    { key: 'campus', label: 'ক্যাম্পাস', icon: 'Building2', children: [
      it('library', '/admin/library', 'লাইব্রেরি', { module: 'library' }),
      it('transport','/admin/transport','পরিবহন', { module: 'transport' }),
      it('gps','/admin/transport/live','বাস ট্র্যাকিং (লাইভ)', { module: 'gps' }),
      it('devices','/admin/devices','উপস্থিতি-ডিভাইস (RFID/QR)', { module: 'attendance_devices' }),
      it('hostel',  '/admin/hostel',   'হোস্টেল', { module: 'hostel' }),
    ]},
    { key: 'learning', label: 'শিক্ষা-সহায়ক', icon: 'BookOpen', children: [
      it('homework', '/admin/homework', 'হোমওয়ার্ক', { module: 'homework' }),
      it('online-class', '/admin/online-class', 'অনলাইন ক্লাস', { module: 'online_class' }),
      it('quiz', '/admin/quiz', 'অনলাইন পরীক্ষা', { module: 'online_quiz' }),
    ]},
    { key: 'welfare', label: 'শিক্ষার্থী কল্যাণ', icon: 'HeartHandshake', children: [
      it('behavior', '/admin/behavior', 'আচরণ', { module: 'behavior' }), it('health', '/admin/health', 'স্বাস্থ্য', { module: 'health' }),
      it('hifz', '/admin/hifz', 'হিফজ', { module: 'hifz' }),
      it('certificates', '/admin/certificates', 'সনদ', { module: 'certificates' }), it('visitors', '/admin/visitors', 'ভিজিটর', { module: 'visitors' }),
      it('meetings', '/admin/meetings', 'অভিভাবক সভা', { module: 'parent_meeting' }),
      it('scholarships', '/admin/scholarships', 'বৃত্তি', { module: 'scholarships' }), it('events', '/admin/events', 'ইভেন্ট', { module: 'events' }),
      it('alumni', '/admin/alumni', 'প্রাক্তন শিক্ষার্থী', { module: 'alumni' }),
    ]},
    it('notices', '/admin/notices', 'নোটিশ', { icon: 'Megaphone', module: 'notices' }),
    it('sms',     '/admin/sms',     'SMS', { icon: 'MessageSquare', module: 'sms' }),
    it('sms-templates', '/admin/sms/templates', 'SMS টেমপ্লেট', { module: 'sms', since: 'R2' }),
    it('sms-campaigns', '/admin/sms/campaigns', 'SMS ক্যাম্পেইন', { module: 'sms', since: 'R2' }),
    it('emergency', '/admin/sms/emergency', 'জরুরি বার্তা', { icon: 'Siren', module: 'sms', since: 'R2' }),
    it('reports', '/admin/reports', 'রিপোর্ট', { icon: 'BarChart3', module: 'reports' }),
    it('analytics','/admin/analytics','বিশ্লেষণ', { icon: 'LineChart', module: 'analytics' }),
    it('risk','/admin/risk','সহায়তা প্রয়োজন (ছাত্র-সতর্কতা)', { icon: 'LifeBuoy', module: 'risk_alerts' }),
    it('ai','/admin/ai','AI সহকারী', { icon: 'Sparkles', module: 'ai_assistant' }),
    { key: 'settings', label: 'সেটিংস', icon: 'Settings', children: [
      it('general',   '/admin/settings/general',   'সাধারণ'),
      it('branches',  '/admin/settings/branches',  'শাখা/ক্যাম্পাস', { module: 'multi_branch' }),
      it('appearance','/admin/settings/appearance','থিম ও চেহারা', { since: 'R2' }),
      it('website',   '/admin/settings/website',   'ওয়েবসাইট', { module: 'public_site' }),
      it('domain',    '/admin/settings/domain',    'ডোমেইন', { feature: 'custom_subdomain', since: 'R2' }),
      it('payments',  '/admin/settings/payments',  'পেমেন্ট সেটআপ', { module: 'online_payment' }),
      it('sms-sender','/admin/settings/sms',       'SMS Sender ID', { since: 'R2' }),
      it('terms',     '/admin/settings/terminology','শব্দ-কোষ'),
      it('imports',  '/admin/settings/imports',  'ডেটা আমদানি (পুরনো সিস্টেম থেকে)', { module: 'data_migration' }),
      it('exports',  '/admin/settings/exports',  'এক্সপোর্ট / ব্যাকআপ', { since: 'R1.1' }),
      it('support',  '/admin/support',           'সাপোর্ট', { icon: 'LifeBuoy', module: 'support' }),
      it('subscription','/admin/subscription',     'সাবস্ক্রিপশন'),
    ]},
  ],
  institution_staff: [
    it('departments','/staff/departments','আমার বিভাগ',{since: 'R3',icon:'Building2',primary:true,staff_access:true}),
    it('profile','/staff/profile','আমার তথ্য',{since: 'R3',icon:'UserRound',staff_access:true}),
  ],
  teacher: [
    it('dashboard','/teacher/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true}),
    it('batches','/teacher/batches',{term:'batches'},{icon:'Layers',primary:true}),
    it('students','/teacher/students','ছাত্রছাত্রী',{icon:'Users',module:'students'}),   // D287 TSA.1
    it('profile','/teacher/profile','আমার প্রোফাইল',{since: 'R3',icon:'UserRound'}),   // D292 PRF.1
    it('attendance','/teacher/attendance','উপস্থিতি',{icon:'CalendarCheck',module:'attendance',primary:true}),
    it('marks','/teacher/marks','নম্বর এন্ট্রি',{icon:'FileText',module:'exams',primary:true}),
    it('question-bank','/teacher/question-bank','প্রশ্নব্যাংক',{icon:'Library',module:'question_bank'}),
    it('qb-papers','/teacher/question-bank/papers','প্রশ্নপত্র',{icon:'FileText',module:'question_bank'}),
    it('homework','/teacher/homework','হোমওয়ার্ক',{icon:'BookOpen',module:'homework'}),
    it('routine','/teacher/routine','রুটিন',{icon:'Clock',module:'routine'}),
    it('materials','/teacher/materials','শিক্ষা-উপকরণ', {icon:'Folder', since: 'R2' }),
    it('messages','/teacher/messages','বার্তা', {icon:'MessageCircle', since: 'R2' }),
    it('notices','/notices','নোটিশ',{icon:'Megaphone',module:'notices'}),
    it('salary','/teacher/salary','আমার বেতন',{icon:'Banknote',module:'hr_payroll'}),
    it('leave','/teacher/leave','ছুটি',{icon:'Plane',module:'hr_payroll'}),
    it('periods','/teacher/periods','আমার period',{icon:'ListChecks',module:'period_attendance'}),
    it('syllabus','/teacher/syllabus','সিলেবাস-অগ্রগতি',{icon:'ListTree',module:'syllabus'}),
    it('hifz','/teacher/hifz','হিফজ',{icon:'BookOpen',module:'hifz'}),
    it('risk','/teacher/risk','সহায়তা প্রয়োজন',{icon:'LifeBuoy',module:'risk_alerts'}),
    it('student-leave','/teacher/leave/students','ছাত্রের ছুটি',{icon:'CalendarOff',module:'student_leave'}),
  ],
  student: [
    it('question-bank','/student/question-bank','প্রশ্নব্যাংক',{icon:'Library',module:'question_bank'}),
    it('qb-quizzes','/student/quizzes','কুইজ',{icon:'ClipboardCheck',module:'quiz'}),
    it('dashboard','/student/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true, since: 'R1.1' }),
    it('routine','/student/routine','রুটিন',{icon:'Clock',module:'routine',primary:true, since: 'R1.1' }),
    it('results','/student/results','ফলাফল',{icon:'FileText',module:'exams',primary:true, since: 'R1.1' }),
    it('fees','/student/fees','ফি',{icon:'Wallet',module:'fees',primary:true, since: 'R1.1' }),
    it('attendance','/student/attendance','উপস্থিতি',{icon:'CalendarCheck',module:'attendance', since: 'R1.1' }),
    it('homework','/student/homework','হোমওয়ার্ক',{icon:'BookOpen',module:'homework', since: 'R1.1' }),
    it('quiz','/student/quiz','অনলাইন পরীক্ষা',{icon:'ClipboardCheck',module:'online_quiz', since: 'R1.1' }),
    it('materials','/student/materials','শিক্ষা-উপকরণ',{icon:'Folder', since: 'R1.1' }),
    it('library','/student/library','লাইব্রেরি',{icon:'Library',module:'library', since: 'R1.1' }),
    it('notices','/notices','নোটিশ',{icon:'Megaphone',module:'notices', since: 'R1.1' }),
  ],
  parent: [
    it('dashboard','/parent/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true}),
    it('fees','/parent/fees','ফি ও পেমেন্ট',{icon:'Wallet',module:'fees',primary:true}),
    it('results','/parent/results','ফলাফল',{icon:'FileText',module:'exams',primary:true}),
    it('attendance','/parent/attendance','উপস্থিতি',{icon:'CalendarCheck',module:'attendance',primary:true}),
    it('homework','/parent/homework','হোমওয়ার্ক',{icon:'BookOpen',module:'homework'}),
    it('meetings','/parent/meetings','সভা',{icon:'Users',module:'parent_meeting'}),
    it('leave','/parent/leave','ছুটির আবেদন',{icon:'CalendarOff',module:'student_leave'}),
    it('transport','/parent/transport','পরিবহন',{icon:'Bus',module:'transport'}),
    it('behavior','/parent/child/behavior','আচরণ',{icon:'Smile',module:'behavior'}),
    it('health','/parent/child/health','স্বাস্থ্য',{icon:'HeartPulse',module:'health'}),
    it('messages','/parent/messages','বার্তা', {icon:'MessageCircle', since: 'R2' }),
    it('notices','/notices','নোটিশ',{icon:'Megaphone',module:'notices'}),
  ],
  accountant: [
    it('dashboard','/accountant/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard',primary:true}),
    it('collect','/accountant/fees/collect','ফি আদায়',{icon:'Wallet',module:'fees',primary:true}),
    it('dues','/accountant/fees/dues','বকেয়া',{icon:'AlertCircle',module:'fees',primary:true}),
    it('online','/admin/payments','অনলাইন পেমেন্ট',{icon:'CreditCard',module:'online_payment'}),
    it('expenses','/accountant/expenses','আয়-ব্যয়',{icon:'Receipt',module:'expenses'}),
    it('payroll','/accountant/hr/payroll','বেতন প্রদান',{icon:'Banknote',module:'hr_payroll'}),
    it('hr-advances','/accountant/hr/advances','অগ্রিম',{icon:'HandCoins',module:'hr_payroll'}),
    it('hr-adjustments','/accountant/hr/adjustments','সমন্বয়',{icon:'SlidersHorizontal',module:'hr_payroll'}),
    it('hr-revisions','/accountant/hr/revisions','ইনক্রিমেন্ট প্রস্তাব',{icon:'TrendingUp',module:'hr_payroll'}),
    it('cashbook','/accountant/cashbook','ক্যাশবুক',{icon:'BookOpenCheck',module:'cashbook'}),
    it('refunds','/accountant/refunds','রিফান্ড',{icon:'Receipt',module:'fees'}),
    it('inventory','/accountant/inventory','স্টোর',{icon:'Package',module:'inventory'}),
    it('accounting','/accountant/accounting','হিসাব-খাতা',{icon:'Landmark',module:'accounting'}),
    it('donations','/accountant/donations','দান ও অনুদান',{icon:'HandHeart',module:'donations'}),
    it('reports','/accountant/reports','রিপোর্ট',{icon:'BarChart3',module:'reports',primary:true}),
  ],
  content_writer: [
    it('questions','/writer/questions','প্রশ্ন',{icon:'FileText'}),
    it('concepts','/writer/concepts','কনসেপ্ট',{icon:'Sparkles'}),
    it('resources','/writer/resources','স্লাইড, বই ও PDF',{icon:'Folder'}),
    it('earnings','/writer/earnings','আয় ও টাকা তোলা',{icon:'Wallet'}),
  ],
  content_moderator: [
    it('review','/writer/questions','প্রশ্ন যাচাই',{icon:'ClipboardCheck'}),
    it('review-concepts','/writer/concepts','কনসেপ্ট যাচাই',{icon:'Sparkles'}),
    it('review-resources','/writer/resources','স্লাইড, বই ও PDF যাচাই',{icon:'Folder'}),
  ],
  super_admin: [
    it('dashboard','/super-admin/dashboard','ড্যাশবোর্ড',{icon:'LayoutDashboard'}),
    it('institutions','/super-admin/institutions','প্রতিষ্ঠান',{icon:'Building2'}),
    it('plans','/super-admin/plans','প্ল্যান',{icon:'Tags'}),
    it('billing','/super-admin/billing','সাবস্ক্রিপশন বিল',{icon:'Receipt'}),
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
    it('qb-concepts','/writer/concepts','প্রশ্নব্যাংক: কনসেপ্ট',{icon:'Sparkles'}),
    it('qb-resources','/writer/resources','প্রশ্নব্যাংক: স্লাইড, বই ও PDF',{icon:'Folder'}),
    it('qb-pricing','/super-admin/qb/pricing','প্রশ্নব্যাংক: দাম ও নিয়ম',{icon:'Tags'}),
    it('qb-quizzes','/super-admin/qb/quizzes','প্রশ্নব্যাংক: কুইজ ও প্যাকেজ',{icon:'ClipboardCheck'}),
    it('qb-withdrawals','/super-admin/qb/withdrawals','প্রশ্নব্যাংক: লেখকের টাকা তোলা',{icon:'Wallet'}),
    it('settings','/super-admin/settings','সেটিংস',{icon:'Settings'}),
  ],
}
```
`buildNav()` (`docs/THEMING.md`) এটি পড়ে: `module` → `modules.includes()`, `feature` → `plan.features[...]` (module নয়, কারণ `custom_subdomain` একটি flag), `roleNeeds` → `config.roles` অনুযায়ী (private_batch-এ `teacher` role নেই), `hideWhen(settings)`। কোনো menu item-এর path-এর জন্য page না থাকলে Phase-এর Done When-এ ধরা পড়ে ("প্রতিটি role দিয়ে প্রতিটি menu item খোলে")।

## Password Policy (Revision 7 — role-ভিত্তিক)
আগের নিয়ম ("বড় হাত + সংখ্যা + বিশেষ চিহ্ন" সবার জন্য) ১০ বছরের ছাত্র ও গ্রামের অভিভাবকের জন্য অব্যবহার্য এবং বাস্তবে "Abcd@1234"-এর মতো অনুমেয় পাসওয়ার্ড তৈরি করে। এখন দৈর্ঘ্য-প্রধান, আর যে ভূমিকার ক্ষতি বেশি তার নিয়ম কড়া:
| Role | ন্যূনতম | বাড়তি নিয়ম |
|---|---|---|
| super_admin | ১২ অক্ষর | অক্ষর+সংখ্যা; 2FA **বাধ্যতামূলক** |
| admin, accountant | ১০ অক্ষর | অক্ষর+সংখ্যা; 2FA প্রস্তাবিত (Pro+ `two_factor`) |
| teacher | ৮ অক্ষর | অক্ষর+সংখ্যা |
| student, parent | ৬ অক্ষর | অক্ষর বা সংখ্যা; |
সবার জন্য: ব্যবহারকারীর নাম/ফোন/ইমেইল/`username`/Student ID-এর সমান বা তা ধারণকারী নয়; সাধারণ তালিকার (`123456`, `password`, `qwerty`, ফোন-নম্বরের অংশ …) ~১০০০ প্রবেশ সংবলিত `storage/app/common-passwords.txt`-এ নেই। ঐচ্ছিক `PASSWORD_CHECK_BREACHED=false` (true করলে Laravel-এর `uncompromised()` — বাইরের k-anonymity API ডাকে, তাই default বন্ধ)। বিশেষ-চিহ্ন বাধ্যতামূলক নয়।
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
