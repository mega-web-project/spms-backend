<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The live database got these by hand, before this ran there, so whatever exists is left as it is. */
    public function up(): void
    {
        if (Schema::hasColumn('inspections', 'image')) {
            return;
        }

        Schema::table('inspections', function (Blueprint $table) {
            $table->string('image')->nullable()->after('remarks');
        });
    }

    public function down(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->dropColumn('image');
        });
    }
};
