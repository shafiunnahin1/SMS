<?php

namespace App\Models;

use App\Traits\BelongsToInstitution;
use Illuminate\Database\Eloquent\Model;

// D374 (5) CPL.2: one SMS for many people. `scheduled_at` = when it goes (or went); its SMS are the sms_logs rows with this campaign_id.
class SmsCampaign extends Model
{
    use BelongsToInstitution;

    public $timestamps = false;

    protected $fillable = ['institution_id', 'kind', 'title', 'template_id', 'body', 'audience', 'status', 'scheduled_at', 'total_recipients', 'sent_count',
        'failed_count', 'segments_total', 'created_by', 'finished_at'];

    protected $casts = ['audience' => 'array', 'scheduled_at' => 'datetime', 'created_at' => 'datetime', 'finished_at' => 'datetime', 'template_id' => 'integer',
        'total_recipients' => 'integer', 'sent_count' => 'integer', 'failed_count' => 'integer', 'segments_total' => 'integer'];
}
