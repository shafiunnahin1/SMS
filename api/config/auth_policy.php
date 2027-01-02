<?php

// docs/AUTHORIZATION.md "Token Strategy & Session Lifetime (Revision 7)" - conservative starting values, change after real use
return [
    'tokens' => [   // minutes: [absolute, idle]
        'institution_staff' => [(int) env('TOKEN_ABS_INSTITUTION_STAFF', 720), (int) env('TOKEN_IDLE_INSTITUTION_STAFF', 60)],
        'super_admin' => [(int) env('TOKEN_ABS_SUPER_ADMIN', 480),   (int) env('TOKEN_IDLE_SUPER_ADMIN', 30)],
        'admin'       => [(int) env('TOKEN_ABS_ADMIN', 720),         (int) env('TOKEN_IDLE_ADMIN', 60)],
        'accountant'  => [(int) env('TOKEN_ABS_ACCOUNTANT', 720),    (int) env('TOKEN_IDLE_ACCOUNTANT', 60)],
        'teacher'     => [(int) env('TOKEN_ABS_TEACHER', 1440),      (int) env('TOKEN_IDLE_TEACHER', 120)],
        'student'     => [(int) env('TOKEN_ABS_STUDENT', 10080),     (int) env('TOKEN_IDLE_STUDENT', 1440)],
        'parent'      => [(int) env('TOKEN_ABS_PARENT', 43200),      (int) env('TOKEN_IDLE_PARENT', 10080)],
        'content_writer'    => [(int) env('TOKEN_ABS_WRITER', 720),     (int) env('TOKEN_IDLE_WRITER', 60)],      // D65 platform roles: like an admin
        'content_moderator' => [(int) env('TOKEN_ABS_WRITER', 720),     (int) env('TOKEN_IDLE_WRITER', 60)],
    ],
    'max_tokens_per_user' => (int) env('TOKEN_MAX_PER_USER', 5),   // web tokens; a phone has its own (below)
    // D273 (3) RM.1: one token per phone, ends after this many days without use (renewed by every use), at once on logout/revocation
    'mobile' => ['idle_days' => (int) env('MOBILE_TOKEN_IDLE_DAYS', 90)],

    // D383 (7) WIFI.4: a registered phone with the institution's app and an approved attendance browser stay signed in. 400 days is the longest a
    // browser keeps a cookie (each opening starts it anew); an admin or accountant only with an app that asks for the fingerprint or PIN
    'lasting' => ['days' => 400, 'locks_from' => '1.2.0'],

    // D353 (2) ONEP.1: a teacher / accountant / staff member's own work on an admin page set to "none" is refused (403). On unless
    // OWN_WORK_GATE=false (the owner's switch to turn it off at once if a page they still need breaks).
    'own_work_gate' => (bool) env('OWN_WORK_GATE', true),

    'api_per_minute' => (int) env('API_RATE_LIMIT', 300),    // owner 2026-10-11 (DECISIONS; SECURITY.md said 60)

    'lockout' => ['attempts' => 5, 'minutes' => 30],
    'otp' => ['length' => (int) env('OTP_LENGTH', 6), 'minutes' => (int) env('OTP_EXPIRY_MINUTES', 5)],
    // D90: public exposure remains closed until runtime/security and safe delivery acceptance.
    'activation' => ['public_signup_enabled' => (bool) env('PUBLIC_SIGNUP_ENABLED', false), 'signup_per_hour' => 5,
        // D251 (2): a public signup is active once its code is verified (no Super Admin review); off keeps the D90 review path
        'public_self_activation' => (bool) env('PUBLIC_SELF_ACTIVATION', false),
        'resend_per_minute' => 1, 'resend_contact_per_hour' => 5, 'verify_per_minute' => 5],
    'reset_link_minutes' => 60,
    'check_breached' => (bool) env('PASSWORD_CHECK_BREACHED', false),
];
