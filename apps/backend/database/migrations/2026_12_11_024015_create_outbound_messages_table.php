<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outbound_messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('business_id', 64);
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('source_event_id', 128);
            $table->string('idempotency_key', 191)->unique();
            $table->string('type', 32)->default('faq_reply');
            $table->text('body');
            $table->string('status', 16)->default('committed');
            $table->foreignUuid('faq_entry_id')->nullable()->constrained('faq_entries')->nullOnDelete();
            $table->string('provider_message_id', 128)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'conversation_id']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE outbound_messages ADD CONSTRAINT outbound_messages_status_check CHECK (status IN ('committed', 'sent', 'failed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('outbound_messages');
    }
};
