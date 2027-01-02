<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D281 CDM.3 (docs/modules/custom-domain.md Part H, docs/database/schema.sql): a domain bought from the Domain page through
// Cloudflare Registrar (the platform account), paid from the institution wallet; its yearly renewal is paid the same way.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domain_purchases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->string('domain', 191);
            $table->unsignedBigInteger('institution_domain_id')->nullable();
            $table->decimal('usd_price', 10, 2);
            $table->decimal('usd_renewal_price', 10, 2);
            $table->decimal('usd_rate', 10, 4);
            $table->decimal('fee', 10, 2);
            $table->decimal('amount', 10, 2);
            $table->enum('status', ['pending', 'registered', 'failed', 'refunded', 'expired'])->default('pending');
            $table->string('failure_reason', 255)->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->boolean('auto_renew')->default(0);
            $table->unsignedBigInteger('txn_id')->nullable();
            $table->unsignedBigInteger('refund_txn_id')->nullable();
            $table->timestamp('renewal_notified_at')->nullable();
            $table->decimal('renewal_amount', 10, 2)->nullable();
            $table->unsignedBigInteger('renewal_txn_id')->nullable();
            $table->timestamp('renewal_paid_at')->nullable();
            $table->timestamp('renewal_skipped_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable();
            $table->foreign('institution_id')->references('id')->on('institutions');
            $table->foreign('institution_domain_id')->references('id')->on('institution_domains')->nullOnDelete();
            $table->foreign('txn_id')->references('id')->on('sms_credit_transactions');
            $table->foreign('refund_txn_id')->references('id')->on('sms_credit_transactions');
            $table->foreign('renewal_txn_id')->references('id')->on('sms_credit_transactions');
            $table->index(['institution_id', 'status'], 'idx_domain_purchases_institution');
            $table->index('domain', 'idx_domain_purchases_domain');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('domain_purchases');
    }
};
