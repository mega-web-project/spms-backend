<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('goods_items', function (Blueprint $table) {
            // $table->foreignId('visit_id')->constrained('visits')->onDelete('cascade');
            $table->string('way_bill_number')->nullable()->after('reference_doc');
            $table->string('item')->nullable()->after('way_bill_number');
            $table->text('remarks')->nullable()->after('item');

            $table->string('origin_location')->nullable()->after('remarks');       // from
            $table->string('destination_location')->nullable()->after('origin_location');
            $table->date('departure_date')->nullable()->after('destination_location');
            $table->date('arrival_date')->nullable()->after('departure_date');

            // optional: track entry/exit waybill line
            $table->enum('waybill_flow', ['in', 'out'])->nullable()->after('arrival_date');
        });
    }

    public function down(): void
    {
        Schema::table('goods_items', function (Blueprint $table) {
            $table->dropColumn([
                'way_bill_number',
                'item',
                'remarks',
                'origin_location',
                'destination_location',
                'departure_date',
                'arrival_date',
                'waybill_flow',
            ]);
        });
    }
};
