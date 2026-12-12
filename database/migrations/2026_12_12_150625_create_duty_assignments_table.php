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
        Schema::create('duty_assignments', function (Blueprint $table) {
            $table->id();
            // The Monday of the week. One assignment per week, stored as a fact and never recalculated.
            $table->date('week_start_date')->unique();
            // Memberships are closed rather than deleted, so the assignment keeps its member.
            $table->foreignId('rotation_membership_id')->constrained()->restrictOnDelete();
            $table->timestamps();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE duty_assignments
                ADD CONSTRAINT duty_assignments_week_start_monday_check
                    CHECK (DAYOFWEEK(week_start_date) = 2)
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('duty_assignments');
    }
};
