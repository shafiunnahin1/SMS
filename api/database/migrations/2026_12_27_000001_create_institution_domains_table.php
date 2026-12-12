<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// D270 CDM.1 (docs/modules/custom-domain.md, docs/ops/custom-domain-cloudflare-saas.md, docs/database/schema.sql):
// an institution's own domains; `cloudflare_hostname_id` is the Cloudflare for SaaS custom hostname that proves ownership
// and carries the certificate. Only an `active` row resolves a tenant.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institution_domains', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('institution_id');
            $table->string('domain', 191)->unique();
            $table->boolean('is_primary')->nullable()->default(0);
            $table->enum('status', ['pending_dns', 'dns_verified', 'active', 'failed', 'disabled'])->nullable()->default('pending_dns');
            $table->enum('verification_method', ['cname', 'a'])->nullable();
            $table->integer('check_attempts')->nullable()->default(0);
            $table->timestamp('last_checked_at')->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->string('cloudflare_hostname_id', 64)->nullable()->unique();
            $table->timestamp('dns_verified_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('ssl_issued_at')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('created_at')->nullable()->useCurrent();
            $table->timestamp('updated_at')->nullable();
            $table->foreign('institution_id')->references('id')->on('institutions');
            $table->index(['institution_id', 'status'], 'idx_domains_institution');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('institution_domains');
    }
};
