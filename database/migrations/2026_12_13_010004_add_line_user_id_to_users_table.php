<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // The LINE user ID that receives this account's duty reminders. One LINE account links to one user.
            $table->string('line_user_id', 33)->nullable()->unique()->after('email');
        });

        // LINE user IDs are "U" followed by 32 lowercase hexadecimal characters.
        DB::statement(<<<'SQL'
            ALTER TABLE users
                ADD CONSTRAINT users_line_user_id_format_check
                    CHECK (line_user_id IS NULL OR REGEXP_LIKE(line_user_id, '^U[0-9a-f]{32}$', 'c'))
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CHECK users_line_user_id_format_check');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['line_user_id']);
            $table->dropColumn('line_user_id');
        });
    }
};
