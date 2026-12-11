<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 8);
            $table->text('body');
            $table->string('channel', 32)->nullable();
            $table->string('source_event_id', 128)->nullable()->index();
            $table->timestamp('received_at')->useCurrent();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'received_at']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE messages ADD CONSTRAINT messages_direction_check CHECK (direction IN ('inbound', 'outbound'))");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
