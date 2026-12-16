<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The live database got these by hand, before this ran there, so whatever exists is left as it is. */
    public function up(): void
    {
        $columns = [
            'way_bill_number' => fn (Blueprint $table) => $table->string('way_bill_number')->nullable()->after('reference_doc'),
            'item' => fn (Blueprint $table) => $table->string('item')->nullable()->after('way_bill_number'),
            'remarks' => fn (Blueprint $table) => $table->text('remarks')->nullable()->after('item'),

            'origin_location' => fn (Blueprint $table) => $table->string('origin_location')->nullable()->after('remarks'), // from
            'destination_location' => fn (Blueprint $table) => $table->string('destination_location')->nullable()->after('origin_location'),
            'departure_date' => fn (Blueprint $table) => $table->date('departure_date')->nullable()->after('destination_location'),
            'arrival_date' => fn (Blueprint $table) => $table->date('arrival_date')->nullable()->after('departure_date'),

            // optional: track entry/exit waybill line
            'waybill_flow' => fn (Blueprint $table) => $table->enum('waybill_flow', ['in', 'out'])->nullable()->after('arrival_date'),
        ];

        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn('goods_items', $column)) {
                Schema::table('goods_items', function (Blueprint $table) use ($add) {
                    $add($table);
                });
            }
        }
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
