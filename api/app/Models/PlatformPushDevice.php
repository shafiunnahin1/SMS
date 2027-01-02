<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// D378 (5) WPUSH.3: a browser of one of the platform's own people (no institution_id, like PlatformSetting). An institution's people are in
// MobileDevice. The push token is hidden from every array / JSON form (D38).
class PlatformPushDevice extends Model
{
    protected $fillable = ['user_id', 'device_uuid', 'app_version', 'last_seen_at'];
    protected $hidden = ['push_token'];
    protected $casts = ['push_token_updated_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }
}
