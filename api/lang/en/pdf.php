<?php

// I18N.md: lang/{bn,en,ar}/pdf.php - every PDF's fixed labels

return [
    'receipt' => [
        'title' => 'Tuition / Fee Receipt', 'no' => 'Receipt No', 'date' => 'Date', 'student' => 'Student', 'method' => 'Payment method',
        'item' => 'Fee / Description', 'period' => 'Period', 'paid' => 'Taka (৳)', 'total' => 'Paid',
        'roll' => 'Roll No', 'sl' => 'No.', 'in_words' => 'In words', 'collector' => 'Collector\'s signature', 'next_due' => 'Next due date', 'copy_office' => 'Office copy', 'copy_student' => 'Student copy', 'dues_total' => 'Total due', 'payer_signature' => 'Depositor\'s signature', 'payer_hint' => 'Guardian / student', 'student_id' => 'ID', 'discount' => 'Discount', 'balance' => 'Balance', 'carried_to' => 'carried to receipt :no',   // D301
        'methods' => ['cash' => 'Cash', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'card' => 'Card', 'bank_transfer' => 'Bank transfer', 'cheque' => 'Cheque'],
    ],
    'admit' => ['title' => 'Admit card', 'student' => 'Student', 'id' => 'ID', 'roll' => 'Roll', 'class' => 'Class/Course', 'subject' => 'Subject', 'datetime' => 'Date & time', 'room' => 'Room', 'center' => 'Exam centre', 'head' => 'Head of institution'],
    'idcard' => ['title' => 'Student ID card', 'id' => 'ID', 'class' => 'Class/Course', 'roll' => 'Roll', 'blood' => 'Blood group'],
    'analytics' => ['title_institution' => 'Institution analytics', 'title_batch' => 'Batch analytics', 'title_student' => 'Student analytics', 'month' => 'Monthly', 'year' => 'Yearly', 'compared' => 'compared with :label', 'figure' => 'Figure', 'this_period' => 'This period', 'previous' => 'Previous year', 'active_students' => 'Active students', 'admissions' => 'New admissions', 'students' => 'Students', 'avg_marks' => 'Average marks', 'pass_rate' => 'Pass rate', 'attendance_rate' => 'Attendance rate', 'attendance_counts' => 'Attendance', 'counts' => 'present :present · late :late · absent :absent · leave :leave', 'collected' => 'Fees collected', 'due' => 'Due', 'students_with_due' => ':n students', 'exams' => 'Exams', 'exam' => 'Exam', 'date' => 'Date', 'month_col' => 'Month', 'result' => 'Result', 'passed' => 'Passed', 'not_passed' => 'Not passed', 'subjects' => 'Subjects', 'subject' => 'Subject', 'range' => 'Lowest–highest', 'exam_count' => 'Exams', 'weak' => 'Weak', 'risk' => 'Open risk flags', 'kind' => 'Kind', 'high' => 'High', 'watch' => 'Watch', 'risk_kinds' => ['attendance' => 'Attendance', 'marks_drop' => 'Marks drop', 'dues' => 'Dues', 'combined' => 'Combined'], 'risk_raised' => 'New flags in this period: :n', 'series_month' => 'Day by day', 'series_year' => 'Month by month'],   // D248 ANL.3
    'hifz' => ['title' => 'Hifz: monthly record', 'progress' => ':paras paras · :percent% · :pages pages', 'date' => 'Date', 'kind' => 'Kind', 'range' => 'Surah:Ayah', 'pages' => 'Pages', 'quality' => 'Quality (1-5)', 'mistakes' => 'Mistakes', 'remarks' => 'Remarks', 'kinds' => ['sabaq' => 'Sabaq', 'sabqi' => 'Sabqi', 'manzil' => 'Manzil']],   // D214 MAD.1
    'seat_plan' => ['title' => 'Exam seat plan', 'room' => 'Room', 'count' => ':count students', 'seat' => 'Seat', 'roll' => 'Roll', 'id' => 'ID', 'name' => 'Name'],   // D213 CAL.3
    'routine' => ['title' => 'Class routine', 'day' => 'Day', 'days' => ['sat' => 'Saturday', 'sun' => 'Sunday', 'mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday'], 'kinds' => ['break' => 'Break', 'assembly' => 'Assembly', 'prayer' => 'Prayer', 'other' => 'Block']],
    'tabulation' => ['title' => 'Tabulation sheet', 'roll' => 'Roll', 'id' => 'ID', 'name' => 'Name', 'weighted' => 'weighted %', 'grade' => 'Grade', 'total' => 'Total %', 'position' => 'Position', 'result' => 'Result', 'passed' => 'Passed', 'failed' => 'Failed', 'class_teacher' => 'Class teacher', 'head' => 'Head of institution'],
    'marksheet' => [
        'title' => 'Marksheet', 'student' => 'Student', 'class' => 'Class/Course', 'roll' => 'Roll', 'issued' => 'Date of issue',
        'subject' => 'Subject', 'full' => 'Full marks', 'obtained' => 'Marks', 'grade' => 'Grade', 'point' => 'Grade point', 'absent' => 'Absent',
        'total' => 'Total', 'percentage' => 'Percentage', 'result' => 'Result', 'passed' => 'Passed', 'failed' => 'Failed',
        'class_teacher' => 'Class teacher', 'head' => 'Head of institution', 'guardian' => 'Guardian',
    ],
    'reports' => [
        'students' => 'Class list', 'attendance' => 'Monthly attendance', 'dues' => 'Due list', 'fees' => 'Fee collection',
        'roll' => 'Roll', 'id' => 'ID', 'name' => 'Name', 'guardian_phone' => 'Guardian phone', 'items' => 'Unpaid items', 'amount' => 'Amount',
        'total' => 'Total', 'count' => ':count student(s)', 'all' => 'All', 'empty' => 'No data', 'printed' => 'Printed',
        'legend' => 'P present, A absent, Lt late, Lv leave, H holiday',
    ],
    'consent_form' => [
        'title' => 'Guardian consent form', 'student' => 'Student', 'guardian_phone' => 'Guardian phone',
        'intro' => 'Tick the box of each item you agree to. All but the starred one are optional and can be changed later.',
        'types' => [
            'data_processing' => ['title' => 'Keeping and using the data', 'body' => "The institution keeps your child's data for admission, attendance, results and fees."],
            'sms' => ['title' => 'SMS notifications', 'body' => 'Absence, notice and reminder SMS. Payment receipts and password codes are always sent.'],
            'health_data' => ['title' => 'Health data', 'body' => 'Keeping health records.'],
        ],
        'guardian_sign' => "Guardian's name and signature", 'date' => 'Date',
        'photo_info' => 'The institution may publish photos of educational work, events and achievements on its website and in its publicity, under its own rules.',   // D364 CONS.1: information, not a consent
    ],
    'qb_omr' => ['student_id' => 'ID number', 'form_code' => 'Form code', 'set' => 'Set', 'class' => 'Class', 'roll' => 'Roll', 'subject' => 'Subject code', 'answers' => 'Answers', 'instructions' => 'Instructions', 'candidate_info' => 'Candidate information', 'name' => 'Name', 'date' => 'Date', 'exam_type' => 'Exam type', 'roll_number' => 'Roll number', 'set_code' => 'Set code', 'department' => 'Group', 'subject_name' => 'Subject', 'paper' => 'Paper', 'exam_types' => ['Daily test', 'Weekly test', 'Monthly test', 'Quiz', 'Half-yearly exam', 'Annual exam'], 'rules' => ['Use a black or blue pen.', 'Fill only one bubble for each question.', 'Keep a wrong bubble fully clean.', 'Fill the roll and set code correctly.'], 'invigilator' => 'Invigilator\'s signature', 'footer' => 'Fill the bubble completely. More than one answer cancels that answer.', 'question' => 'Q', 'answer' => 'Answer', 'mcq_answers' => 'MCQ answers'],   // D127
    'qb_paper' => ['set' => 'Set', 'time' => 'Time', 'minutes' => 'minutes', 'full_marks' => 'Full marks', 'with_answers' => 'With answers', 'answer' => 'Answer', 'choices' => 'Choices', 'true_false' => 'True / False', 'true' => 'True', 'false' => 'False', 'figure_missing' => 'figure could not be printed', 'answer_key' => 'Answer key', 'question_no' => 'Question'],   // QB.8
    'expenses' => ['title' => 'Expense ledger', 'date' => 'Date', 'category' => 'Category', 'item' => 'Description', 'method' => 'Method', 'amount' => 'Amount (BDT)', 'total' => 'Net expenses'],
    'cashbook' => ['title' => 'Daily cashbook', 'section' => 'Section', 'item' => 'Item', 'income' => 'Income', 'outflow' => 'Outflow', 'method' => 'Method', 'category' => 'Category', 'collector' => 'Collector', 'summary' => 'Summary', 'opening_cash' => 'Opening cash', 'expected_closing' => 'Expected closing', 'status' => 'Status', 'history' => 'Revision / counted cash / difference', 'cash' => 'Cash totals'],
    'inventory' => ['receipt_title' => 'Store sale receipt', 'item' => 'Item', 'qty' => 'Qty', 'price' => 'Unit price (BDT)', 'amount' => 'Amount (BDT)', 'total' => 'Total', 'stock' => 'Stock report', 'movements' => 'Stock movements', 'sales' => 'Store sales', 'valuation' => 'Stock valuation', 'code' => 'Code', 'type' => 'Type', 'date' => 'Date', 'avg_cost' => 'Average cost (BDT)', 'value' => 'Value (BDT)', 'receipt' => 'Receipt'],
    'merit' => ['title' => 'Merit list', 'full' => 'Full marks', 'rank' => 'Rank', 'student' => 'Student', 'id' => 'ID', 'roll' => 'Roll', 'batch' => 'Batch', 'total' => 'Total'],   // D161 (1)
    'roll_list' => ['title' => 'Roll list', 'roll' => 'Roll', 'student' => 'Student', 'id' => 'ID', 'group' => 'Group', 'section' => 'Section'],   // D307
    // D403 ATS.1
    'attendance_sheet' => ['report' => 'Monthly attendance report', 'taken' => 'Days taken', 'title' => 'Monthly attendance sheet', 'month' => 'Month', 'teacher' => 'Class teacher', 'students' => 'Students', 'page' => 'Page', 'holidays' => 'Holidays', 'class_days' => 'Class days',
        'weekly' => 'Weekly (:day)', 'roll' => 'Roll', 'name' => 'Name', 'total' => 'Total', 'status' => ['present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'leave' => 'Leave'],
        'sign_teacher' => 'Class teacher', 'sign_office' => 'Entered in the office (date, signature)', 'sign_head' => 'Head of institution',
        'days' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'], 'weekdays' => ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'],
        'months' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']],
];
