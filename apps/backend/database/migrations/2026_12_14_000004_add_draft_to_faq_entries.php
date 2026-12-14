<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('faq_entries', function (Blueprint $table) {
            $table->json('draft')->nullable();
            $table->unsignedBigInteger('revision')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('faq_entries', fn (Blueprint $table) => $table->dropColumn(['draft', 'revision']));
    }
};
