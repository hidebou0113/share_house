<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each collection day gets two reminders (#106): the evening before, and on the morning of the day.
     */
    public function up(): void
    {
        Schema::table('duty_notifications', function (Blueprint $table) {
            $table->enum('kind', ['evening', 'morning'])->default('evening')->after('garbage_type');
            $table->unique(['collection_date', 'garbage_type', 'kind']);
            $table->dropUnique(['collection_date', 'garbage_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('duty_notifications', function (Blueprint $table) {
            $table->unique(['collection_date', 'garbage_type']);
            $table->dropUnique(['collection_date', 'garbage_type', 'kind']);
            $table->dropColumn('kind');
        });
    }
};
