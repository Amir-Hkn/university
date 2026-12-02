<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX ivc_one_current_case_per_user_unique
            ON identity_verification_cases (user_id)
            WHERE status IN (
                'draft',
                'submitted',
                'approved'
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            DROP INDEX IF EXISTS ivc_one_current_case_per_user_unique
        SQL);
    }
};
