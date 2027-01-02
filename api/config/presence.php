<?php

// D383 WIFI.1: attendance by the institution's Wi-Fi router. What an institution sets itself is in institutions.settings.presence
// (App\Services\Presence\PresenceSettings); these are the platform's own limits.
return [
    'window_minutes' => 5,          // leaving together: within this many minutes of one another
    'network_min_phones' => 3,      // fewer phones than this say nothing about the network
    'network_ratio' => 0.5,         // more than this part of the phones present
    'network_hold_minutes' => 60,   // so long a leaving together waits for the phones to come back, before it counts as going home
    'clock_tolerance_seconds' => 300,
    'fresh_seconds' => 120,         // the public address is kept only from an event this new
    'browser_minutes' => 15,        // WIFI.3: a browser is at the school when a phone on the router showed the same public address this recently
    'max_age_days' => 7,            // an older event is not taken any more
    'settle_hours' => 3,            // presence:settle looks at the days of events received within this time
    'twin_seconds' => 30, 'twin_days' => 5, 'twin_window_days' => 14,   // two phones that keep coming and going at the same moment
    'keep_days' => 365,             // raw events (D383 (13)); the attendance rows stay
];
