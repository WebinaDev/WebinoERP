<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** WebinaStudio licence issuer (P2-T2): registered tenants + every signed revision. Additive, idempotent. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('studio_license_tenants')) {
            Schema::create('studio_license_tenants', function (Blueprint $table) {
                $table->unsignedBigInteger('tenant_id')->primary();
                $table->string('name', 191)->nullable();
                $table->json('domains');
                $table->json('modules');
                $table->json('limits')->nullable();
                $table->unsignedInteger('term_days')->default(30);
                $table->string('webhook_url', 500)->nullable();
                $table->unsignedBigInteger('last_revision')->default(0);
                $table->boolean('is_test')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('studio_licenses')) {
            Schema::create('studio_licenses', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('tenant_id')->index();
                $table->unsignedBigInteger('revision');
                $table->string('operation', 16); // issue|renew|revoke
                $table->string('status', 16);    // active|revoked
                $table->string('key_id', 100);
                $table->longText('envelope');    // signed JSON envelope (public, not secret)
                $table->char('payload_sha256', 64);
                $table->timestamp('issued_at');
                $table->timestamp('expires_at');
                $table->string('webhook_status', 32)->nullable();
                $table->string('requested_ip', 64)->nullable();
                $table->timestamps();
                $table->unique(['tenant_id', 'revision']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_licenses');
        Schema::dropIfExists('studio_license_tenants');
    }
};
