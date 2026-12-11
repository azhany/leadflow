<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales inbox support (STORY-024): an authenticated sales user can claim and
 * close a handoff. Claim state lives on the handoff; conversation version
 * changes remain the authoritative optimistic-concurrency guard.
 *
 * Expand-only: nullable columns and defaults so a rolling deploy with the
 * previous application version keeps working (STORY-029 compatibility).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role', 32)->default('sales')->after('password');
        });

        Schema::table('sales_handoffs', function (Blueprint $table) {
            $table->foreignId('claimed_by_user_id')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->timestamp('claimed_at')->nullable()->after('claimed_by_user_id');
            $table->timestamp('closed_at')->nullable()->after('claimed_at');
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('sales_handoffs', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropConstrainedForeignId('claimed_by_user_id');
            $table->dropColumn(['claimed_at', 'closed_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }
};
