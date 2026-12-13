<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('visitor_logs', function (Blueprint $table) {
            $table->string('agent_type', 20)->default('human')->after('user_agent')->index();
            $table->string('agent_name', 100)->nullable()->after('agent_type');
            $table->string('device_type', 20)->default('desktop')->after('agent_name')->index();
            $table->string('os_name', 50)->nullable()->after('device_type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('visitor_logs', function (Blueprint $table) {
            $table->dropIndex(['agent_type']);
            $table->dropIndex(['device_type']);
            $table->dropColumn([
                'agent_type',
                'agent_name',
                'device_type',
                'os_name',
            ]);
        });
    }
};
