<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D281 CDM.3 (docs/modules/custom-domain.md Part H): a domain bought here through Cloudflare Registrar, paid from the wallet.
// A money record (D32): never deleted; a refund is a new ledger row and a status, not an edit of the purchase.
class DomainPurchase extends Model
{
    use BelongsToInstitution;

    protected $fillable = ['institution_id', 'domain', 'institution_domain_id', 'usd_price', 'usd_renewal_price', 'usd_rate', 'fee', 'amount',
        'status', 'failure_reason', 'expires_at', 'auto_renew', 'txn_id', 'refund_txn_id', 'renewal_notified_at', 'renewal_amount',
        'renewal_txn_id', 'renewal_paid_at', 'renewal_skipped_at', 'created_by'];

    protected $casts = [
        'usd_price' => 'decimal:2', 'usd_renewal_price' => 'decimal:2', 'usd_rate' => 'decimal:4', 'fee' => 'decimal:2', 'amount' => 'decimal:2',
        'renewal_amount' => 'decimal:2', 'auto_renew' => 'boolean', 'expires_at' => 'datetime', 'renewal_notified_at' => 'datetime',
        'renewal_paid_at' => 'datetime', 'renewal_skipped_at' => 'datetime',
    ];
}
