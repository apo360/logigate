<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('portal_access_notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('empresa_id')->index();
            $table->unsignedBigInteger('customer_id')->index();
            $table->unsignedBigInteger('cliente_portal_id')->index();
            $table->string('operation', 16);
            $table->string('credential_version', 64);
            $table->string('token_hash', 64);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->string('recipient', 20)->nullable();
            $table->string('status', 32)->index();
            $table->unsignedInteger('attempt')->default(1);
            $table->timestamp('attempted_at')->nullable();
            $table->timestamp('accepted_at')->nullable();
            $table->string('provider_message_id')->nullable();
            $table->string('failure_code', 48)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_access_notifications');
    }
};
