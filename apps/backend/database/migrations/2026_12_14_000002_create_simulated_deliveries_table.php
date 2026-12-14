<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('simulated_deliveries', function (Blueprint $table) {
            $table->foreignUuid('outbound_message_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('status', 16)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->unsignedBigInteger('committed_version');
            $table->timestamp('next_attempt_at');
            $table->timestamp('delivered_at')->nullable();
            $table->uuid('receipt_id')->nullable()->unique();
            $table->string('failure_code', 32)->nullable();
            $table->index(['status', 'next_attempt_at', 'outbound_message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('simulated_deliveries');
    }
};
