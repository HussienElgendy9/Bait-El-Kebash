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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('terms_accepted_version_id')
                ->nullable()
                ->constrained('legal_document_versions');

            $table->timestamp('terms_accepted_at')->nullable();

            $table->foreignId('cancellation_policy_accepted_version_id')
                ->nullable()
                ->constrained('legal_document_versions');

            $table->timestamp('cancellation_policy_accepted_at')->nullable();
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->foreignId('cancellation_policy_version_id')
                ->nullable()
                ->constrained('legal_document_versions');

            $table->timestamp('cancellation_policy_accepted_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancellation_policy_version_id');
            $table->dropColumn('cancellation_policy_accepted_at');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('terms_accepted_version_id');
            $table->dropColumn('terms_accepted_at');

            $table->dropConstrainedForeignId('cancellation_policy_accepted_version_id');
            $table->dropColumn('cancellation_policy_accepted_at');
        });
    }
};
