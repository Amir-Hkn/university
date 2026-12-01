<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE otp_challenges
                DROP CONSTRAINT otp_login_user_check,

                ADD CONSTRAINT otp_login_user_check
                    CHECK (
                        purpose <> 'login'
                        OR user_id IS NOT NULL
                        OR (
                            invalidated_at IS NOT NULL
                            AND consumed_at IS NULL
                            AND secret_verifier IS NULL
                        )
                    )
        SQL);
    }

    public function down(): void
    {
        DB::statement(
            'LOCK TABLE otp_challenges IN ACCESS EXCLUSIVE MODE'
        );

        if (
            DB::table('otp_challenges')
                ->where('purpose', 'login')
                ->whereNull('user_id')
                ->exists()
        ) {
            throw new RuntimeException(
                'Cannot restore the previous login OTP constraint while decoy challenges exist.'
            );
        }

        DB::statement(<<<'SQL'
            ALTER TABLE otp_challenges
                DROP CONSTRAINT otp_login_user_check,

                ADD CONSTRAINT otp_login_user_check
                    CHECK (
                        purpose <> 'login'
                        OR user_id IS NOT NULL
                    )
        SQL);
    }
};
