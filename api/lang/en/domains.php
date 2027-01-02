<?php

// D281 CDM.3: buying a domain through Cloudflare Registrar, paid from the wallet
return [
    'reason' => [
        'extension_not_supported' => 'this extension (such as .bd) is not sold here; buy it elsewhere and add it.',
        'extension_not_supported_via_api' => 'this extension is not sold here; buy it elsewhere and add it.',
        'extension_disallows_registration' => 'this extension cannot be registered right now.',
        'domain_premium' => 'this is a premium name and is not sold here.',
        'domain_unavailable' => 'someone already owns this domain.',
        'price_unavailable' => 'its price is not available right now.',
    ],
    'refunded_title' => 'Domain not bought: money returned',
    'refunded_body' => ':domain could not be registered. The full amount was returned to the wallet.',
    'renew_soon_title' => 'Domain renewal coming up',
    'renew_soon_body' => ':domain expires on :date. Keep enough money in the wallet; the renewal is paid from it 45 days before.',
    'renew_paid_title' => 'Domain renewal paid',
    'renew_paid_body' => 'The renewal of :domain was paid from the wallet.',
    'renew_skipped_title' => 'Domain will not be renewed',
    'renew_skipped_body' => 'The wallet did not have enough money for :domain. It stops working on :date; the default address keeps working.',
    'expired_title' => 'Domain expired',
    'expired_body' => ':domain has expired and no longer opens the site. The default address keeps working.',
    'expired_reason' => 'The domain registration expired.',
    'stray_title' => 'Domain auto-renew switched off',
    'stray_body' => 'Auto-renew of :domain was found on without a wallet payment and was switched off.',
];
