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
        Schema::create('rotation_memberships', function (Blueprint $table) {
            $table->id();
            // Users are never deleted, so a membership keeps pointing at its user for the duty history.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            // A position is never reused; a new or returning member is appended to the end of the order.
            $table->unsignedInteger('position')->unique();
            // Half-open period on Monday-based weeks: active from the starts_on week, inactive from the ends_on week.
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            // Only one open membership (ends_on IS NULL) per user.
            $table->unsignedBigInteger('open_user_id')
                ->nullable()
                ->virtualAs('IF(ends_on IS NULL, user_id, NULL)')
                ->unique();
            $table->timestamps();

            $table->index(['starts_on', 'ends_on']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE rotation_memberships
                ADD CONSTRAINT rotation_memberships_starts_on_monday_check
                    CHECK (DAYOFWEEK(starts_on) = 2),
                ADD CONSTRAINT rotation_memberships_ends_on_monday_check
                    CHECK (ends_on IS NULL OR DAYOFWEEK(ends_on) = 2),
                ADD CONSTRAINT rotation_memberships_period_check
                    CHECK (ends_on IS NULL OR ends_on > starts_on)
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rotation_memberships');
    }
};
