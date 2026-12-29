<?php

// D187 SUB.1: module-based subscriptions. Every module of an institution's type is on a 30-day free trial; afterwards only the
// modules it pays for stay on. A trial or period that ends unpaid gives 7 days of grace, then the module is read-only (view and
// export, no writes - 402 module_read_only). Data is never deleted. Prices are in module_prices (start at 0; the owner sets them).
return [
    'trial_days' => 30,
    'grace_days' => 7,
    'renew_days_before' => 3,    // D320 (2): due modules renew from the wallet this many days before their period ends
    'remind_days_before' => 7,   // D320 (4): admins are reminded this many days before
    // D285 (2): free for every institution and always on - the paper/list modules and the foundation (modules.csv price 0 or
    // base_included=yes). SMS stays billed by usage only (D187 (4); owner 2026-12-12: no monthly SMS charge).
    // students/enrollments are no longer free: they follow the billed `student_reg` (D285 (1), see `aliases`).
    'free_modules' => ['admit_card', 'certificates', 'id_cards', 'academic_calendar', 'notices', 'events', 'reports', 'support', 'data_migration', 'quiz', 'sms'],
    // D285 (1): route gates that bill and switch with another module (the department contract pins every route's `module:` gate,
    // so the old keys stay on the routes and follow their new module here)
    'aliases' => ['students' => 'student_reg', 'enrollments' => 'student_reg'],
    // the billing-only keys ship with the module whose routes they bill (config/release.php mirrors the protected scope file)
    'released_with' => ['student_reg' => 'students', 'staff_reg' => 'hr_payroll'],
    // Individual learners buy question-bank items per order (D165), not institution modules (docs/DECISIONS.md 2026-11-02 SUB.1)
    'exempt_types' => ['learners', 'teachers'],
    // D187 (2): a module needs its companions (docs/pricing/modules.csv `requires`); each companion must already have a paid
    // period running, be free, or be bought together
    'requires' => [
        'period_attendance' => ['attendance', 'routine'], 'attendance_devices' => ['attendance'], 'student_leave' => ['attendance'],
        'substitution' => ['routine'], 'result_sheets' => ['exams'], 'admit_card' => ['exams'], 'merit_list' => ['exams'],
        'fee_installment' => ['fees'], 'online_payment' => ['fees'], 'cashbook' => ['expenses'], 'scholarships' => ['fees'],
        'risk_alerts' => ['attendance', 'exams'], 'teacher_payouts' => ['expenses'], 'admission_cycle' => ['leads'], 'quiz' => ['question_bank'],
        'hr_payroll' => ['staff_reg'],   // D285 (1)
    ],
];
