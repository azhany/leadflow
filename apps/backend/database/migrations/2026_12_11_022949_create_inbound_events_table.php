<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbound_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('business_id', 64);
            $table->string('provider_event_id', 128)->unique();
            $table->string('provider_message_id', 128)->nullable()->unique();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 32);
            $table->char('payload_hash', 64);
            $table->string('status', 16)->default('received');
            $table->string('trace_id', 64)->nullable();
            $table->timestamp('received_at');
            $table->timestamp('processed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE inbound_events ADD CONSTRAINT inbound_events_status_check CHECK (status IN ('received', 'processed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inbound_events');
    }
};
