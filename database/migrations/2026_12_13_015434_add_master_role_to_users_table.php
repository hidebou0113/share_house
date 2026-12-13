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
        DB::statement(sprintf('ALTER TABLE users DROP CHECK %s', self::ROLE_RESIDENCY_CHECK));
        DB::statement("ALTER TABLE users MODIFY role ENUM('master', 'admin', 'resident') NOT NULL DEFAULT 'resident'");

        // The master and administrator accounts are operators, not residents, so they keep no residency dates.
        DB::statement(sprintf(
            <<<'SQL'
                ALTER TABLE users ADD CONSTRAINT %s CHECK (
                    (role = 'resident' AND move_in_date IS NOT NULL)
                    OR (role IN ('master', 'admin') AND move_in_date IS NULL AND move_out_date IS NULL)
                )
            SQL,
            self::ROLE_RESIDENCY_CHECK,
        ));

        // 1 for the master account and NULL for every other account, so a unique index allows one master only.
        DB::statement(<<<'SQL'
            ALTER TABLE users
                ADD COLUMN master_marker TINYINT
                    AS (IF(role = 'master', 1, NULL)) VIRTUAL
                    INVISIBLE,
                ADD UNIQUE INDEX users_master_marker_unique (master_marker)
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP INDEX users_master_marker_unique, DROP COLUMN master_marker');
        DB::statement(sprintf('ALTER TABLE users DROP CHECK %s', self::ROLE_RESIDENCY_CHECK));
        DB::statement("UPDATE users SET role = 'admin' WHERE role = 'master'");
        DB::statement("ALTER TABLE users MODIFY role ENUM('admin', 'resident') NOT NULL DEFAULT 'resident'");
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
};
