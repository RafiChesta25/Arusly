<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('idempotency_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();

            // Store a one-way digest instead of the raw client key.
            $table->char('idempotency_key_hash', 64);
            $table->char('request_hash', 64);

            // The response snapshot is retained indefinitely for exact retries.
            $table->unsignedSmallInteger('response_status');
            $table->json('response_body');
            $table->timestamps();

            $table->unique(
                ['user_id', 'idempotency_key_hash'],
                'idempotency_user_key_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
    }
};
