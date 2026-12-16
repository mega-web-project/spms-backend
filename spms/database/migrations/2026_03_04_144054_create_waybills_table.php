<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The live database got these by hand, before this ran there, so whatever exists is left as it is. */
    public function up(): void
    {
        if (Schema::hasTable('waybills')) {
            return;
        }

        Schema::create('waybills', function (Blueprint $table) {
             $table->foreignId('visit_id')->constrained('visits')->onDelete('cascade');
            $table->string('way_bill_number')->nullable();
            $table->string('item')->nullable();
            $table->text('remarks')->nullable();

            $table->string('origin_location')->nullable();       // from
            $table->string('destination_location')->nullable();
            $table->date('departure_date')->nullable();
            $table->date('arrival_date')->nullable();

            // optional: track entry/exit waybill line
            $table->enum('waybill_flow', ['in', 'out'])->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('waybills');
    }
};
