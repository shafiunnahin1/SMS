<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D273 RM.1: a phone a user signed in on (mobile-app.md section 3). The push token is hidden from every array / JSON form (D38).
class MobileDevice extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'user_id', 'device_uuid', 'platform', 'app_version'];
    protected $hidden = ['push_token'];
    protected $casts = [
        'push_token_updated_at' => 'datetime', 'last_sync_at' => 'datetime', 'last_seen_at' => 'datetime', 'revoked_at' => 'datetime',
    ];

    public function user() { return $this->belongsTo(User::class); }

    public function isRevoked(): bool { return $this->revoked_at !== null; }
}
