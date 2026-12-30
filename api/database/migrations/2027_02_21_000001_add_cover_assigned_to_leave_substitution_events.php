<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// D366 (6), (11) LCR.2: an approver's own choice of a substitute is its own event; no row changes
return new class extends Migration
{
    private const TYPES = "'slot_created','leave_approved','nomination_set','nomination_cleared','offer_created','offer_accepted','offer_declined','cover_replaced','cover_cleared','leave_rejected','leave_cancelled','source_invalidated','substitute_leave_invalidated','source_refreshed'";

    public function up(): void
    {
        DB::statement('ALTER TABLE leave_substitution_events MODIFY event_type ENUM(' . self::TYPES . ",'cover_assigned') NOT NULL");   // guard:allow(C7) schema change, no tenant data
    }

    public function down(): void
    {
        // history is never deleted: an assignment is told as the confirmed answer it stood for
        DB::table('leave_substitution_events')->where('event_type', 'cover_assigned')->update(['event_type' => 'offer_accepted']);   // guard:allow(C7) every tenant's rows, before the value goes away
        DB::statement('ALTER TABLE leave_substitution_events MODIFY event_type ENUM(' . self::TYPES . ') NOT NULL');   // guard:allow(C7)
    }
};
