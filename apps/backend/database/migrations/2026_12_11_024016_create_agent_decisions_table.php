<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agent_decisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('business_id', 64);
            $table->foreignUuid('inbound_event_id')->constrained()->cascadeOnDelete();
            $table->string('model', 128)->nullable();
            $table->string('provider', 64)->nullable();
            $table->string('schema_version', 64)->nullable();
            $table->string('prompt_version', 64)->nullable();
            $table->string('policy_version', 64)->nullable();
            $table->string('outcome', 32);
            $table->string('reason', 48)->nullable();
            $table->string('faq_key', 128)->nullable();
            $table->float('score')->nullable();
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->unsignedBigInteger('observed_conversation_version')->nullable();
            $table->unsignedInteger('latency_ms')->nullable();
            $table->json('answers')->nullable();
            $table->json('usage')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'inbound_event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_decisions');
    }
};
