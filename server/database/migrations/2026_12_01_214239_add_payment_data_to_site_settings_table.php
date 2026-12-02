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
        Schema::table('site_settings', function (Blueprint $table) {
            $table->string('instapay_destination')->nullable();
            $table->string('instapay_recipient_name')->nullable();
            $table->string('vodafone_cash_number', 11)->nullable();
            $table->string('vodafone_cash_recipient_name')->nullable();
            $table->text('payment_instructions')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('site_settings', function (Blueprint $table) {
                $table->dropColumn([
                'instapay_destination',
                'instapay_recipient_name',
                'vodafone_cash_number',
                'vodafone_cash_recipient_name',
                'payment_instructions',
            ]);
        });
    }
};
