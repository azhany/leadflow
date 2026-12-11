<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faq_entries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('business_id', 64);
            $table->string('faq_key', 128);
            $table->string('slug', 128);
            $table->string('category', 64)->nullable();
            $table->string('language', 8)->default('en');
            $table->text('question');
            $table->text('approved_answer');
            $table->string('status', 16)->default('draft');
            $table->boolean('active')->default(false);
            $table->unsignedBigInteger('version')->default(1);
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'faq_key']);
            $table->index(['business_id', 'status', 'active', 'language']);
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement("ALTER TABLE faq_entries ADD CONSTRAINT faq_entries_status_check CHECK (status IN ('draft', 'approved', 'revoked'))");
            DB::statement('ALTER TABLE faq_entries ADD CONSTRAINT faq_entries_version_check CHECK (version >= 1)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_entries');
    }
};
