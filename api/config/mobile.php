<?php

// D273 / D276 RM: the mobile app's server settings (docs/modules/mobile-app.md sections 4 and 8).
return [
    // An app below this version gets 426 app_update_required (section 8 (2)). Raised by the operator when an app release must be forced.
    'min_app_version' => env('MOBILE_MIN_APP_VERSION', '1.0.0'),

    'sync' => [
        'cursor_max_days'  => (int) env('MOBILE_SYNC_CURSOR_MAX_DAYS', 30),   // an older cursor answers 410 cursor_expired: snapshot again
        'page_size'        => 500,                                            // rows per snapshot page
        'attendance_days'  => 120,                                            // attendance kept on the phone (the current term, about four months)
    ],
];
