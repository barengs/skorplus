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
        Schema::table('school_learning_packages', function (Blueprint $table) {
            $table->date('start_date')->nullable()->change();
            $table->date('end_date')->nullable()->change();
            $table->string('status', 30)->default('active')->change();

            $table->string('payment_status', 30)->default('paid')->after('status');
            $table->string('payment_proof')->nullable()->after('payment_status');
            $table->string('payment_reference', 100)->nullable()->after('payment_proof');
            $table->text('payment_notes')->nullable()->after('payment_reference');
            $table->timestamp('paid_at')->nullable()->after('payment_notes');
            $table->foreignId('verified_by')->nullable()->after('paid_at')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('school_learning_packages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('verified_by');
            $table->dropColumn([
                'payment_status',
                'payment_proof',
                'payment_reference',
                'payment_notes',
                'paid_at',
            ]);
        });
    }
};
