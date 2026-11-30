<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('external_product_mappings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('empresa_id')->constrained('empresas')->restrictOnDelete();
            $table->foreignId('empresa_integracao_id')->constrained('empresa_integracoes')->restrictOnDelete();
            $table->foreignId('produto_id')->constrained('produtos')->restrictOnDelete();
            $table->string('provider')->default('hongayetu_facturacao');
            $table->string('product_type', 1);
            $table->unsignedBigInteger('external_product_id');
            $table->string('external_product_name')->nullable();
            $table->string('external_product_code')->nullable();
            $table->json('external_payload')->nullable();
            $table->json('request_payload')->nullable();
            $table->json('response_payload')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['empresa_id', 'empresa_integracao_id', 'produto_id', 'provider'], 'external_product_local_unique');
            // Products and services may have the same numeric ID in the API.
            $table->unique(['empresa_integracao_id', 'product_type', 'external_product_id'], 'external_product_remote_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_product_mappings');
    }
};
