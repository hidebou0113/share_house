<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('line_account_link_nonces', function (Blueprint $table) {
            $table->id();
            // The account that signed in and asked to link its LINE account.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            // SHA-256 of the nonce sent to LINE. The nonce itself is never stored.
            $table->char('nonce_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('line_account_link_nonces');
    }
};
