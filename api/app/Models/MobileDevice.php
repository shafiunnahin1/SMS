<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D273 RM.1: a phone a user signed in on (mobile-app.md section 3). The push token is hidden from every array / JSON form (D38).
class MobileDevice extends Model
{
    use BelongsToInstitution;

    // D386 (3) SND.1: from this version on the IPS Live app for Android has the notification channel with sound and vibration
    public const ALERTS_FROM = '1.2.0';
    public const WEB = 'web';   // D378 WPUSH.1: a browser that holds a push token; it never signs in through the mobile API

    protected $fillable = ['institution_id', 'user_id', 'device_uuid', 'platform', 'app_version'];
    protected $hidden = ['push_token', 'attendance_key_hash', 'attendance_salt'];
    protected $casts = [
        'push_token_updated_at' => 'datetime', 'last_sync_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime',
        'attendance_status_at' => 'datetime', 'attendance_location_on' => 'boolean', 'attendance_state_at' => 'datetime', 'attendance_seen_at' => 'datetime',   // D383 WIFI.1
    ];

    public function user() { return $this->belongsTo(User::class); }

    /** phones only: a browser is no part of the mobile API */
    public function scopePhones($q) { return $q->where('platform', '!=', self::WEB); }

    public function isBrowser(): bool { return $this->platform === self::WEB; }

    public function hasAlerts(): bool { return $this->platform === 'android' && version_compare((string) $this->app_version, self::ALERTS_FROM, '>='); }

    public function isRevoked(): bool { return $this->revoked_at !== null; }
}
