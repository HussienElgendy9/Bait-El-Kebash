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
        Schema::table('orders', function (Blueprint $table) {
            $table->enum('payment_method', ['vodafone_cash', 'instapay'])
                ->nullable()
                ->after('status');
            $table->enum('payment_status', ['unpaid', 'submitted', 'paid', 'rejected'])
                ->nullable()
                ->after('payment_method');
            $table->string('payment_reference')->nullable();
            $table->timestamp('payment_submitted_at')->nullable();
            $table->timestamp('payment_verified_at')->nullable();
            $table->foreignId('payment_verified_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_verified_by');

            $table->dropColumn([
                'payment_method',
                'payment_status',
                'payment_reference',
                'payment_submitted_at',
                'payment_verified_at',
            ]);
        });
    }
};
