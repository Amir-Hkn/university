<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->foreignId('family_id')->constrained('refresh_token_families')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->unsignedBigInteger('access_token_id')->unique();
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampTz('created_at');
        });

        DB::statement(
            'CREATE UNIQUE INDEX refresh_tokens_one_unconsumed_per_family
             ON refresh_tokens (family_id)
             WHERE consumed_at IS NULL'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('refresh_tokens');
    }
};
