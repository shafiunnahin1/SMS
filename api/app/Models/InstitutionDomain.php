<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D270 CDM.1 (docs/modules/custom-domain.md "State Machine"): an institution's own domain. Only `active` resolves a tenant;
// `cloudflare_hostname_id` is the Cloudflare for SaaS custom hostname that proves ownership and holds the certificate.
class InstitutionDomain extends Model
{
    use BelongsToInstitution;

    public const STATUSES = ['pending_dns', 'dns_verified', 'active', 'failed', 'disabled'];

    protected $fillable = ['institution_id', 'domain', 'is_primary', 'status', 'verification_method', 'check_attempts', 'last_checked_at',
        'failure_reason', 'cloudflare_hostname_id', 'dns_verified_at', 'activated_at', 'ssl_issued_at', 'created_by', 'approved_by'];

    protected $hidden = ['cloudflare_hostname_id'];

    protected $casts = [
        'is_primary' => 'boolean', 'check_attempts' => 'integer', 'last_checked_at' => 'datetime', 'dns_verified_at' => 'datetime',
        'activated_at' => 'datetime', 'ssl_issued_at' => 'datetime',
    ];
}
