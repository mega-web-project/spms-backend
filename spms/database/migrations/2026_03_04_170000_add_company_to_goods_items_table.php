<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
