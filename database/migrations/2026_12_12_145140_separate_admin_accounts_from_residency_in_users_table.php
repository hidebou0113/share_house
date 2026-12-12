<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ROLE_RESIDENCY_CHECK = 'users_role_residency_check';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE users MODIFY move_in_date DATE NULL');

        // Administrator accounts are operators, not residents, so they keep no residency dates.
        DB::statement(<<<'SQL'
            UPDATE users
            SET move_in_date = NULL, move_out_date = NULL
            WHERE role = 'admin'
        SQL);

        DB::statement(sprintf(
            <<<'SQL'
                ALTER TABLE users ADD CONSTRAINT %s CHECK (
                    (role = 'resident' AND move_in_date IS NOT NULL)
                    OR (role = 'admin' AND move_in_date IS NULL AND move_out_date IS NULL)
                )
            SQL,
            self::ROLE_RESIDENCY_CHECK,
        ));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement(sprintf(
            'ALTER TABLE users DROP CHECK %s',
            self::ROLE_RESIDENCY_CHECK,
        ));

        DB::statement(<<<'SQL'
            UPDATE users
            SET move_in_date = COALESCE(DATE(created_at), CURRENT_DATE)
            WHERE move_in_date IS NULL
        SQL);

        DB::statement('ALTER TABLE users MODIFY move_in_date DATE NOT NULL');
    }
};
