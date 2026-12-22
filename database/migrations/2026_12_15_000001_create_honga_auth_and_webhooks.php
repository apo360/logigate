<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('honga_user_id')->nullable()->unique();
            $table->unsignedBigInteger('honga_profile_version')->default(0);
            $table->timestamp('honga_disabled_at')->nullable();
        });
        Schema::create('honga_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('central_session_id')->nullable()->index();
            $table->text('access_token')->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('honga_webhooks', function (Blueprint $table) {
            $table->id();
            $table->string('channel', 20);
            $table->string('event', 100);
            $table->string('event_id', 64);
            $table->longText('payload');
            $table->timestamp('processed_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamps();
            $table->unique(['channel', 'event_id']);
            $table->index(['processed_at', 'created_at']);
        });
        Schema::table('pagamento_onlines', function (Blueprint $table) {
            $table->unsignedBigInteger('honga_factura_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('pagamento_onlines', fn (Blueprint $table) => $table->dropColumn('honga_factura_id'));
        Schema::dropIfExists('honga_webhooks');
        Schema::dropIfExists('honga_sessions');
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn([
            'honga_user_id', 'honga_profile_version', 'honga_disabled_at',
        ]));
    }
};
