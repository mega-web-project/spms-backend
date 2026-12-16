<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The live database got these by hand, before this ran there, so whatever exists is left as it is. */
    public function up(): void
    {
        if (Schema::hasColumn('goods_items', 'company')) {
            return;
        }

        Schema::table('goods_items', function (Blueprint $table) {
            $table->string('company')->nullable()->after('reference_doc');
        });
    }

    public function down(): void
    {
        Schema::table('goods_items', function (Blueprint $table) {
            $table->dropColumn('company');
        });
    }
};
