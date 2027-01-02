<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D383 WIFI.1: a Wi-Fi router of the institution. Matching is by `bssid`; the public address is only the latest one (for WIFI.3).
class PresenceNetwork extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;
    protected $fillable = ['institution_id', 'bssid', 'ssid', 'label', 'registered_by', 'registered_at'];
    protected $hidden = ['last_ipv4', 'last_ipv4_at', 'last_ipv6', 'last_ipv6_at'];
    protected $casts = ['registered_at' => 'datetime', 'revoked_at' => 'datetime', 'last_ipv4_at' => 'datetime', 'last_ipv6_at' => 'datetime'];

    public function scopeActive($q) { return $q->whereNull('revoked_at'); }
}
