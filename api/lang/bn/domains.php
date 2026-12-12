<?php

// D281 CDM.3: buying a domain through Cloudflare Registrar, paid from the wallet
return [
    'reason' => [
        'extension_not_supported' => 'এই extension (যেমন .bd) এখানে বিক্রি হয় না; অন্য জায়গা থেকে কিনে যোগ করুন।',
        'extension_not_supported_via_api' => 'এই extension এখানে বিক্রি হয় না; অন্য জায়গা থেকে কিনে যোগ করুন।',
        'extension_disallows_registration' => 'এই extension এখন রেজিস্ট্রেশন করা যায় না।',
        'domain_premium' => 'এটি premium নাম, এখানে বিক্রি হয় না।',
        'domain_unavailable' => 'এই ডোমেইন অন্য কেউ আগেই নিয়েছে।',
        'price_unavailable' => 'এর দাম এখন পাওয়া যাচ্ছে না।',
    ],
    'refunded_title' => 'ডোমেইন কেনা হয়নি: টাকা ফেরত',
    'refunded_body' => ':domain রেজিস্ট্রেশন করা যায়নি। পুরো টাকা ওয়ালেটে ফেরত দেওয়া হয়েছে।',
    'renew_soon_title' => 'ডোমেইন নবায়নের সময় আসছে',
    'renew_soon_body' => ':domain-এর মেয়াদ :date-এ শেষ। ওয়ালেটে যথেষ্ট টাকা রাখুন; ৪৫ দিন আগে সেখান থেকে নবায়নের টাকা কাটা হবে।',
    'renew_paid_title' => 'ডোমেইন নবায়নের টাকা দেওয়া হয়েছে',
    'renew_paid_body' => ':domain-এর নবায়নের টাকা ওয়ালেট থেকে কাটা হয়েছে।',
    'renew_skipped_title' => 'ডোমেইন নবায়ন হবে না',
    'renew_skipped_body' => ':domain-এর জন্য ওয়ালেটে যথেষ্ট টাকা ছিল না। :date থেকে এটি কাজ করবে না; ডিফল্ট ঠিকানা চালু থাকবে।',
    'expired_title' => 'ডোমেইনের মেয়াদ শেষ',
    'expired_body' => ':domain-এর মেয়াদ শেষ, এটি দিয়ে আর সাইট খুলবে না। ডিফল্ট ঠিকানা চালু থাকবে।',
    'expired_reason' => 'ডোমেইনের রেজিস্ট্রেশনের মেয়াদ শেষ।',
    'stray_title' => 'ডোমেইনের auto-renew বন্ধ করা হয়েছে',
    'stray_body' => ':domain-এর auto-renew ওয়ালেটের টাকা ছাড়াই চালু পাওয়া গেছে, তাই বন্ধ করা হয়েছে।',
];
