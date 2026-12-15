<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_access_notifications', function (Blueprint $table): void {
            // Existing links keep their original semantics until expiry.
            $table->string('auth_method', 8)->default('link');
            $table->unsignedInteger('otp_generation')->default(0);
            $table->unsignedInteger('otp_failures')->default(0);
            $table->string('otp_hash', 64)->nullable();
            $table->timestamp('otp_verified_at')->nullable();
            $table->string('setup_grant_hash', 64)->nullable();
            $table->timestamp('setup_grant_expires_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('portal_access_notifications', function (Blueprint $table): void {
            $table->dropColumn(['auth_method', 'otp_generation', 'otp_failures', 'otp_hash', 'otp_verified_at', 'setup_grant_hash', 'setup_grant_expires_at']);
        });
    }
};
