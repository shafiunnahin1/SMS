<?php

// Single source of truth for institution types (docs/modules/institution-types.md). Arabic strings are a DRAFT (docs/I18N.md section 10).
return [
    'school' => [
        'label'          => ['bn' => 'স্কুল', 'en' => 'School', 'ar' => 'مدرسة'],
        'default_layout' => 'sidebar-classic',
        'default_preset' => 'classic-blue',
        'roles'          => ['admin', 'teacher', 'student', 'parent', 'accountant', 'institution_staff'],
        'terms' => [
            'institution'   => ['bn' => 'স্কুল',      'en' => 'School', 'ar' => 'المدرسة'],
            'program'       => ['bn' => 'শ্রেণি',     'en' => 'Class', 'ar' => 'الصف'],
            'programs'      => ['bn' => 'শ্রেণিসমূহ', 'en' => 'Classes', 'ar' => 'الصفوف'],
            'batch'         => ['bn' => 'শ্রেণি-শাখা', 'en' => 'Section', 'ar' => 'الشعبة'],
            'batches'       => ['bn' => 'শ্রেণি-শাখাসমূহ', 'en' => 'Sections', 'ar' => 'الشعب'],
            'academic_year' => ['bn' => 'শিক্ষাবর্ষ', 'en' => 'Academic Year', 'ar' => 'السنة الدراسية'],
            'enrollment'    => ['bn' => 'ভর্তি',      'en' => 'Admission', 'ar' => 'القبول'],
            'tuition_fee'   => ['bn' => 'মাসিক বেতন', 'en' => 'Monthly Tuition', 'ar' => 'الرسوم الشهرية'],
        ],
        'modules' => ['students','enrollments','attendance','fees','exams','cashbook','support','syllabus','data_migration','accounting','inventory','attendance_devices','risk_alerts','admission_cycle','hifz','donations','result_sheets','period_attendance','substitution','student_leave','sms','notices','reports',
            'expenses','routine','homework','academic_calendar','hifz','promotion_tc','id_cards','admit_card',
            'behavior','health','certificates','visitors','events','parent_meeting','teacher_attendance',
            'hr_payroll','library','transport','hostel','online_class','online_quiz','scholarships',
            'alumni','fee_installment','analytics','ai_assistant','gps','cpd','multi_branch',
            'leads','online_payment','public_site','question_bank','quiz'],
        'onboarding' => ['public_site' => true, 'programs' => 'class_1_10', 'batches' => ['A'], 'fee_categories' => ['মাসিক বেতন','পরীক্ষা ফি','সেশন চার্জ']],
    ],

    'college' => [
        'label'          => ['bn' => 'কলেজ', 'en' => 'College', 'ar' => 'كلية'],
        'default_layout' => 'sidebar-classic',
        'default_preset' => 'classic-blue',          // campus-top (topnav) stays available as a token-only preset; it has no themes/ folder yet
        'roles'          => ['admin', 'teacher', 'student', 'parent', 'accountant', 'institution_staff'],
        'terms' => [
            'institution'   => ['bn' => 'কলেজ',          'en' => 'College', 'ar' => 'الكلية'],
            'program'       => ['bn' => 'শ্রেণি ও বিভাগ', 'en' => 'Class & Group', 'ar' => 'الصف والقسم'],
            'programs'      => ['bn' => 'শ্রেণি ও বিভাগ', 'en' => 'Classes & Groups', 'ar' => 'الصفوف والأقسام'],
            'batch'         => ['bn' => 'শ্রেণি-শাখা',   'en' => 'Section', 'ar' => 'الشعبة'],
            'batches'       => ['bn' => 'শ্রেণি-শাখাসমূহ', 'en' => 'Sections', 'ar' => 'الشعب'],
            'academic_year' => ['bn' => 'সেশন',          'en' => 'Session', 'ar' => 'الجلسة'],
            'enrollment'    => ['bn' => 'ভর্তি',         'en' => 'Admission', 'ar' => 'القبول'],
            'tuition_fee'   => ['bn' => 'মাসিক বেতন',    'en' => 'Monthly Tuition', 'ar' => 'الرسوم الشهرية'],
        ],
        // same as school; a college normally has no behaviour log for small children
        'modules' => ['students','enrollments','attendance','fees','exams','cashbook','support','syllabus','data_migration','accounting','inventory','attendance_devices','risk_alerts','admission_cycle','hifz','donations','result_sheets','period_attendance','substitution','student_leave','sms','notices','reports',
            'expenses','routine','homework','academic_calendar','hifz','promotion_tc','id_cards','admit_card',
            'certificates','visitors','events','teacher_attendance','hr_payroll','library','transport',
            'hostel','online_class','online_quiz','scholarships','alumni','fee_installment','analytics',
            'ai_assistant','cpd','multi_branch','leads','online_payment','public_site','question_bank','quiz'],
        'onboarding' => ['public_site' => true, 'programs' => 'hsc_groups', 'batches' => ['A'], 'fee_categories' => ['মাসিক বেতন','সেশন ফি','পরীক্ষা ফি']],
    ],

    'coaching' => [
        'label'          => ['bn' => 'কোচিং সেন্টার', 'en' => 'Coaching Center', 'ar' => 'مركز تعليمي'],
        'default_layout' => 'sidebar-mini',
        'default_preset' => 'modern-mint',
        'roles'          => ['admin', 'teacher', 'student', 'parent', 'accountant', 'institution_staff'],
        'terms' => [
            'institution'   => ['bn' => 'কোচিং',       'en' => 'Coaching', 'ar' => 'المركز التعليمي'],
            'program'       => ['bn' => 'কোর্স',       'en' => 'Course', 'ar' => 'الدورة'],
            'programs'      => ['bn' => 'কোর্সসমূহ',   'en' => 'Courses', 'ar' => 'الدورات'],
            'batch'         => ['bn' => 'ব্যাচ',       'en' => 'Batch', 'ar' => 'الدفعة'],
            'batches'       => ['bn' => 'ব্যাচসমূহ',   'en' => 'Batches', 'ar' => 'الدفعات'],
            'academic_year' => ['bn' => 'সেশন',        'en' => 'Session', 'ar' => 'الجلسة'],
            'enrollment'    => ['bn' => 'ভর্তি',       'en' => 'Enrollment', 'ar' => 'التسجيل'],
            'tuition_fee'   => ['bn' => 'মাসিক ফি',    'en' => 'Monthly Fee', 'ar' => 'الرسوم الشهرية'],
        ],
        'modules' => ['students','enrollments','attendance','fees','exams','cashbook','support','syllabus','data_migration','accounting','inventory','attendance_devices','risk_alerts','admission_cycle','result_sheets','period_attendance','substitution','student_leave','hr_payroll','teacher_attendance','donations','sms','notices','reports',
            'expenses','routine','homework','id_cards','admit_card','leads','teacher_payouts','merit_list','promotion_tc','certificates','academic_calendar',   // D210 PTC.1, CERT.1, D213 CAL.1: D80 - coaching gets every R3 module
            'online_class','online_quiz','fee_installment','analytics','ai_assistant','multi_branch',
            'online_payment','public_site','question_bank','quiz'],
        'onboarding' => ['public_site' => true, 'programs' => 'none', 'batches' => [], 'fee_categories' => ['মাসিক ফি','ভর্তি ফি','কোর্স ফি']],
    ],

    'private_batch' => [
        'label'          => ['bn' => 'প্রাইভেট ব্যাচ', 'en' => 'Private Batch', 'ar' => 'دفعة خاصة'],
        'default_layout' => 'mobile-compact',
        'default_preset' => 'tutor-lite',
        'roles'          => ['admin', 'student', 'parent', 'institution_staff'],
        'terms' => [
            'institution'   => ['bn' => 'ব্যাচ',       'en' => 'Tuition', 'ar' => 'الدرس الخاص'],
            'program'       => ['bn' => 'বিষয়',       'en' => 'Subject', 'ar' => 'المادة'],
            'programs'      => ['bn' => 'বিষয়সমূহ',   'en' => 'Subjects', 'ar' => 'المواد'],
            'batch'         => ['bn' => 'ব্যাচ',       'en' => 'Batch', 'ar' => 'الدفعة'],
            'batches'       => ['bn' => 'ব্যাচসমূহ',   'en' => 'Batches', 'ar' => 'الدفعات'],
            'academic_year' => ['bn' => 'বছর',         'en' => 'Year', 'ar' => 'السنة'],
            'enrollment'    => ['bn' => 'ভর্তি',       'en' => 'Enrollment', 'ar' => 'التسجيل'],
            'tuition_fee'   => ['bn' => 'মাসিক ফি',    'en' => 'Monthly Fee', 'ar' => 'الرسوم الشهرية'],
        ],
        'modules' => ['students','enrollments','attendance','fees','exams','cashbook','support','syllabus','data_migration','student_leave','sms','notices','reports','expenses',
            'online_payment','public_site','question_bank','quiz','teacher_payouts','online_class'],   // D231: online classes   // D223: teacher_payouts; public_site default OFF for this type; turning it on also enables 'leads' (docs/modules/public-website.md)
        'onboarding' => ['public_site' => false, 'programs' => 'default_general', 'batches' => [], 'fee_categories' => ['মাসিক ফি']],
    ],

    // D165 (1): the one platform institution of every self-registered student - no admin, no institutional modules
    'learners' => [
        'label'          => ['bn' => 'শিক্ষার্থী (নিজে নিবন্ধিত)', 'en' => 'Self-registered students', 'ar' => 'طلاب مسجلون ذاتيا'],
        'default_layout' => 'mobile-compact',
        'default_preset' => 'tutor-lite',
        'roles'          => ['student'],
        'terms' => [
            'institution'   => ['bn' => 'প্ল্যাটফর্ম', 'en' => 'Platform', 'ar' => 'المنصة'],
            'program'       => ['bn' => 'শ্রেণি',     'en' => 'Class', 'ar' => 'الصف'],
            'programs'      => ['bn' => 'শ্রেণিসমূহ', 'en' => 'Classes', 'ar' => 'الصفوف'],
            'batch'         => ['bn' => 'ব্যাচ',       'en' => 'Batch', 'ar' => 'الدفعة'],
            'batches'       => ['bn' => 'ব্যাচসমূহ',   'en' => 'Batches', 'ar' => 'الدفعات'],
            'academic_year' => ['bn' => 'বছর',         'en' => 'Year', 'ar' => 'السنة'],
            'enrollment'    => ['bn' => 'নিবন্ধন',     'en' => 'Registration', 'ar' => 'التسجيل'],
            'tuition_fee'   => ['bn' => 'ফি',          'en' => 'Fee', 'ar' => 'الرسوم'],
        ],
        'modules' => ['question_bank', 'quiz', 'ai_assistant'],   // D165 ST.6: the student AI assistant
        'onboarding' => ['public_site' => false, 'programs' => 'none', 'batches' => [], 'fee_categories' => []],
    ],

    // D390 (4) TCH.1: the one platform institution of every self-registered teacher - no admin, no institutional modules
    'teachers' => [
        'label'          => ['bn' => 'শিক্ষক (নিজে নিবন্ধিত)', 'en' => 'Self-registered teachers', 'ar' => 'معلمون مسجلون ذاتيا'],
        'default_layout' => 'sidebar-classic',   // TCH.2: the question bank needs the width on a computer; a phone gets the drawer
        'default_preset' => 'tutor-lite',
        'roles'          => ['teacher'],
        'terms' => [
            'institution'   => ['bn' => 'প্ল্যাটফর্ম', 'en' => 'Platform', 'ar' => 'المنصة'],
            'program'       => ['bn' => 'শ্রেণি',     'en' => 'Class', 'ar' => 'الصف'],
            'programs'      => ['bn' => 'শ্রেণিসমূহ', 'en' => 'Classes', 'ar' => 'الصفوف'],
            'batch'         => ['bn' => 'ব্যাচ',       'en' => 'Batch', 'ar' => 'الدفعة'],
            'batches'       => ['bn' => 'ব্যাচসমূহ',   'en' => 'Batches', 'ar' => 'الدفعات'],
            'academic_year' => ['bn' => 'বছর',         'en' => 'Year', 'ar' => 'السنة'],
            'enrollment'    => ['bn' => 'নিবন্ধন',     'en' => 'Registration', 'ar' => 'التسجيل'],
            'tuition_fee'   => ['bn' => 'ফি',          'en' => 'Fee', 'ar' => 'الرسوم'],
        ],
        'modules' => ['question_bank'],   // TCH.2: own purchases and papers
        'onboarding' => ['public_site' => false, 'programs' => 'none', 'batches' => [], 'fee_categories' => []],
    ],

    // Modules a type may include but an institution must switch on itself (institutions.settings.opt_in_modules)
    'opt_in' => ['hifz', 'donations'],
];
