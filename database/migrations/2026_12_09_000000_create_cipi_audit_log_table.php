<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The audit trail of the API (1.57.0): one row per request that changes
 * something, reads a secret or is refused — hash-chained (`prev_hash`, `hash`),
 * and sent to syslog as cipi-api, where Cipi keeps a copy root's own.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cipi_audit_log', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('seq')->unique();
            // UTC, 'Y-m-d H:i:s' — whatever the application's time zone.
            $table->string('created_at', 19)->index();
            $table->string('event', 32);
            $table->string('method', 8);
            $table->string('path', 255);
            $table->unsignedSmallInteger('status');
            $table->unsignedBigInteger('token_id')->nullable();
            $table->string('token_name', 255)->nullable()->index();
            $table->string('ip', 45)->nullable();
            $table->string('actor', 190)->nullable();
            $table->string('app', 64)->nullable()->index();
            $table->string('job_id', 64)->nullable();
            $table->text('record');
            $table->char('prev_hash', 64)->nullable();
            $table->char('hash', 64);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cipi_audit_log');
    }
};
