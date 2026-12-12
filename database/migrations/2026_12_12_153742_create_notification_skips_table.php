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
        Schema::create('notification_skips', function (Blueprint $table) {
            $table->id();
            // A collection day on which no reminder is sent, such as a holiday without collection.
            $table->date('collection_date')->unique();
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        // MySQL DAYOFWEEK: 1 = Sunday, so 3 = Tuesday, 4 = Wednesday and 6 = Friday.
        DB::statement(<<<'SQL'
            ALTER TABLE notification_skips
                ADD CONSTRAINT notification_skips_collection_day_check
                    CHECK (DAYOFWEEK(collection_date) IN (3, 4, 6))
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_skips');
    }
};
