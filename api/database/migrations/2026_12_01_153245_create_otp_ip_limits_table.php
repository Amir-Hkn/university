<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('otp_ip_limits', function (Blueprint $table) {
            $table->string('bucket', 16);
            $table->string('ip_hash', 64);
            $table->unsignedInteger('hits');
            $table->bigInteger('expires_at')->index();
            $table->primary([
                'bucket',
                'ip_hash',
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('otp_ip_limits');
    }
};
