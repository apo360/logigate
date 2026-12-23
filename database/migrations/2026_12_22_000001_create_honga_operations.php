<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('honga_operations', function (Blueprint $table) {
            $table->id();
            $table->string('purpose', 30);
            $table->unsignedBigInteger('subject_id');
            $table->unsignedBigInteger('empresa_id');
            $table->uuid('request_key')->unique();
            $table->text('payload');
            $table->string('remote_id')->nullable();
            $table->timestamps();
            $table->unique(['purpose', 'subject_id']);
        });
        Schema::table('pagamento_onlines', function (Blueprint $table) {
            $table->string('provider', 30)->default('appypay')->index();
        });
    }

    public function down(): void
    {
        Schema::table('pagamento_onlines', fn (Blueprint $table) => $table->dropColumn('provider'));
        Schema::dropIfExists('honga_operations');
    }
};
