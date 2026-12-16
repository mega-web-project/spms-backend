<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The live database got these by hand, before this ran there, so whatever exists is left as it is. */
    public function up(): void
    {
        if (Schema::hasTable('inspection_locations')) {
            return;
        }

        Schema::create('inspection_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_locations');
    }
};
