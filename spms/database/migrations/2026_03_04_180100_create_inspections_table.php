<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The live database got these by hand, before this ran there, so whatever exists is left as it is. */
    public function up(): void
    {
        if (Schema::hasTable('inspections')) {
            return;
        }

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_location_id')->constrained('inspection_locations')->cascadeOnDelete();
            $table->timestamp('inspected_at')->useCurrent();
            $table->string('condition');
            $table->text('remarks')->nullable();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspections');
    }
};
