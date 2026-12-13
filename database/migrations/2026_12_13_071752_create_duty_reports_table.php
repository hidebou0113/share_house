<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The assignee's report that the garbage of a collection day was put out (#106), one per day.
     */
    public function up(): void
    {
        Schema::create('duty_reports', function (Blueprint $table) {
            $table->id();
            $table->date('collection_date')->unique();
            $table->foreignId('duty_assignment_id')->constrained()->restrictOnDelete();
            // The resident who pressed the button: the week's assignee.
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('reported_at');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('duty_reports');
    }
};
