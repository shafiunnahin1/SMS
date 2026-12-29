<?php

// D218 WAL.1
return [
    'requested' => 'রিচার্জের অনুরোধ জমা হয়েছে; যাচাইয়ের পর ওয়ালেটে টাকা যোগ হবে।',
    'approved_title' => 'ওয়ালেট রিচার্জ অনুমোদিত',
    'approved_body' => '৳:amount ওয়ালেটে যোগ হয়েছে।',
    'rejected_title' => 'ওয়ালেট রিচার্জ প্রত্যাখ্যাত',
    'rejected_body' => '৳:amount এর অনুরোধ গ্রহণ করা হয়নি। কারণ: :reason',
    'invoice_title' => 'সাবস্ক্রিপশন বিল',
    'invoice_body' => 'বিল :number: ৳:total পরিশোধিত।',
    'grace_title' => 'সাবস্ক্রিপশনের মেয়াদ শেষ',
    'grace_body' => ':module মডিউলের মেয়াদ শেষ। :days দিনের মধ্যে ওয়ালেট থেকে পরিশোধ না করলে এটি শুধু-দেখা অবস্থায় যাবে।',
    // D320 BIL.1
    'renew_short_title' => 'স্বয়ংক্রিয় নবায়নের টাকা কাটা যায়নি',
    'renew_short_body' => 'ওয়ালেটে আছে ৳:balance, নবায়নে লাগবে ৳:total। ওয়ালেট রিচার্জ করুন; প্রতিদিন আবার চেষ্টা করা হবে।',
    'renew_remind_title' => 'সাবস্ক্রিপশন শিগগির নবায়ন হবে',
    'renew_remind_body' => ':days দিন পর মডিউল নবায়নের জন্য ওয়ালেট থেকে ৳:total কাটা হবে। ওয়ালেটে আছে ৳:balance।',
    'renew_remind_off_body' => ':days দিন পর মডিউলের মেয়াদ শেষ হবে (নবায়ন ৳:total)। স্বয়ংক্রিয় নবায়ন বন্ধ: মেয়াদ শেষের আগে ওয়ালেট থেকে পরিশোধ করুন।',
    // D380 WEX.1: the expense row of a recharge, and the SMS to the Super Admin about a manual request
    'expense_title' => 'SN-LMS ওয়ালেট রিচার্জ',
    'request_sms' => 'SN-LMS: :institution ওয়ালেট রিচার্জের অনুরোধ দিয়েছে। টাকা: :amount, মাধ্যম: :method। অনুমোদন করুন।',
    'request_sms_student' => 'SN-LMS: :institution-এর একজন শিক্ষার্থী ওয়ালেট রিচার্জের অনুরোধ দিয়েছে। টাকা: :amount, মাধ্যম: :method। অনুমোদন করুন।',
    'request_sms_no_amount' => 'রসিদে দেখুন',
    'methods' => ['bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'rocket' => 'রকেট', 'upay' => 'উপায়', 'bank' => 'ব্যাংক', 'bangla_qr' => 'বাংলা QR', 'other' => 'অন্যান্য'],
    // D390 GIFT.1
    'cash_title' => 'ক্যাশে ওয়ালেট রিচার্জ',
    'cash_body' => 'ক্যাশ নিয়ে ৳:amount ওয়ালেটে যোগ করা হয়েছে। এখন ব্যালেন্স ৳:balance।',
    'cash_back_title' => 'ওয়ালেটের ক্যাশ রিচার্জ সংশোধন',
    'cash_back_body' => 'ভুল রিচার্জের ৳:amount ওয়ালেট থেকে ফেরত নেওয়া হয়েছে। এখন ব্যালেন্স ৳:balance। কারণ: :reason',
];
