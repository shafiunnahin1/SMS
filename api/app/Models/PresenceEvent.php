<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D383 WIFI.1: a phone joined or left a router of the institution. Append-only; only presence:prune removes rows (after a year). As sensitive as payroll (D33).
class PresenceEvent extends Model
{
    use BelongsToInstitution;

    public const UPDATED_AT = null;
    protected $fillable = ['institution_id', 'user_id', 'event', 'occurred_at', 'received_at', 'source', 'presence_network_id', 'mobile_device_id', 'client_uuid', 'clock_suspect'];
    protected $casts = ['occurred_at' => 'datetime', 'received_at' => 'datetime', 'clock_suspect' => 'boolean'];
}
