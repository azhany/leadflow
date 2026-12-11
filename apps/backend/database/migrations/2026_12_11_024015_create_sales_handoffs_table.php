<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_handoffs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('business_id', 64);
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('triggering_event_id')->unique()->constrained('inbound_events')->cascadeOnDelete();
            $table->string('reason', 32);
            $table->text('summary');
            $table->text('suggested_next_action');
            $table->string('status', 16)->default('open');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE sales_handoffs ADD CONSTRAINT sales_handoffs_status_check CHECK (status IN ('open', 'claimed', 'closed'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_handoffs');
    }
};
