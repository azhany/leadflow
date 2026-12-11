<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('business_id', 64);
            $table->string('customer_ref', 64);
            $table->string('channel', 32)->default('simulated_whatsapp');
            $table->string('status', 16)->default('OPEN');
            $table->string('owner', 8)->default('BOT');
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamps();

            $table->index(['business_id', 'status', 'owner']);
            $table->index('customer_ref');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE conversations ADD CONSTRAINT conversations_status_check CHECK (status IN ('OPEN', 'SALES_OWNED', 'CLOSED'))");
            DB::statement("ALTER TABLE conversations ADD CONSTRAINT conversations_owner_check CHECK (owner IN ('BOT', 'SALES'))");
            DB::statement('ALTER TABLE conversations ADD CONSTRAINT conversations_version_check CHECK (version >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('conversations');
    }
};
