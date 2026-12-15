<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The frontend already sends these way bill values; there was nowhere to store them.
     */
    public function up(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->boolean('brought_with_waybill')->default(false);
            $table->boolean('leaving_with_waybill')->default(false);

            // The way bill the driver leaves with. Incoming way bills are goods_items rows.
            $table->json('waybill_details')->nullable();

            // Supervisor or admin who approved leaving with a goods discrepancy
            $table->foreignId('discrepancy_approved_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('visits', function (Blueprint $table) {
            $table->dropConstrainedForeignId('discrepancy_approved_by');
            $table->dropColumn(['brought_with_waybill', 'leaving_with_waybill', 'waybill_details']);
        });
    }
};
