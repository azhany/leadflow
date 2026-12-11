<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('agent_decisions', function (Blueprint $table) {
            $table->string('requested_model', 128)->nullable()->after('model');
            $table->string('returned_model', 128)->nullable()->after('requested_model');
            $table->string('request_id', 128)->nullable()->after('policy_version');
        });
    }

    public function down(): void
    {
        Schema::table('agent_decisions', function (Blueprint $table) {
            $table->dropColumn(['requested_model', 'returned_model', 'request_id']);
        });
    }
};
