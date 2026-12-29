<?php

// D218 WAL.1
return [
    'requested' => 'The top-up request is filed; the money is added to the wallet after it is checked.',
    'approved_title' => 'Wallet top-up approved',
    'approved_body' => '৳:amount was added to the wallet.',
    'rejected_title' => 'Wallet top-up rejected',
    'rejected_body' => 'The request for ৳:amount was not accepted. Reason: :reason',
    'invoice_title' => 'Subscription invoice',
    'invoice_body' => 'Invoice :number: ৳:total paid.',
    'grace_title' => 'Subscription period ended',
    'grace_body' => 'The :module module period has ended. Pay from the wallet within :days days or it becomes read-only.',
    // D320 BIL.1
    'renew_short_title' => 'Automatic renewal could not be paid',
    'renew_short_body' => 'The wallet holds ৳:balance but the renewal needs ৳:total. Top up the wallet; the renewal is tried again every day.',
    'renew_remind_title' => 'Subscription renews soon',
    'renew_remind_body' => 'In :days days ৳:total will be taken from the wallet to renew your modules. Wallet balance: ৳:balance.',
    'renew_remind_off_body' => 'Your modules\' period ends in :days days (renewal ৳:total). Automatic renewal is off: pay from the wallet before the period ends.',
    // D380 WEX.1: the expense row of a recharge, and the SMS to the Super Admin about a manual request
    'expense_title' => 'SN-LMS wallet recharge',
    'request_sms' => 'SN-LMS: wallet recharge request from :institution. Amount: :amount, by :method. Please approve.',
    'request_sms_student' => 'SN-LMS: wallet recharge request from a student of :institution. Amount: :amount, by :method. Please approve.',
    'request_sms_no_amount' => 'see the receipt',
    'methods' => ['bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket', 'upay' => 'Upay', 'bank' => 'bank', 'bangla_qr' => 'Bangla QR', 'other' => 'other'],
    // D390 GIFT.1
    'cash_title' => 'Wallet top-up in cash',
    'cash_body' => '৳:amount taken in cash was added to the wallet. The balance is now ৳:balance.',
    'cash_back_title' => 'Cash top-up corrected',
    'cash_back_body' => '৳:amount of a wrong top-up was taken back from the wallet. The balance is now ৳:balance. Reason: :reason',
];
