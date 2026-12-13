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
        Schema::create('duty_notifications', function (Blueprint $table) {
            $table->id();
            // The collection day the reminder is about; it is sent the evening before.
            $table->date('collection_date');
            $table->enum('garbage_type', ['burnable', 'plastic']);
            // The week's assignment and the resident it was sent to, kept as they were when the reminder was made.
            $table->foreignId('duty_assignment_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['pending', 'sent', 'failed'])->default('pending');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->string('last_error', 500)->nullable();
            // Made once when the row is created and sent on every attempt, so LINE never delivers it twice.
            $table->char('line_retry_key', 36)->unique();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['collection_date', 'garbage_type']);
            $table->index(['status', 'collection_date']);
        });

        // MySQL DAYOFWEEK: 1 = Sunday. Burnable garbage on Tuesdays (3) and Fridays (6), plastic on Wednesdays (4).
        DB::statement(<<<'SQL'
            ALTER TABLE duty_notifications
                ADD CONSTRAINT duty_notifications_garbage_day_check
                    CHECK (
                        (garbage_type = 'burnable' AND DAYOFWEEK(collection_date) IN (3, 6))
                        OR (garbage_type = 'plastic' AND DAYOFWEEK(collection_date) = 4)
                    ),
                ADD CONSTRAINT duty_notifications_sent_at_check
                    CHECK ((status = 'sent') = (sent_at IS NOT NULL))
        SQL);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('duty_notifications');
    }
};
