<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_access_notifications', function (Blueprint $table): void {
            $table->string('whatsapp_delivery_status', 16)->nullable();
            $table->unsignedBigInteger('whatsapp_status_timestamp')->nullable();
            $table->string('whatsapp_failure_code', 32)->nullable();
            $table->index(['empresa_id', 'provider_message_id'], 'portal_access_company_wamid_idx');
        });
    }

    public function down(): void
    {
        Schema::table('portal_access_notifications', function (Blueprint $table): void {
            $table->dropIndex('portal_access_company_wamid_idx');
            $table->dropColumn(['whatsapp_delivery_status', 'whatsapp_status_timestamp', 'whatsapp_failure_code']);
        });
    }
};
